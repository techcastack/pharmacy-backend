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
            'features' => $this->normalizeFeatures($validated['features'] ?? []),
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
            'features' => array_key_exists('features', $validated)
                ? $this->normalizeFeatures($validated['features'] ?? [])
                : $plan->features,
        ]);

        return response()->json([
            'message' => __('Plan updated successfully.'),
            'data' => $plan->fresh(),
        ]);
    }

    private function normalizeFeatures(array $raw): array
    {
        $normalized = [];
        $index = 0;

        foreach ($raw as $entry) {
            $label = '';
            $enabled = false;

            if (is_array($entry) && array_key_exists('label', $entry)) {
                $label = trim((string) ($entry['label'] ?? ''));
                $enabled = (bool) ($entry['enabled'] ?? false);
            } elseif (is_array($entry) && isset($entry[0])) {
                $label = trim((string) $entry[0]);
                $enabled = isset($entry[1]) && (string) $entry[1] === '1';
            } elseif (is_string($entry)) {
                $label = trim($entry);
                $enabled = true;
            }

            if ($label === '') {
                continue;
            }

            $normalized['features_' . $index] = $enabled ? [$label, '1'] : [$label, '0'];
            $index++;
        }

        return $normalized;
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
