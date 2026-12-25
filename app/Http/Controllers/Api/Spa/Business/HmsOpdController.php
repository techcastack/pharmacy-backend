<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\HmsAppointment;
use App\Models\HmsDepartment;
use App\Models\HmsDoctor;
use App\Models\HmsPatient;
use App\Models\HmsPrescription;
use App\Models\HmsPrescriptionItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class HmsOpdController extends Controller
{
    public function meta(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        return response()->json([
            'linked_doctor_id' => $request->user()->hms_doctor_id,
            'departments' => HmsDepartment::where('business_id', $businessId)->where('status', true)->orderBy('name')->get(['id', 'name', 'code']),
            'doctors' => HmsDoctor::with('department:id,name')->where('business_id', $businessId)->where('status', true)->orderBy('name')->get(['id', 'name', 'department_id', 'specialization', 'reg_no', 'consultation_fee']),
            'patients' => HmsPatient::where('business_id', $businessId)->latest()->limit(200)->get(['id', 'uhid', 'name', 'phone', 'gender', 'age']),
            'products' => Product::where('business_id', $businessId)
                ->withSum('stocks', 'productStock')
                ->orderBy('productName')
                ->get(['id', 'productName', 'composition_salt', 'productCode', 'sales_price', 'drug_schedule', 'pack_size', 'loose_unit_name', 'allow_loose_sale']),
        ]);
    }

    // ------------------------------------------------------------------
    // OPD Appointments & Token Queue
    // ------------------------------------------------------------------
    public function appointments(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $date = $request->input('date', now()->toDateString());
        $doctorId = $request->input('doctor_id');
        // Auto-default linked doctor logins to their own queue unless explicitly requesting scope=all
        if (! $doctorId && $request->input('scope') !== 'all' && $request->user()->hms_doctor_id) {
            $doctorId = $request->user()->hms_doctor_id;
        }
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));

        $baseQuery = HmsAppointment::where('business_id', $businessId)
            ->when($date, fn ($q) => $q->whereDate('appointment_date', $date))
            ->when($doctorId, fn ($q) => $q->where('doctor_id', (int) $doctorId));

        $allForSummary = (clone $baseQuery)->get(['status', 'consultation_fee', 'payment_status']);
        $summary = [
            'total' => $allForSummary->count(),
            'waiting' => $allForSummary->where('status', 'waiting')->count(),
            'in_consultation' => $allForSummary->where('status', 'in_consultation')->count(),
            'completed' => $allForSummary->where('status', 'completed')->count(),
            'cancelled' => $allForSummary->where('status', 'cancelled')->count(),
            'fees_collected' => round((float) $allForSummary->where('payment_status', 'paid')->sum('consultation_fee'), 2),
        ];

        $rows = (clone $baseQuery)
            ->with([
                'patient:id,uhid,name,phone,gender,age,blood_group,allergies',
                'doctor:id,name,specialization,reg_no,department_id',
                'department:id,name',
                'prescription' => fn ($q) => $q->select(
                    'hms_prescriptions.id',
                    'hms_prescriptions.appointment_id',
                    'hms_prescriptions.rx_no',
                    'hms_prescriptions.status'
                ),
            ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('patient', function ($p) use ($search) {
                    $p->where('name', 'like', "%{$search}%")
                        ->orWhere('uhid', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('token_no', 'asc')
            ->get();

        return response()->json([
            'date' => $date,
            'summary' => $summary,
            'data' => $rows,
        ]);
    }

    public function storeAppointment(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'patient_id' => ['required', Rule::exists('hms_patients', 'id')->where('business_id', $businessId)],
            'doctor_id' => ['required', Rule::exists('hms_doctors', 'id')->where('business_id', $businessId)],
            'appointment_date' => ['nullable', 'date'],
            'visit_type' => ['nullable', 'in:new,follow_up,emergency'],
            'consultation_fee' => ['nullable', 'numeric', 'min:0'],
            'payment_status' => ['nullable', 'in:pending,paid'],
            'chief_complaint' => ['nullable', 'string', 'max:255'],
        ]);

        $patient = HmsPatient::where('business_id', $businessId)->findOrFail($data['patient_id']);
        $doctor = HmsDoctor::where('business_id', $businessId)->findOrFail($data['doctor_id']);

        $appt = HmsAppointment::create([
            'business_id' => $businessId,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $doctor->department_id,
            'appointment_date' => $data['appointment_date'] ?? now()->toDateString(),
            'visit_type' => $data['visit_type'] ?? 'new',
            'consultation_fee' => isset($data['consultation_fee']) ? (float) $data['consultation_fee'] : (float) $doctor->consultation_fee,
            'payment_status' => $data['payment_status'] ?? 'pending',
            'status' => 'waiting',
            'chief_complaint' => !empty($data['chief_complaint']) ? trim($data['chief_complaint']) : null,
        ]);

        return response()->json([
            'message' => __('Appointment booked — Token #:token.', ['token' => $appt->token_no]),
            'data' => $appt->load(['patient:id,uhid,name,phone,gender,age', 'doctor:id,name,specialization,reg_no', 'department:id,name']),
        ], 201);
    }

    public function updateAppointmentStatus(Request $request, HmsAppointment $appointment): JsonResponse
    {
        abort_if($appointment->business_id !== $request->user()->business_id, 403);
        $data = $request->validate([
            'status' => ['nullable', 'in:waiting,in_consultation,completed,cancelled'],
            'payment_status' => ['nullable', 'in:pending,paid'],
            'cancel_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updates = [];
        if (!empty($data['status'])) {
            $updates['status'] = $data['status'];
            if ($data['status'] === 'cancelled' && array_key_exists('cancel_reason', $data)) {
                $updates['cancel_reason'] = $data['cancel_reason'] ? trim($data['cancel_reason']) : null;
            } elseif ($data['status'] !== 'cancelled') {
                $updates['cancel_reason'] = null;
            }
        }
        if (!empty($data['payment_status'])) {
            $updates['payment_status'] = $data['payment_status'];
        }
        $appointment->update($updates);

        return response()->json([
            'message' => __('Appointment updated.'),
            'data' => $appointment->fresh(),
        ]);
    }

    public function rescheduleAppointment(Request $request, HmsAppointment $appointment): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($appointment->business_id !== $businessId, 403);

        $data = $request->validate([
            'appointment_date' => ['required', 'date'],
            'doctor_id' => ['required', Rule::exists('hms_doctors', 'id')->where('business_id', $businessId)],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $doctor = HmsDoctor::where('business_id', $businessId)->findOrFail($data['doctor_id']);
        $maxToken = HmsAppointment::where('business_id', $businessId)
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', $data['appointment_date'])
            ->where('id', '!=', $appointment->id)
            ->max('token_no');

        $appointment->update([
            'doctor_id' => $doctor->id,
            'department_id' => $doctor->department_id,
            'appointment_date' => $data['appointment_date'],
            'token_no' => ((int) $maxToken) + 1,
            'status' => 'waiting',
            'cancel_reason' => null,
            'notes' => array_key_exists('notes', $data) && $data['notes'] !== null ? trim($data['notes']) : $appointment->notes,
        ]);

        return response()->json([
            'message' => __('Visit rescheduled — New Token #:token.', ['token' => $appointment->token_no]),
            'data' => $appointment->fresh(['patient:id,uhid,name,phone,gender,age', 'doctor:id,name,specialization,reg_no', 'department:id,name']),
        ]);
    }

    public function updateVitals(Request $request, HmsAppointment $appointment): JsonResponse
    {
        abort_if($appointment->business_id !== $request->user()->business_id, 403);
        $data = $request->validate([
            'chief_complaint' => ['nullable', 'string', 'max:255'],
            'bp' => ['nullable', 'string', 'max:20'],
            'pulse' => ['nullable', 'string', 'max:20'],
            'temp' => ['nullable', 'string', 'max:20'],
            'spo2' => ['nullable', 'string', 'max:20'],
            'weight' => ['nullable', 'string', 'max:20'],
            'height' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $appointment->update([
            'chief_complaint' => array_key_exists('chief_complaint', $data) ? $data['chief_complaint'] : $appointment->chief_complaint,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $appointment->notes,
            'vitals' => [
                'bp' => $data['bp'] ?? null,
                'pulse' => $data['pulse'] ?? null,
                'temp' => $data['temp'] ?? null,
                'spo2' => $data['spo2'] ?? null,
                'weight' => $data['weight'] ?? null,
                'height' => $data['height'] ?? null,
                'recorded_at' => now()->toDateTimeString(),
            ],
        ]);

        return response()->json([
            'message' => __('Vitals recorded successfully.'),
            'data' => $appointment->fresh(),
        ]);
    }

    // ------------------------------------------------------------------
    // e-Prescriptions & 1-Click Send to POS
    // ------------------------------------------------------------------
    public function prescriptions(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $doctorId = $request->input('doctor_id');
        if (! $doctorId && $request->input('scope') !== 'all' && $request->user()->hms_doctor_id) {
            $doctorId = $request->user()->hms_doctor_id;
        }
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $rows = HmsPrescription::with([
            'patient:id,uhid,name,phone,gender,age,allergies',
            'doctor:id,name,qualification,specialization,reg_no',
            'appointment:id,token_no,appointment_date,vitals',
            'items.product:id,productName,composition_salt,drug_schedule',
            'dispensedSale:id,invoiceNumber,totalAmount',
        ])
            ->where('business_id', $businessId)
            ->when($doctorId, fn ($q) => $q->where('doctor_id', (int) $doctorId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('rx_no', 'like', "%{$search}%")
                        ->orWhere('diagnosis', 'like', "%{$search}%")
                        ->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('uhid', 'like', "%{$search}%"))
                        ->orWhereHas('doctor', fn ($d) => $d->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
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

    public function storePrescription(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'appointment_id' => ['nullable', Rule::exists('hms_appointments', 'id')->where('business_id', $businessId)],
            'patient_id' => ['required', Rule::exists('hms_patients', 'id')->where('business_id', $businessId)],
            'doctor_id' => ['required', Rule::exists('hms_doctors', 'id')->where('business_id', $businessId)],
            'diagnosis' => ['nullable', 'string', 'max:255'],
            'advice' => ['nullable', 'string', 'max:2000'],
            'follow_up_date' => ['nullable', 'date'],
            'complete_appointment' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.medicine_name' => ['required', 'string', 'max:191'],
            'items.*.dosage' => ['nullable', 'string', 'max:60'],
            'items.*.duration' => ['nullable', 'string', 'max:60'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.instructions' => ['nullable', 'string', 'max:191'],
        ]);

        HmsPatient::where('business_id', $businessId)->findOrFail($data['patient_id']);
        HmsDoctor::where('business_id', $businessId)->findOrFail($data['doctor_id']);

        $rx = DB::transaction(function () use ($businessId, $data) {
            $rx = HmsPrescription::create([
                'business_id' => $businessId,
                'appointment_id' => $data['appointment_id'] ?? null,
                'patient_id' => $data['patient_id'],
                'doctor_id' => $data['doctor_id'],
                'diagnosis' => !empty($data['diagnosis']) ? trim($data['diagnosis']) : null,
                'advice' => !empty($data['advice']) ? trim($data['advice']) : null,
                'follow_up_date' => $data['follow_up_date'] ?? null,
                'status' => 'active',
            ]);

            foreach ($data['items'] as $item) {
                $prodId = !empty($item['product_id']) ? (int) $item['product_id'] : null;
                if ($prodId) {
                    $exists = Product::where('business_id', $businessId)->where('id', $prodId)->exists();
                    if (!$exists) {
                        $prodId = null;
                    }
                }
                HmsPrescriptionItem::create([
                    'prescription_id' => $rx->id,
                    'product_id' => $prodId,
                    'medicine_name' => trim($item['medicine_name']),
                    'dosage' => !empty($item['dosage']) ? trim($item['dosage']) : null,
                    'duration' => !empty($item['duration']) ? trim($item['duration']) : null,
                    'qty' => (int) $item['qty'],
                    'instructions' => !empty($item['instructions']) ? trim($item['instructions']) : null,
                ]);
            }

            if (!empty($data['appointment_id']) && ($data['complete_appointment'] ?? true)) {
                HmsAppointment::where('business_id', $businessId)
                    ->where('id', $data['appointment_id'])
                    ->update(['status' => 'completed']);
            }

            return $rx;
        });

        return response()->json([
            'message' => __('e-Prescription :no created.', ['no' => $rx->rx_no]),
            'data' => $rx->load(['patient:id,uhid,name,phone,gender,age', 'doctor:id,name,specialization,reg_no', 'items']),
        ], 201);
    }

    public function posPayload(Request $request, HmsPrescription $prescription): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($prescription->business_id !== $businessId, 403);

        $prescription->load(['patient:id,uhid,name,gender,age', 'doctor:id,name,reg_no', 'items']);

        $matched = [];
        $unmatched = [];

        foreach ($prescription->items as $item) {
            $prod = null;
            if ($item->product_id) {
                $prod = Product::with('tax:id,name,rate')
                    ->where('business_id', $businessId)
                    ->where('id', $item->product_id)
                    ->nonExpired()
                    ->first();
            }
            if (!$prod) {
                $prod = Product::with('tax:id,name,rate')
                    ->where('business_id', $businessId)
                    ->where('productName', 'like', '%' . $item->medicine_name . '%')
                    ->nonExpired()
                    ->first();
            }

            $fefoBatch = $prod?->stocks?->first();
            if (!$prod || !$fefoBatch) {
                $unmatched[] = [
                    'medicine_name' => $item->medicine_name,
                    'qty' => $item->qty,
                    'reason' => !$prod ? 'Not in pharmacy catalog / out of stock' : 'No non-expired stock',
                ];
                continue;
            }

            $excl = (float) ($fefoBatch->purchase_without_tax ?? 0);
            $incl = (float) ($fefoBatch->purchase_with_tax ?? 0);
            $gstRate = 0.0;
            if ($excl > 0 && $incl > $excl) {
                $gstRate = round((($incl - $excl) / $excl) * 100, 2);
                foreach ([0, 5, 12, 18, 28] as $std) {
                    if (abs($gstRate - $std) <= 0.05) {
                        $gstRate = (float) $std;
                        break;
                    }
                }
            } elseif ($prod->tax) {
                $gstRate = (float) $prod->tax->rate;
            }

            $packSize = max(1, (int) ($prod->pack_size ?? 1));
            $allowLoose = (bool) $prod->allow_loose_sale && $packSize > 1;
            $baseStripStock = (float) $fefoBatch->productStock;
            $baseStripPrice = (float) $fefoBatch->sales_price;
            $unitMode = 'strip';
            $maxQty = $baseStripStock;
            $unitPrice = $baseStripPrice;
            if ($allowLoose && $item->qty > $baseStripStock && $item->qty <= floor($baseStripStock * $packSize)) {
                $unitMode = 'loose';
                $maxQty = floor($baseStripStock * $packSize);
                $unitPrice = round($baseStripPrice / $packSize, 2);
            }

            $matched[] = [
                'product_id' => $prod->id,
                'stock_id' => $fefoBatch->id,
                'name' => $prod->productName,
                'image' => is_array($prod->images) ? ($prod->images[0] ?? null) : null,
                'batch_no' => $fefoBatch->batch_no,
                'maxQty' => $maxQty,
                'price' => $unitPrice,
                'qty' => min($item->qty, max(1, (int) floor($maxQty))),
                'gst_rate' => $gstRate,
                'discount' => 0,
                'sale_unit_type' => $unitMode,
                'pack_size' => $packSize,
                'loose_unit_name' => $prod->loose_unit_name ?? 'Tablet',
                'allow_loose_sale' => $allowLoose,
                'base_strip_price' => $baseStripPrice,
                'base_strip_stock' => $baseStripStock,
                'drug_schedule' => $prod->drug_schedule,
                'rack_location' => $prod->rack_location,
            ];
        }

        $ageGender = trim(implode('/', array_filter([
            $prescription->patient?->age !== null ? (string) $prescription->patient->age : null,
            $prescription->patient?->gender ? substr($prescription->patient->gender, 0, 1) : null,
        ])));

        return response()->json([
            'rx_id' => $prescription->id,
            'rx_no' => $prescription->rx_no,
            'patient_id' => $prescription->patient_id,
            'patient_name' => $prescription->patient?->name,
            'age_gender' => $ageGender,
            'doctor_id' => $prescription->doctor_id,
            'doctor_name' => $prescription->doctor?->name,
            'doctor_reg_no' => $prescription->doctor?->reg_no,
            'matched_items' => $matched,
            'unmatched_items' => $unmatched,
        ]);
    }
}
