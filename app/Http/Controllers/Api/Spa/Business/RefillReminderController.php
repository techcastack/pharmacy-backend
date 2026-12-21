<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\RefillReminder;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefillReminderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $bucket = strtolower(trim((string) $request->input('bucket', 'all')));
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $today = Carbon::today()->toDateString();
        $in7 = Carbon::today()->addDays(7)->toDateString();

        $allActive = RefillReminder::where('business_id', $businessId)
            ->where('status', 'active')
            ->get(['next_refill_date']);

        $overdue = 0;
        $dueToday = 0;
        $upcoming = 0;
        foreach ($allActive as $r) {
            $d = substr((string) $r->next_refill_date, 0, 10);
            if ($d < $today) {
                $overdue++;
            } elseif ($d === $today) {
                $dueToday++;
            } elseif ($d <= $in7) {
                $upcoming++;
            }
        }

        $rows = RefillReminder::where('business_id', $businessId)
            ->when($bucket === 'overdue', fn ($q) => $q->where('status', 'active')->whereDate('next_refill_date', '<', $today))
            ->when($bucket === 'today', fn ($q) => $q->where('status', 'active')->whereDate('next_refill_date', '=', $today))
            ->when($bucket === 'upcoming', fn ($q) => $q->where('status', 'active')->whereDate('next_refill_date', '>', $today)->whereDate('next_refill_date', '<=', $in7))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('customer_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('medicine_summary', 'like', "%{$search}%");
                });
            })
            ->orderBy('next_refill_date', 'asc')
            ->paginate($perPage);

        return response()->json([
            'summary' => [
                'overdue' => $overdue,
                'due_today' => $dueToday,
                'upcoming_7d' => $upcoming,
                'active_total' => $allActive->count(),
            ],
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'party_id' => ['nullable', 'integer'],
            'customer_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'medicine_summary' => ['required', 'string', 'max:255'],
            'refill_interval_days' => ['required', 'integer', 'min:1', 'max:365'],
            'next_refill_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $reminder = RefillReminder::create(array_merge($data, [
            'business_id' => $request->user()->business_id,
            'status' => 'active',
        ]));

        return response()->json([
            'message' => __('Refill reminder saved.'),
            'data' => $reminder,
        ], 201);
    }

    public function markReminded(Request $request, RefillReminder $refillReminder): JsonResponse
    {
        abort_if($refillReminder->business_id !== $request->user()->business_id, 403);
        $advance = $request->boolean('advance');
        $updates = ['last_reminded_at' => now()];

        if ($advance) {
            $base = Carbon::parse($refillReminder->next_refill_date);
            if ($base->lt(Carbon::today())) {
                $base = Carbon::today();
            }
            $updates['next_refill_date'] = $base->addDays(max(1, (int) $refillReminder->refill_interval_days))->toDateString();
        }

        $refillReminder->update($updates);

        return response()->json([
            'message' => $advance ? __('Refill completed & next date scheduled.') : __('Marked as reminded.'),
            'data' => $refillReminder->fresh(),
        ]);
    }

    public function destroy(Request $request, RefillReminder $refillReminder): JsonResponse
    {
        abort_if($refillReminder->business_id !== $request->user()->business_id, 403);
        $refillReminder->delete();
        return response()->json(['message' => __('Refill reminder deleted.')]);
    }
}
