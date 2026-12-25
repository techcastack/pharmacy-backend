<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\HmsAppointment;
use App\Models\HmsBed;
use App\Models\HmsDoctor;
use App\Models\HmsFrontdeskLog;
use App\Models\HmsHousekeepingTask;
use App\Models\HmsIpdAdmission;
use App\Models\HmsLabOrder;
use App\Models\HmsPatient;
use App\Models\HmsVisitorPass;
use App\Models\HmsWard;
use App\Models\HmsWardIndent;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HmsDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $today = Carbon::today()->toDateString();

        $totalPatients = HmsPatient::where('business_id', $businessId)->count();
        $patientsToday = HmsPatient::where('business_id', $businessId)->whereDate('created_at', $today)->count();

        $todayAppts = HmsAppointment::where('business_id', $businessId)
            ->whereDate('appointment_date', $today)
            ->get(['status', 'consultation_fee', 'payment_status']);

        $activeIpd = HmsIpdAdmission::where('business_id', $businessId)->where('status', 'admitted')->count();
        $dischargedToday = HmsIpdAdmission::where('business_id', $businessId)->whereDate('discharged_at', $today)->count();

        $beds = HmsBed::where('business_id', $businessId)->get(['status']);
        $totalBeds = $beds->count();
        $occupiedBeds = $beds->where('status', 'occupied')->count();
        $availableBeds = $beds->where('status', 'available')->count();
        $maintenanceBeds = $beds->where('status', 'maintenance')->count();

        $pendingIndents = HmsWardIndent::where('business_id', $businessId)->where('status', 'pending')->count();
        $labPending = HmsLabOrder::where('business_id', $businessId)->whereIn('status', ['ordered', 'sample_collected'])->count();
        $labAbnormal = HmsLabOrder::where('business_id', $businessId)->where('is_abnormal', true)->count();

        $hkAll = HmsHousekeepingTask::where('business_id', $businessId)->get(['status', 'completed_at']);
        $hkPending = $hkAll->where('status', 'pending')->count();
        $hkInProgress = $hkAll->where('status', 'in_progress')->count();
        $hkCompletedToday = $hkAll->filter(fn ($t) => $t->status === 'completed' && $t->completed_at && Carbon::parse($t->completed_at)->isToday())->count();

        $visitorsInside = HmsVisitorPass::where('business_id', $businessId)->where('status', 'inside')->count();
        $visitorsToday = HmsVisitorPass::where('business_id', $businessId)->whereDate('in_time', $today)->count();
        $openComplaints = HmsFrontdeskLog::where('business_id', $businessId)->where('log_type', 'complaint')->where('status', 'open')->count();
        $urgentOpenLogs = HmsFrontdeskLog::where('business_id', $businessId)->where('priority', 'urgent')->where('status', 'open')->count();
        $urgentLogs = HmsFrontdeskLog::where('business_id', $businessId)
            ->where('status', 'open')
            ->orderByRaw("CASE WHEN priority = 'urgent' THEN 0 ELSE 1 END")
            ->latest()
            ->limit(5)
            ->get(['id', 'log_type', 'name', 'subject', 'assigned_to', 'priority', 'status', 'created_at']);

        // 7-day OPD footfall trend
        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = Carbon::today()->subDays($i);
            $cnt = HmsAppointment::where('business_id', $businessId)
                ->whereDate('appointment_date', $d->toDateString())
                ->count();
            $trend[] = [
                'date' => $d->format('d M'),
                'opd' => $cnt,
            ];
        }

        $recentAdmissions = HmsIpdAdmission::with(['patient:id,uhid,name', 'ward:id,name', 'bed:id,bed_no', 'doctor:id,name'])
            ->where('business_id', $businessId)
            ->where('status', 'admitted')
            ->latest('admitted_at')
            ->limit(5)
            ->get();

        $todayQueue = HmsAppointment::with(['patient:id,uhid,name', 'doctor:id,name'])
            ->where('business_id', $businessId)
            ->whereDate('appointment_date', $today)
            ->orderBy('token_no')
            ->limit(8)
            ->get();

        return response()->json([
            'kpis' => [
                'total_patients' => $totalPatients,
                'patients_today' => $patientsToday,
                'active_doctors' => HmsDoctor::where('business_id', $businessId)->where('status', true)->count(),
                'opd_total_today' => $todayAppts->count(),
                'opd_waiting' => $todayAppts->where('status', 'waiting')->count(),
                'opd_in_consult' => $todayAppts->where('status', 'in_consultation')->count(),
                'opd_completed' => $todayAppts->where('status', 'completed')->count(),
                'opd_fees_today' => round((float) $todayAppts->where('payment_status', 'paid')->sum('consultation_fee'), 2),
                'active_ipd' => $activeIpd,
                'discharged_today' => $dischargedToday,
                'total_beds' => $totalBeds,
                'available_beds' => $availableBeds,
                'occupied_beds' => $occupiedBeds,
                'maintenance_beds' => $maintenanceBeds,
                'occupancy_pct' => $totalBeds > 0 ? round(($occupiedBeds / $totalBeds) * 100) : 0,
                'pending_indents' => $pendingIndents,
                'lab_pending' => $labPending,
                'lab_abnormal' => $labAbnormal,
                'hk_pending' => $hkPending,
                'hk_in_progress' => $hkInProgress,
                'hk_completed_today' => $hkCompletedToday,
                'visitors_inside' => $visitorsInside,
                'visitors_today' => $visitorsToday,
                'open_complaints' => $openComplaints,
                'urgent_open_logs' => $urgentOpenLogs,
            ],
            'trend' => $trend,
            'recent_admissions' => $recentAdmissions,
            'today_queue' => $todayQueue,
            'urgent_logs' => $urgentLogs,
        ]);
    }

    // ------------------------------------------------------------------
    // Housekeeping & Facility Maintenance
    // ------------------------------------------------------------------
    public function housekeeping(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $all = HmsHousekeepingTask::where('business_id', $businessId)->get(['status', 'completed_at']);
        $summary = [
            'pending' => $all->where('status', 'pending')->count(),
            'in_progress' => $all->where('status', 'in_progress')->count(),
            'completed_today' => $all->filter(fn ($t) => $t->status === 'completed' && $t->completed_at && Carbon::parse($t->completed_at)->isToday())->count(),
            'total' => $all->count(),
        ];

        $rows = HmsHousekeepingTask::with(['ward:id,name', 'bed:id,bed_no'])
            ->where('business_id', $businessId)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(fn ($sub) => $sub->where('area_name', 'like', "%{$search}%")->orWhere('assigned_to', 'like', "%{$search}%"));
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'summary' => $summary,
            'wards' => HmsWard::with('beds:id,ward_id,bed_no')->where('business_id', $businessId)->orderBy('name')->get(['id', 'name']),
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function storeHousekeeping(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'ward_id' => ['nullable', Rule::exists('hms_wards', 'id')->where('business_id', $businessId)],
            'bed_id' => ['nullable', Rule::exists('hms_beds', 'id')->where('business_id', $businessId)],
            'area_name' => ['required', 'string', 'max:120'],
            'task_type' => ['required', 'in:cleaning,sanitization,linen,waste,maintenance'],
            'priority' => ['nullable', 'in:routine,urgent'],
            'assigned_to' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $task = HmsHousekeepingTask::create([
            'business_id' => $request->user()->business_id,
            'ward_id' => $data['ward_id'] ?? null,
            'bed_id' => $data['bed_id'] ?? null,
            'area_name' => trim($data['area_name']),
            'task_type' => $data['task_type'],
            'priority' => $data['priority'] ?? 'routine',
            'assigned_to' => !empty($data['assigned_to']) ? trim($data['assigned_to']) : null,
            'status' => 'pending',
            'notes' => !empty($data['notes']) ? trim($data['notes']) : null,
        ]);

        return response()->json([
            'message' => __('Housekeeping task created.'),
            'data' => $task->load(['ward:id,name', 'bed:id,bed_no']),
        ], 201);
    }

    public function updateHousekeepingStatus(Request $request, HmsHousekeepingTask $task): JsonResponse
    {
        abort_if($task->business_id !== $request->user()->business_id, 403);
        $data = $request->validate([
            'status' => ['required', 'in:pending,in_progress,completed'],
        ]);

        $task->update([
            'status' => $data['status'],
            'completed_at' => $data['status'] === 'completed' ? now() : null,
        ]);

        return response()->json([
            'message' => __('Task marked :status.', ['status' => str_replace('_', ' ', $data['status'])]),
            'data' => $task->fresh(),
        ]);
    }

    public function destroyHousekeeping(Request $request, HmsHousekeepingTask $task): JsonResponse
    {
        abort_if($task->business_id !== $request->user()->business_id, 403);
        $task->delete();
        return response()->json(['message' => __('Housekeeping task deleted.')]);
    }
}
