<?php

namespace App\Http\Controllers\Api\Spa\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlanSubscribe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $type = $request->input('type', 'all'); // all | manual
        $paymentStatus = $request->input('payment_status', 'all'); // all | pending | paid | rejected
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $subscriptions = PlanSubscribe::query()
            ->with([
                'plan:id,subscriptionName,duration',
                'business:id,companyName,pictureUrl,business_category_id',
                'business.category:id,name',
                'gateway:id,name',
            ])
            ->when($type === 'manual', function ($q) {
                $q->whereHas('gateway', fn ($g) => $g->where('name', 'Manual'));
            })
            ->when($paymentStatus !== 'all', fn ($q) => $q->where('payment_status', $paymentStatus))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('duration', 'like', "%{$search}%")
                        ->orWhere('payment_status', 'like', "%{$search}%")
                        ->orWhereHas('plan', fn ($p) => $p->where('subscriptionName', 'like', "%{$search}%"))
                        ->orWhereHas('gateway', fn ($g) => $g->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('business', fn ($b) => $b->where('companyName', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $subscriptions->items(),
            'meta' => [
                'current_page' => $subscriptions->currentPage(),
                'last_page' => $subscriptions->lastPage(),
                'per_page' => $subscriptions->perPage(),
                'total' => $subscriptions->total(),
            ],
        ]);
    }

    public function approve(Request $request, PlanSubscribe $subscribe): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($subscribe, $validated) {
            $subscribe->loadMissing('plan', 'business');

            $subscribe->update([
                'payment_status' => 'paid',
                'notes' => $validated['notes'],
            ]);

            if ($subscribe->business && $subscribe->plan) {
                $subscribe->business->update([
                    'subscriptionDate' => now(),
                    'plan_subscribe_id' => $subscribe->id,
                    'will_expire' => now()->addDays((int) $subscribe->plan->duration),
                ]);
            }
        });

        return response()->json([
            'message' => __('Payment approved and subscription activated.'),
            'data' => $subscribe->fresh()->load(['plan:id,subscriptionName', 'business:id,companyName', 'gateway:id,name']),
        ]);
    }

    public function reject(Request $request, PlanSubscribe $subscribe): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:255'],
        ]);

        $subscribe->update([
            'payment_status' => 'rejected',
            'notes' => $validated['notes'],
        ]);

        return response()->json([
            'message' => __('Subscription payment rejected.'),
            'data' => $subscribe->fresh()->load(['plan:id,subscriptionName', 'business:id,companyName', 'gateway:id,name']),
        ]);
    }
}
