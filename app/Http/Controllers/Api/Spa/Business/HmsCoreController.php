<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\HmsDepartment;
use App\Models\HmsDoctor;
use App\Models\HmsPatient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HmsCoreController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        return response()->json([
            'total_patients' => HmsPatient::where('business_id', $businessId)->count(),
            'total_doctors' => HmsDoctor::where('business_id', $businessId)->count(),
            'active_doctors' => HmsDoctor::where('business_id', $businessId)->where('status', true)->count(),
            'active_departments' => HmsDepartment::where('business_id', $businessId)->where('status', true)->count(),
        ]);
    }

    // ------------------------------------------------------------------
    // Departments
    // ------------------------------------------------------------------
    public function departments(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $rows = HmsDepartment::withCount('doctors')
            ->where('business_id', $businessId)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(fn ($sub) => $sub->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            })
            ->orderBy('name')
            ->paginate($perPage);

        return $this->paginated($rows);
    }

    public function storeDepartment(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:20'],
            'floor_room' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'boolean'],
        ]);

        $dept = HmsDepartment::create([
            'business_id' => $businessId,
            'name' => trim($data['name']),
            'code' => !empty($data['code']) ? strtoupper(trim($data['code'])) : null,
            'floor_room' => !empty($data['floor_room']) ? trim($data['floor_room']) : null,
            'description' => !empty($data['description']) ? trim($data['description']) : null,
            'status' => (bool) ($data['status'] ?? true),
        ]);

        return response()->json(['message' => __('Department created successfully.'), 'data' => $dept], 201);
    }

    public function updateDepartment(Request $request, HmsDepartment $department): JsonResponse
    {
        abort_if($department->business_id !== $request->user()->business_id, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:20'],
            'floor_room' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'boolean'],
        ]);

        $department->update([
            'name' => trim($data['name']),
            'code' => !empty($data['code']) ? strtoupper(trim($data['code'])) : null,
            'floor_room' => !empty($data['floor_room']) ? trim($data['floor_room']) : null,
            'description' => !empty($data['description']) ? trim($data['description']) : null,
            'status' => array_key_exists('status', $data) ? (bool) $data['status'] : $department->status,
        ]);

        return response()->json(['message' => __('Department updated successfully.'), 'data' => $department->fresh()]);
    }

    public function toggleDepartment(Request $request, HmsDepartment $department): JsonResponse
    {
        abort_if($department->business_id !== $request->user()->business_id, 403);
        $department->update(['status' => !$department->status]);
        return response()->json(['message' => __('Department status updated.'), 'data' => $department->fresh()]);
    }

    public function destroyDepartment(Request $request, HmsDepartment $department): JsonResponse
    {
        abort_if($department->business_id !== $request->user()->business_id, 403);
        $department->delete();
        return response()->json(['message' => __('Department deleted.')]);
    }

    // ------------------------------------------------------------------
    // Doctors
    // ------------------------------------------------------------------
    public function doctors(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $deptId = $request->input('department_id');
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $rows = HmsDoctor::with('department:id,name,code')
            ->where('business_id', $businessId)
            ->when($deptId, fn ($q) => $q->where('department_id', (int) $deptId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('specialization', 'like', "%{$search}%")
                        ->orWhere('reg_no', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate($perPage);

        return $this->paginated($rows);
    }

    public function storeDoctor(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'department_id' => ['nullable', Rule::exists('hms_departments', 'id')->where('business_id', $businessId)],
            'name' => ['required', 'string', 'max:120'],
            'qualification' => ['nullable', 'string', 'max:120'],
            'specialization' => ['nullable', 'string', 'max:120'],
            'reg_no' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'consultation_fee' => ['nullable', 'numeric', 'min:0'],
            'schedule_days' => ['nullable', 'string', 'max:120'],
            'schedule_time' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'boolean'],
        ]);

        if (!empty($data['department_id'])) {
            abort_if(HmsDepartment::where('business_id', $businessId)->where('id', $data['department_id'])->doesntExist(), 403);
        }

        $doctor = HmsDoctor::create([
            'business_id' => $businessId,
            'department_id' => $data['department_id'] ?? null,
            'name' => trim($data['name']),
            'qualification' => !empty($data['qualification']) ? trim($data['qualification']) : null,
            'specialization' => !empty($data['specialization']) ? trim($data['specialization']) : null,
            'reg_no' => !empty($data['reg_no']) ? trim($data['reg_no']) : null,
            'phone' => !empty($data['phone']) ? trim($data['phone']) : null,
            'email' => !empty($data['email']) ? trim($data['email']) : null,
            'consultation_fee' => (float) ($data['consultation_fee'] ?? 0),
            'schedule_days' => !empty($data['schedule_days']) ? trim($data['schedule_days']) : null,
            'schedule_time' => !empty($data['schedule_time']) ? trim($data['schedule_time']) : null,
            'status' => (bool) ($data['status'] ?? true),
        ]);

        return response()->json([
            'message' => __('Doctor added successfully.'),
            'data' => $doctor->load('department:id,name,code'),
        ], 201);
    }

    public function updateDoctor(Request $request, HmsDoctor $doctor): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($doctor->business_id !== $businessId, 403);

        $data = $request->validate([
            'department_id' => ['nullable', Rule::exists('hms_departments', 'id')->where('business_id', $businessId)],
            'name' => ['required', 'string', 'max:120'],
            'qualification' => ['nullable', 'string', 'max:120'],
            'specialization' => ['nullable', 'string', 'max:120'],
            'reg_no' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'consultation_fee' => ['nullable', 'numeric', 'min:0'],
            'schedule_days' => ['nullable', 'string', 'max:120'],
            'schedule_time' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'boolean'],
        ]);

        if (!empty($data['department_id'])) {
            abort_if(HmsDepartment::where('business_id', $businessId)->where('id', $data['department_id'])->doesntExist(), 403);
        }

        $doctor->update([
            'department_id' => $data['department_id'] ?? null,
            'name' => trim($data['name']),
            'qualification' => !empty($data['qualification']) ? trim($data['qualification']) : null,
            'specialization' => !empty($data['specialization']) ? trim($data['specialization']) : null,
            'reg_no' => !empty($data['reg_no']) ? trim($data['reg_no']) : null,
            'phone' => !empty($data['phone']) ? trim($data['phone']) : null,
            'email' => !empty($data['email']) ? trim($data['email']) : null,
            'consultation_fee' => (float) ($data['consultation_fee'] ?? 0),
            'schedule_days' => !empty($data['schedule_days']) ? trim($data['schedule_days']) : null,
            'schedule_time' => !empty($data['schedule_time']) ? trim($data['schedule_time']) : null,
            'status' => array_key_exists('status', $data) ? (bool) $data['status'] : $doctor->status,
        ]);

        return response()->json([
            'message' => __('Doctor updated successfully.'),
            'data' => $doctor->fresh()->load('department:id,name,code'),
        ]);
    }

    public function toggleDoctor(Request $request, HmsDoctor $doctor): JsonResponse
    {
        abort_if($doctor->business_id !== $request->user()->business_id, 403);
        $doctor->update(['status' => !$doctor->status]);
        return response()->json(['message' => __('Doctor status updated.'), 'data' => $doctor->fresh()]);
    }

    public function destroyDoctor(Request $request, HmsDoctor $doctor): JsonResponse
    {
        abort_if($doctor->business_id !== $request->user()->business_id, 403);
        $doctor->delete();
        return response()->json(['message' => __('Doctor deleted.')]);
    }

    // ------------------------------------------------------------------
    // Patients (UHID)
    // ------------------------------------------------------------------
    public function patients(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $rows = HmsPatient::where('business_id', $businessId)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('uhid', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('blood_group', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage);

        return $this->paginated($rows);
    }

    public function showPatient(Request $request, HmsPatient $patient): JsonResponse
    {
        abort_if($patient->business_id !== $request->user()->business_id, 403);
        return response()->json(['data' => $patient]);
    }

    public function storePatient(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'alt_phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['required', 'in:Male,Female,Other'],
            'dob' => ['nullable', 'date'],
            'age' => ['nullable', 'integer', 'min:0', 'max:150'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'address' => ['nullable', 'string', 'max:255'],
            'emergency_contact' => ['nullable', 'string', 'max:120'],
            'allergies' => ['nullable', 'string', 'max:255'],
            'chronic_conditions' => ['nullable', 'string', 'max:255'],
            'insurance_provider' => ['nullable', 'string', 'max:120'],
            'insurance_policy_no' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $patient = HmsPatient::create(array_merge($data, ['business_id' => $businessId]));

        return response()->json([
            'message' => __('Patient registered with UHID :uhid.', ['uhid' => $patient->uhid]),
            'data' => $patient,
        ], 201);
    }

    public function updatePatient(Request $request, HmsPatient $patient): JsonResponse
    {
        abort_if($patient->business_id !== $request->user()->business_id, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'alt_phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['required', 'in:Male,Female,Other'],
            'dob' => ['nullable', 'date'],
            'age' => ['nullable', 'integer', 'min:0', 'max:150'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'address' => ['nullable', 'string', 'max:255'],
            'emergency_contact' => ['nullable', 'string', 'max:120'],
            'allergies' => ['nullable', 'string', 'max:255'],
            'chronic_conditions' => ['nullable', 'string', 'max:255'],
            'insurance_provider' => ['nullable', 'string', 'max:120'],
            'insurance_policy_no' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $patient->update($data);

        return response()->json([
            'message' => __('Patient record updated successfully.'),
            'data' => $patient->fresh(),
        ]);
    }

    public function destroyPatient(Request $request, HmsPatient $patient): JsonResponse
    {
        abort_if($patient->business_id !== $request->user()->business_id, 403);
        $patient->delete();
        return response()->json(['message' => __('Patient deleted.')]);
    }

    private function paginated($paginator): JsonResponse
    {
        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
