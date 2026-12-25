<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\HmsBed;
use App\Models\HmsDoctor;
use App\Models\HmsIpdAdmission;
use App\Models\HmsNursingNote;
use App\Models\HmsPatient;
use App\Models\HmsWard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class HmsIpdController extends Controller
{
    public function board(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $wards = HmsWard::with([
            'beds.currentAdmission.patient:id,uhid,name,gender,age,blood_group,allergies',
            'beds.currentAdmission.doctor:id,name,specialization',
        ])
            ->where('business_id', $businessId)
            ->orderBy('name')
            ->get();

        $allBeds = $wards->flatMap(fn ($w) => $w->beds);
        $summary = [
            'total_wards' => $wards->count(),
            'total_beds' => $allBeds->count(),
            'available_beds' => $allBeds->where('status', 'available')->count(),
            'occupied_beds' => $allBeds->where('status', 'occupied')->count(),
            'maintenance_beds' => $allBeds->where('status', 'maintenance')->count(),
            'occupancy_pct' => $allBeds->count() > 0
                ? round(($allBeds->where('status', 'occupied')->count() / $allBeds->count()) * 100)
                : 0,
        ];

        return response()->json([
            'summary' => $summary,
            'wards' => $wards,
            'patients' => HmsPatient::where('business_id', $businessId)->latest()->limit(200)->get(['id', 'uhid', 'name', 'gender', 'age']),
            'doctors' => HmsDoctor::where('business_id', $businessId)->where('status', true)->orderBy('name')->get(['id', 'name', 'specialization']),
        ]);
    }

    public function storeWard(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'ward_type' => ['required', 'string', 'max:40'],
            'floor' => ['nullable', 'string', 'max:40'],
            'daily_rate' => ['nullable', 'numeric', 'min:0'],
            'bed_prefix' => ['nullable', 'string', 'max:10'],
            'bed_count' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $ward = DB::transaction(function () use ($businessId, $data) {
            $ward = HmsWard::create([
                'business_id' => $businessId,
                'name' => trim($data['name']),
                'ward_type' => trim($data['ward_type']),
                'floor' => !empty($data['floor']) ? trim($data['floor']) : null,
                'daily_rate' => (float) ($data['daily_rate'] ?? 0),
                'status' => true,
            ]);

            $count = (int) ($data['bed_count'] ?? 0);
            if ($count > 0) {
                $prefix = strtoupper(trim((string) ($data['bed_prefix'] ?? substr(preg_replace('/[^A-Za-z]/', '', $ward->name), 0, 3) ?: 'B')));
                for ($i = 1; $i <= $count; $i++) {
                    HmsBed::create([
                        'business_id' => $businessId,
                        'ward_id' => $ward->id,
                        'bed_no' => $prefix . '-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                        'status' => 'available',
                    ]);
                }
            }

            return $ward;
        });

        return response()->json([
            'message' => __('Ward created successfully.'),
            'data' => $ward->load('beds'),
        ], 201);
    }

    public function destroyWard(Request $request, HmsWard $ward): JsonResponse
    {
        abort_if($ward->business_id !== $request->user()->business_id, 403);
        if ($ward->beds()->where('status', 'occupied')->exists()) {
            return response()->json(['message' => __('Cannot delete ward with occupied beds.')], 422);
        }
        $ward->beds()->delete();
        $ward->delete();
        return response()->json(['message' => __('Ward deleted.')]);
    }

    public function storeBed(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'ward_id' => ['required', Rule::exists('hms_wards', 'id')->where('business_id', $businessId)],
            'bed_no' => ['required', 'string', 'max:30'],
        ]);

        HmsWard::where('business_id', $businessId)->findOrFail($data['ward_id']);
        $bed = HmsBed::create([
            'business_id' => $businessId,
            'ward_id' => (int) $data['ward_id'],
            'bed_no' => strtoupper(trim($data['bed_no'])),
            'status' => 'available',
        ]);

        return response()->json(['message' => __('Bed added.'), 'data' => $bed], 201);
    }

    public function toggleBedStatus(Request $request, HmsBed $bed): JsonResponse
    {
        abort_if($bed->business_id !== $request->user()->business_id, 403);
        if ($bed->status === 'occupied') {
            return response()->json(['message' => __('Cannot change status of an occupied bed. Transfer or discharge first.')], 422);
        }
        $next = $bed->status === 'maintenance' ? 'available' : 'maintenance';
        $bed->update(['status' => $next]);
        return response()->json(['message' => __('Bed marked :status.', ['status' => $next]), 'data' => $bed->fresh()]);
    }

    public function admissions(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $rows = HmsIpdAdmission::with([
            'patient:id,uhid,name,phone,gender,age,blood_group,allergies',
            'doctor:id,name,specialization',
            'ward:id,name,ward_type,daily_rate',
            'bed:id,bed_no',
        ])
            ->where('business_id', $businessId)
            ->when(in_array($status, ['admitted', 'discharged'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('admission_no', 'like', "%{$search}%")
                        ->orWhere('diagnosis', 'like', "%{$search}%")
                        ->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('uhid', 'like', "%{$search}%"));
                });
            })
            ->latest('admitted_at')
            ->paginate($perPage);

        return response()->json([
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function admit(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'patient_id' => ['required', Rule::exists('hms_patients', 'id')->where('business_id', $businessId)],
            'doctor_id' => ['required', Rule::exists('hms_doctors', 'id')->where('business_id', $businessId)],
            'bed_id' => ['required', Rule::exists('hms_beds', 'id')->where('business_id', $businessId)],
            'admission_reason' => ['nullable', 'string', 'max:255'],
            'diagnosis' => ['nullable', 'string', 'max:255'],
            'advance_amount' => ['nullable', 'numeric', 'min:0'],
            'checklist_json' => ['nullable', 'array'],
            'insurance_status' => ['nullable', 'in:none,pending,verified,rejected'],
        ]);

        HmsPatient::where('business_id', $businessId)->findOrFail($data['patient_id']);
        HmsDoctor::where('business_id', $businessId)->findOrFail($data['doctor_id']);

        $admission = DB::transaction(function () use ($businessId, $data) {
            $bed = HmsBed::where('business_id', $businessId)->lockForUpdate()->findOrFail($data['bed_id']);
            if ($bed->status !== 'available') {
                abort(422, "Bed {$bed->bed_no} is currently {$bed->status}.");
            }

            $admission = HmsIpdAdmission::create([
                'business_id' => $businessId,
                'patient_id' => $data['patient_id'],
                'doctor_id' => $data['doctor_id'],
                'ward_id' => $bed->ward_id,
                'bed_id' => $bed->id,
                'admitted_at' => now(),
                'admission_reason' => !empty($data['admission_reason']) ? trim($data['admission_reason']) : null,
                'diagnosis' => !empty($data['diagnosis']) ? trim($data['diagnosis']) : null,
                'advance_amount' => (float) ($data['advance_amount'] ?? 0),
                'checklist_json' => $data['checklist_json'] ?? [
                    'id_proof' => false,
                    'consent_signed' => false,
                    'attendant_phone' => false,
                    'advance_paid' => ((float) ($data['advance_amount'] ?? 0)) > 0,
                ],
                'insurance_status' => $data['insurance_status'] ?? 'none',
                'status' => 'admitted',
            ]);

            $bed->update([
                'status' => 'occupied',
                'current_admission_id' => $admission->id,
            ]);

            return $admission;
        });

        return response()->json([
            'message' => __('Patient admitted — :no.', ['no' => $admission->admission_no]),
            'data' => $admission->load(['patient:id,uhid,name', 'doctor:id,name', 'ward:id,name', 'bed:id,bed_no']),
        ], 201);
    }

    public function updateChecklist(Request $request, HmsIpdAdmission $admission): JsonResponse
    {
        abort_if($admission->business_id !== $request->user()->business_id, 403);
        $data = $request->validate([
            'checklist_json' => ['nullable', 'array'],
            'insurance_status' => ['nullable', 'in:none,pending,verified,rejected'],
        ]);

        $updates = [];
        if (array_key_exists('checklist_json', $data)) {
            $updates['checklist_json'] = [
                'id_proof' => (bool) ($data['checklist_json']['id_proof'] ?? false),
                'consent_signed' => (bool) ($data['checklist_json']['consent_signed'] ?? false),
                'attendant_phone' => (bool) ($data['checklist_json']['attendant_phone'] ?? false),
                'advance_paid' => (bool) ($data['checklist_json']['advance_paid'] ?? false),
            ];
        }
        if (!empty($data['insurance_status'])) {
            $updates['insurance_status'] = $data['insurance_status'];
        }
        $admission->update($updates);

        return response()->json([
            'message' => __('Paperwork & insurance check updated.'),
            'data' => $admission->fresh(['patient:id,uhid,name', 'doctor:id,name', 'ward:id,name', 'bed:id,bed_no']),
        ]);
    }

    public function transfer(Request $request, HmsIpdAdmission $admission): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($admission->business_id !== $businessId, 403);
        if ($admission->status !== 'admitted') {
            return response()->json(['message' => __('Only admitted patients can be transferred.')], 422);
        }

        $data = $request->validate([
            'new_bed_id' => ['required', Rule::exists('hms_beds', 'id')->where('business_id', $businessId)],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($businessId, $admission, $data, $request) {
            $newBed = HmsBed::where('business_id', $businessId)->lockForUpdate()->findOrFail($data['new_bed_id']);
            if ($newBed->status !== 'available') {
                abort(422, "Target bed {$newBed->bed_no} is not available.");
            }

            $oldBed = HmsBed::where('business_id', $businessId)->lockForUpdate()->find($admission->bed_id);
            $oldLabel = $oldBed?->bed_no ?? 'Previous Bed';
            if ($oldBed) {
                $oldBed->update(['status' => 'available', 'current_admission_id' => null]);
            }

            $newBed->update(['status' => 'occupied', 'current_admission_id' => $admission->id]);
            $admission->update(['ward_id' => $newBed->ward_id, 'bed_id' => $newBed->id]);

            HmsNursingNote::create([
                'business_id' => $businessId,
                'admission_id' => $admission->id,
                'note_type' => 'round',
                'note' => "Bed transfer: {$oldLabel} → {$newBed->bed_no}" . (!empty($data['reason']) ? " ({$data['reason']})" : ''),
                'recorded_by' => $request->user()->name,
                'recorded_at' => now(),
            ]);
        });

        return response()->json([
            'message' => __('Patient transferred successfully.'),
            'data' => $admission->fresh()->load(['ward:id,name', 'bed:id,bed_no']),
        ]);
    }

    public function discharge(Request $request, HmsIpdAdmission $admission): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($admission->business_id !== $businessId, 403);
        if ($admission->status === 'discharged') {
            return response()->json(['message' => __('Patient is already discharged.')], 422);
        }

        $data = $request->validate([
            'discharge_summary' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($businessId, $admission, $data) {
            $bed = HmsBed::where('business_id', $businessId)->lockForUpdate()->find($admission->bed_id);
            if ($bed && (int) $bed->current_admission_id === (int) $admission->id) {
                $bed->update(['status' => 'available', 'current_admission_id' => null]);
            }
            $admission->update([
                'status' => 'discharged',
                'discharged_at' => now(),
                'discharge_summary' => !empty($data['discharge_summary']) ? trim($data['discharge_summary']) : null,
            ]);
        });

        return response()->json([
            'message' => __('Patient discharged and bed released.'),
            'data' => $admission->fresh(),
        ]);
    }

    public function notes(Request $request, HmsIpdAdmission $admission): JsonResponse
    {
        abort_if($admission->business_id !== $request->user()->business_id, 403);
        return response()->json([
            'data' => $admission->nursingNotes()->get(),
        ]);
    }

    public function storeNote(Request $request, HmsIpdAdmission $admission): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($admission->business_id !== $businessId, 403);

        $data = $request->validate([
            'note_type' => ['required', 'in:vital,progress,medication,round'],
            'note' => ['required', 'string', 'max:2000'],
            'bp' => ['nullable', 'string', 'max:20'],
            'pulse' => ['nullable', 'string', 'max:20'],
            'temp' => ['nullable', 'string', 'max:20'],
            'spo2' => ['nullable', 'string', 'max:20'],
        ]);

        $vitals = null;
        if (!empty($data['bp']) || !empty($data['pulse']) || !empty($data['temp']) || !empty($data['spo2'])) {
            $vitals = [
                'bp' => $data['bp'] ?? null,
                'pulse' => $data['pulse'] ?? null,
                'temp' => $data['temp'] ?? null,
                'spo2' => $data['spo2'] ?? null,
            ];
        }

        $note = HmsNursingNote::create([
            'business_id' => $businessId,
            'admission_id' => $admission->id,
            'note_type' => $data['note_type'],
            'vitals' => $vitals,
            'note' => trim($data['note']),
            'recorded_by' => $request->user()->name,
            'recorded_at' => now(),
        ]);

        return response()->json(['message' => __('Nursing note added.'), 'data' => $note], 201);
    }
}
