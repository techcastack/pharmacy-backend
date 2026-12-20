<?php

namespace App\Http\Controllers\Api\Spa\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $plans = Plan::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('subscriptionName', 'like', "%{$search}%")
                        ->orWhere('duration', 'like', "%{$search}%")
                        ->orWhere('subscriptionPrice', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $plans->items(),
            'meta' => [
                'current_page' => $plans->currentPage(),
                'last_page' => $plans->lastPage(),
                'per_page' => $plans->perPage(),
                'total' => $plans->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subscriptionName' => ['required', 'string', 'max:255'],
            'duration' => ['required', 'integer', 'min:1'],
            'subscriptionPrice' => ['required', 'numeric', 'min:0'],
            'offerPrice' => ['nullable', 'numeric', 'min:0'],
            'status' => ['boolean'],
            'features' => ['nullable', 'array'],
        ]);

        $plan = Plan::create([
            'subscriptionName' => $validated['subscriptionName'],
            'duration' => (string) $validated['duration'],
            'subscriptionPrice' => $validated['subscriptionPrice'],
            'offerPrice' => $validated['offerPrice'] ?? null,
            'status' => ($validated['status'] ?? true) ? 1 : 0,
            'features' => $validated['features'] ?? [],
        ]);

        return response()->json([
            'message' => __('Plan created successfully.'),
            'data' => $plan,
        ], 201);
    }

    public function update(Request $request, Plan $plan): JsonResponse
    {
        $validated = $request->validate([
            'subscriptionName' => ['required', 'string', 'max:255'],
            'duration' => ['required', 'integer', 'min:1'],
            'subscriptionPrice' => ['required', 'numeric', 'min:0'],
            'offerPrice' => ['nullable', 'numeric', 'min:0'],
            'status' => ['boolean'],
            'features' => ['nullable', 'array'],
        ]);

        $plan->update([
            'subscriptionName' => $validated['subscriptionName'],
            'duration' => (string) $validated['duration'],
            'subscriptionPrice' => $validated['subscriptionPrice'],
            'offerPrice' => $validated['offerPrice'] ?? null,
            'status' => ($validated['status'] ?? true) ? 1 : 0,
            'features' => $validated['features'] ?? $plan->features,
        ]);

        return response()->json([
            'message' => __('Plan updated successfully.'),
            'data' => $plan->fresh(),
        ]);
    }

    public function toggleStatus(Request $request, Plan $plan): JsonResponse
    {
        $status = $request->has('status') ? (int) (bool) $request->input('status') : ($plan->status ? 0 : 1);
        $plan->update(['status' => $status]);

        return response()->json([
            'message' => __('Plan status updated.'),
            'data' => $plan->fresh(),
        ]);
    }

    public function destroy(Plan $plan): JsonResponse
    {
        $plan->delete();

        return response()->json([
            'message' => __('Plan deleted successfully.'),
        ]);
    }
}
