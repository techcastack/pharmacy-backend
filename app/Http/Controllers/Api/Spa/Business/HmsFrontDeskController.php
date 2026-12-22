<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\HmsBed;
use App\Models\HmsFrontdeskLog;
use App\Models\HmsPatient;
use App\Models\HmsVisitorPass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HmsFrontDeskController extends Controller
{
    // ---- Visitor Passes ----
    public function visitorPasses(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));
        $perPage = min(50, max(10, (int) $request->input('per_page', 15)));

        $query = HmsVisitorPass::with([
            'patient:id,uhid,name',
            'bed:id,bed_no,ward_id',
            'bed.ward:id,name',
            'issuer:id,name',
        ])
            ->where('business_id', $businessId)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('pass_no', 'like', "%{$search}%")
                        ->orWhere('visitor_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('uhid', 'like', "%{$search}%"));
                });
            })
            ->latest('in_time');

        $paginated = $query->paginate($perPage);
        $today = now()->toDateString();

        $summary = [
            'inside_now' => HmsVisitorPass::where('business_id', $businessId)->where('status', 'inside')->count(),
            'issued_today' => HmsVisitorPass::where('business_id', $businessId)->whereDate('in_time', $today)->count(),
            'left_today' => HmsVisitorPass::where('business_id', $businessId)->where('status', 'left')->whereDate('out_time', $today)->count(),
        ];

        $patients = HmsPatient::where('business_id', $businessId)
            ->latest()
            ->limit(150)
            ->get(['id', 'uhid', 'name']);

        $occupiedBeds = HmsBed::with('ward:id,name')
            ->where('business_id', $businessId)
            ->orderBy('bed_no')
            ->get(['id', 'ward_id', 'bed_no', 'status']);

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
            'summary' => $summary,
            'patients' => $patients,
            'beds' => $occupiedBeds,
        ]);
    }

    public function storeVisitorPass(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'visitor_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'patient_id' => ['nullable', 'integer'],
            'bed_id' => ['nullable', 'integer'],
            'relation' => ['nullable', 'string', 'max:60'],
            'purpose' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        if (!empty($data['patient_id'])) {
            HmsPatient::where('business_id', $businessId)->findOrFail($data['patient_id']);
        }
        if (!empty($data['bed_id'])) {
            HmsBed::where('business_id', $businessId)->findOrFail($data['bed_id']);
        }

        $pass = HmsVisitorPass::create([
            'business_id' => $businessId,
            'patient_id' => $data['patient_id'] ?? null,
            'bed_id' => $data['bed_id'] ?? null,
            'visitor_name' => trim($data['visitor_name']),
            'phone' => !empty($data['phone']) ? trim($data['phone']) : null,
            'relation' => !empty($data['relation']) ? trim($data['relation']) : null,
            'purpose' => !empty($data['purpose']) ? trim($data['purpose']) : 'Family',
            'in_time' => now(),
            'status' => 'inside',
            'notes' => !empty($data['notes']) ? trim($data['notes']) : null,
            'issued_by' => $request->user()->id,
        ]);

        return response()->json([
            'message' => __('Visitor pass issued.'),
            'data' => $pass->load(['patient:id,uhid,name', 'bed:id,bed_no,ward_id', 'bed.ward:id,name', 'issuer:id,name']),
        ], 201);
    }

    public function markVisitorOut(Request $request, HmsVisitorPass $pass): JsonResponse
    {
        abort_if($pass->business_id !== $request->user()->business_id, 403);
        $pass->update([
            'status' => 'left',
            'out_time' => now(),
        ]);

        return response()->json([
            'message' => __('Visitor marked as left.'),
            'data' => $pass->fresh(['patient:id,uhid,name', 'bed:id,bed_no,ward_id', 'bed.ward:id,name']),
        ]);
    }

    public function destroyVisitorPass(Request $request, HmsVisitorPass $pass): JsonResponse
    {
        abort_if($pass->business_id !== $request->user()->business_id, 403);
        $pass->delete();
        return response()->json(['message' => __('Visitor pass deleted.')]);
    }

    // ---- Call, Message & Complaint Logs ----
    public function logs(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $logType = $request->input('log_type');
        $status = $request->input('status');
        $priority = $request->input('priority');
        $search = trim((string) $request->input('search', ''));
        $perPage = min(50, max(10, (int) $request->input('per_page', 15)));

        $query = HmsFrontdeskLog::with('logger:id,name')
            ->where('business_id', $businessId)
            ->when($logType, fn ($q) => $q->where('log_type', $logType))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($priority, fn ($q) => $q->where('priority', $priority))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%")
                        ->orWhere('assigned_to', 'like', "%{$search}%");
                });
            })
            ->latest();

        $paginated = $query->paginate($perPage);

        $baseBiz = HmsFrontdeskLog::where('business_id', $businessId);
        $summary = [
            'open_calls' => (clone $baseBiz)->where('log_type', 'call')->where('status', 'open')->count(),
            'open_messages' => (clone $baseBiz)->where('log_type', 'message')->where('status', 'open')->count(),
            'open_complaints' => (clone $baseBiz)->where('log_type', 'complaint')->where('status', 'open')->count(),
            'urgent_open' => (clone $baseBiz)->where('priority', 'urgent')->where('status', 'open')->count(),
        ];

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
            'summary' => $summary,
        ]);
    }

    public function storeLog(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'log_type' => ['required', 'in:call,message,complaint'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'assigned_to' => ['nullable', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'priority' => ['nullable', 'in:normal,urgent'],
        ]);

        $log = HmsFrontdeskLog::create([
            'business_id' => $businessId,
            'log_type' => $data['log_type'],
            'name' => trim($data['name']),
            'phone' => !empty($data['phone']) ? trim($data['phone']) : null,
            'assigned_to' => !empty($data['assigned_to']) ? trim($data['assigned_to']) : null,
            'subject' => trim($data['subject']),
            'notes' => !empty($data['notes']) ? trim($data['notes']) : null,
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'open',
            'logged_by' => $request->user()->id,
        ]);

        return response()->json([
            'message' => __('Entry saved.'),
            'data' => $log->load('logger:id,name'),
        ], 201);
    }

    public function updateLogStatus(Request $request, HmsFrontdeskLog $log): JsonResponse
    {
        abort_if($log->business_id !== $request->user()->business_id, 403);
        $data = $request->validate([
            'status' => ['required', 'in:open,done'],
        ]);

        $log->update([
            'status' => $data['status'],
            'resolved_at' => $data['status'] === 'done' ? now() : null,
        ]);

        return response()->json([
            'message' => $data['status'] === 'done' ? __('Marked as done.') : __('Reopened.'),
            'data' => $log->fresh('logger:id,name'),
        ]);
    }

    public function destroyLog(Request $request, HmsFrontdeskLog $log): JsonResponse
    {
        abort_if($log->business_id !== $request->user()->business_id, 403);
        $log->delete();
        return response()->json(['message' => __('Entry deleted.')]);
    }
}
