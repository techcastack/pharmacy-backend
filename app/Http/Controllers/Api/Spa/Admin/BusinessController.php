<?php

namespace App\Http\Controllers\Api\Spa\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\Gateway;
use App\Models\Plan;
use App\Models\PlanSubscribe;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class BusinessController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status', 'all'); // all | active | expired
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $businesses = Business::query()
            ->with([
                'enrolled_plan:id,plan_id,payment_status,price',
                'enrolled_plan.plan:id,subscriptionName',
                'category:id,name',
                'users' => fn ($q) => $q->where('role', 'shop-owner')->select('id', 'business_id', 'email', 'name'),
            ])
            ->when($status === 'active', fn ($q) => $q->whereDate('will_expire', '>=', now()))
            ->when($status === 'expired', fn ($q) => $q->whereDate('will_expire', '<', now()))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('companyName', 'like', "%{$search}%")
                        ->orWhere('phoneNumber', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($cat) => $cat->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('enrolled_plan.plan', fn ($plan) => $plan->where('subscriptionName', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $businesses->items(),
            'meta' => [
                'current_page' => $businesses->currentPage(),
                'last_page' => $businesses->lastPage(),
                'per_page' => $businesses->perPage(),
                'total' => $businesses->total(),
            ],
            'plans' => Plan::where('status', 1)->orderBy('subscriptionPrice')->get(['id', 'subscriptionName', 'duration', 'subscriptionPrice', 'offerPrice']),
            'categories' => BusinessCategory::where('status', 1)->orderBy('name')->get(['id', 'name']),
            'gateways' => Gateway::where('status', 1)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'companyName' => ['required', 'string', 'max:250'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'phoneNumber' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:250'],
            'shopOpeningBalance' => ['nullable', 'numeric'],
            'business_category_id' => ['required', 'exists:business_categories,id'],
            'plan_id' => ['nullable', 'exists:plans,id'],
            'gateway_id' => ['nullable', 'exists:gateways,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $business = DB::transaction(function () use ($validated) {
            $opening = $validated['shopOpeningBalance'] ?? 0;

            $business = Business::create([
                'companyName' => $validated['companyName'],
                'address' => $validated['address'] ?? null,
                'phoneNumber' => $validated['phoneNumber'] ?? null,
                'shopOpeningBalance' => $opening,
                'remainingShopBalance' => $opening,
                'business_category_id' => $validated['business_category_id'],
            ]);

            User::create([
                'business_id' => $business->id,
                'role' => 'shop-owner',
                'name' => $validated['companyName'],
                'email' => $validated['email'],
                'phone' => $validated['phoneNumber'] ?? null,
                'password' => Hash::make($validated['password']),
                'email_verified_at' => now(),
                'lang' => 'en',
            ]);

            if (!empty($validated['plan_id'])) {
                $plan = Plan::findOrFail($validated['plan_id']);
                $subscribe = PlanSubscribe::create([
                    'plan_id' => $plan->id,
                    'notes' => $validated['notes'] ?? 'Assigned by Admin',
                    'duration' => $plan->duration,
                    'business_id' => $business->id,
                    'price' => $plan->offerPrice ?? $plan->subscriptionPrice,
                    'gateway_id' => $validated['gateway_id'] ?? null,
                    'payment_status' => 'paid',
                ]);

                $business->update([
                    'subscriptionDate' => now(),
                    'plan_subscribe_id' => $subscribe->id,
                    'will_expire' => now()->addDays((int) $plan->duration),
                ]);
            }

            return $business;
        });

        return response()->json([
            'message' => __('Business created successfully.'),
            'data' => $business->load(['enrolled_plan.plan', 'category']),
        ], 201);
    }

    public function update(Request $request, Business $business): JsonResponse
    {
        $owner = User::where('business_id', $business->id)->where('role', 'shop-owner')->first();

        $validated = $request->validate([
            'companyName' => ['required', 'string', 'max:250'],
            'email' => ['required', 'email', 'unique:users,email,' . ($owner?->id ?? 'NULL')],
            'password' => ['nullable', 'string', 'min:6'],
            'phoneNumber' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:250'],
            'shopOpeningBalance' => ['nullable', 'numeric'],
            'business_category_id' => ['required', 'exists:business_categories,id'],
        ]);

        DB::transaction(function () use ($business, $owner, $validated) {
            $business->update([
                'companyName' => $validated['companyName'],
                'address' => $validated['address'] ?? null,
                'phoneNumber' => $validated['phoneNumber'] ?? null,
                'shopOpeningBalance' => $validated['shopOpeningBalance'] ?? $business->shopOpeningBalance,
                'business_category_id' => $validated['business_category_id'],
            ]);

            if ($owner) {
                $owner->update([
                    'name' => $validated['companyName'],
                    'email' => $validated['email'],
                    'phone' => $validated['phoneNumber'] ?? null,
                    'password' => !empty($validated['password']) ? Hash::make($validated['password']) : $owner->password,
                ]);
            }
        });

        return response()->json([
            'message' => __('Business updated successfully.'),
            'data' => $business->fresh()->load(['enrolled_plan.plan', 'category']),
        ]);
    }

    public function upgradePlan(Request $request, Business $business): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'gateway_id' => ['nullable', 'exists:gateways,id'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($business, $validated) {
            $plan = Plan::findOrFail($validated['plan_id']);

            $subscribe = PlanSubscribe::create([
                'plan_id' => $plan->id,
                'payment_status' => 'paid',
                'notes' => $validated['notes'] ?? 'Upgraded by Admin',
                'duration' => $plan->duration,
                'business_id' => $business->id,
                'price' => $validated['price'] ?? ($plan->offerPrice ?? $plan->subscriptionPrice),
                'gateway_id' => $validated['gateway_id'] ?? null,
            ]);

            $business->update([
                'subscriptionDate' => now(),
                'plan_subscribe_id' => $subscribe->id,
                'will_expire' => now()->addDays((int) $plan->duration),
            ]);
        });

        return response()->json([
            'message' => __('Plan upgraded successfully.'),
            'data' => $business->fresh()->load(['enrolled_plan.plan', 'category']),
        ]);
    }

    public function destroy(Business $business): JsonResponse
    {
        $business->delete();

        return response()->json([
            'message' => __('Business deleted successfully.'),
        ]);
    }

    public function bulkDelete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:businesses,id'],
        ]);

        Business::whereIn('id', $validated['ids'])->delete();

        return response()->json([
            'message' => __('Selected businesses deleted successfully.'),
        ]);
    }
}
