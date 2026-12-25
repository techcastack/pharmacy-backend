<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\Gateway;
use App\Models\Option;
use App\Models\PaymentType;
use App\Models\Plan;
use App\Models\PlanSubscribe;
use App\Models\ProductSetting;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class StoreSettingsController extends Controller
{
    // Staff
    public function staff(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $users = User::where('business_id', $businessId)
            ->where('role', 'staff')
            ->latest()
            ->get(['id', 'name', 'email', 'phone', 'role', 'hms_doctor_id', 'staff_preset', 'visibility', 'created_at']);

        $business = Business::find($businessId);
        $hmsDoctors = ($business?->app_mode === 'hospital' && \Illuminate\Support\Facades\Schema::hasTable('hms_doctors'))
            ? \App\Models\HmsDoctor::where('business_id', $businessId)->where('status', true)->orderBy('name')->get(['id', 'name', 'specialization'])
            : [];

        return response()->json([
            'data' => $users,
            'hms_doctors' => $hmsDoctors,
            'app_mode' => $business?->app_mode ?? 'pharmacy',
        ]);
    }

    public function storeStaff(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6'],
            'hms_doctor_id' => ['nullable', 'integer'],
            'staff_preset' => ['nullable', 'string', 'max:40'],
            'visibility' => ['nullable', 'array'],
        ]);

        $staff = User::create([
            'business_id' => $request->user()->business_id,
            'hms_doctor_id' => !empty($validated['hms_doctor_id']) ? (int) $validated['hms_doctor_id'] : null,
            'staff_preset' => $validated['staff_preset'] ?? null,
            'role' => 'staff',
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'visibility' => $validated['visibility'] ?? [],
            'email_verified_at' => now(),
        ]);

        DB::table('business_user')->updateOrInsert(
            ['user_id' => $staff->id, 'business_id' => $request->user()->business_id],
            [
                'role' => 'staff',
                'hms_doctor_id' => $staff->hms_doctor_id,
                'staff_preset' => $staff->staff_preset,
                'visibility' => json_encode($staff->visibility ?? []),
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        return response()->json(['message' => __('Staff account created successfully.'), 'data' => $staff], 201);
    }

    public function destroyStaff(Request $request, User $user): JsonResponse
    {
        abort_if($user->business_id !== $request->user()->business_id || $user->role !== 'staff', 403);
        DB::table('business_user')->where('user_id', $user->id)->where('business_id', $request->user()->business_id)->delete();
        $user->delete();
        return response()->json(['message' => __('Staff account deleted.')]);
    }

    public function updateStaff(Request $request, User $user): JsonResponse
    {
        abort_if($user->business_id !== $request->user()->business_id || $user->role !== 'staff', 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,' . $user->id],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6'],
            'hms_doctor_id' => ['nullable', 'integer'],
            'staff_preset' => ['nullable', 'string', 'max:40'],
            'visibility' => ['nullable', 'array'],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? $user->phone,
            'hms_doctor_id' => array_key_exists('hms_doctor_id', $validated) ? (!empty($validated['hms_doctor_id']) ? (int) $validated['hms_doctor_id'] : null) : $user->hms_doctor_id,
            'staff_preset' => array_key_exists('staff_preset', $validated) ? $validated['staff_preset'] : $user->staff_preset,
            'visibility' => $validated['visibility'] ?? $user->visibility,
            'password' => !empty($validated['password']) ? Hash::make($validated['password']) : $user->password,
        ]);

        DB::table('business_user')->updateOrInsert(
            ['user_id' => $user->id, 'business_id' => $request->user()->business_id],
            [
                'role' => 'staff',
                'hms_doctor_id' => $user->hms_doctor_id,
                'staff_preset' => $user->staff_preset,
                'visibility' => json_encode($user->visibility ?? []),
                'updated_at' => now(),
            ],
        );

        return response()->json(['message' => __('Staff permissions updated.'), 'data' => $user->fresh()]);
    }

    // Payment Types
    public function paymentTypes(Request $request): JsonResponse
    {
        $rows = PaymentType::where('business_id', $request->user()->business_id)->latest()->get();
        return response()->json(['data' => $rows]);
    }

    public function storePaymentType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'status' => ['boolean'],
        ]);

        $item = PaymentType::create([
            'business_id' => $request->user()->business_id,
            'name' => $validated['name'],
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ]);

        return response()->json(['message' => __('Payment type created.'), 'data' => $item], 201);
    }

    public function togglePaymentType(Request $request, PaymentType $paymentType): JsonResponse
    {
        abort_if($paymentType->business_id !== $request->user()->business_id, 403);
        $paymentType->update(['status' => !$paymentType->status]);
        return response()->json(['message' => __('Status updated.'), 'data' => $paymentType->fresh()]);
    }

    public function destroyPaymentType(Request $request, PaymentType $paymentType): JsonResponse
    {
        abort_if($paymentType->business_id !== $request->user()->business_id, 403);
        $paymentType->delete();
        return response()->json(['message' => __('Payment type deleted.')]);
    }

    // Taxes
    public function taxes(Request $request): JsonResponse
    {
        $rows = Tax::where('business_id', $request->user()->business_id)->latest()->get();
        return response()->json(['data' => $rows]);
    }

    public function storeTax(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'status' => ['boolean'],
        ]);

        $tax = Tax::create([
            'business_id' => $request->user()->business_id,
            'name' => $validated['name'],
            'rate' => $validated['rate'],
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ]);

        return response()->json(['message' => __('Tax created successfully.'), 'data' => $tax], 201);
    }

    public function toggleTax(Request $request, Tax $tax): JsonResponse
    {
        abort_if($tax->business_id !== $request->user()->business_id, 403);
        $tax->update(['status' => !$tax->status]);
        return response()->json(['message' => __('Tax status updated.'), 'data' => $tax->fresh()]);
    }

    public function destroyTax(Request $request, Tax $tax): JsonResponse
    {
        abort_if($tax->business_id !== $request->user()->business_id, 403);
        $tax->delete();
        return response()->json(['message' => __('Tax deleted.')]);
    }

    // Store Settings & Profile
    public function settings(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $business = Business::with(['category:id,name', 'enrolled_plan.plan'])
            ->findOrFail($businessId);

        $invoiceSize = Option::where('key', 'invoice_setting_' . $businessId)->first()?->value ?? 'a4';
        $productSettings = ProductSetting::where('business_id', $businessId)->first()?->modules ?? [];
        $bizOpt = Option::where('key', 'business-settings')
            ->where('value->business_id', $businessId)
            ->first();

        return response()->json([
            'business' => $business,
            'business_settings' => $bizOpt?->value ?? [],
            'categories' => BusinessCategory::where('status', 1)->get(['id', 'name']),
            'invoice_size' => $invoiceSize,
            'product_settings' => $productSettings,
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $business = Business::findOrFail($request->user()->business_id);
        $validated = $request->validate([
            'companyName' => ['required', 'string', 'max:250'],
            'phoneNumber' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:250'],
            'business_category_id' => ['required', 'exists:business_categories,id'],
            'app_mode' => ['nullable', 'in:pharmacy,hospital'],
            'enabled_modules' => ['nullable', 'array'],
            'tax_name' => ['nullable', 'string', 'max:100'],
            'tax_no' => ['nullable', 'string', 'max:100'],
            'dl_number' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'sale_rounding_option' => ['nullable', 'string', 'max:50'],
            'invoice_note' => ['nullable', 'string', 'max:500'],
            'invoice_logo' => ['nullable', 'string', 'max:2000000'],
        ]);

        $business->update([
            'companyName' => $validated['companyName'],
            'phoneNumber' => $validated['phoneNumber'] ?? null,
            'address' => $validated['address'] ?? null,
            'business_category_id' => $validated['business_category_id'],
            'app_mode' => $validated['app_mode'] ?? ($business->app_mode ?? 'pharmacy'),
            'enabled_modules' => array_key_exists('enabled_modules', $validated)
                ? $validated['enabled_modules']
                : $business->enabled_modules,
            'tax_name' => $validated['tax_name'] ?? null,
            'tax_no' => $validated['tax_no'] ?? null,
            'dl_number' => array_key_exists('dl_number', $validated)
                ? $validated['dl_number']
                : $business->dl_number,
        ]);

        $bizOpt = Option::where('key', 'business-settings')
            ->where('value->business_id', $business->id)
            ->first();
        $existingVal = is_array($bizOpt?->value) ? $bizOpt->value : ['business_id' => $business->id];
        $newVal = array_merge($existingVal, [
            'business_id' => $business->id,
            'email' => $validated['email'] ?? ($existingVal['email'] ?? ''),
            'dl_no' => array_key_exists('dl_number', $validated)
                ? ($validated['dl_number'] ?? '')
                : ($existingVal['dl_no'] ?? ''),
            'sale_rounding_option' => $validated['sale_rounding_option'] ?? ($existingVal['sale_rounding_option'] ?? 'none'),
            'invoice_note' => $validated['invoice_note'] ?? ($existingVal['invoice_note'] ?? ''),
        ]);

        if (array_key_exists('invoice_logo', $validated)) {
            $logo = trim((string) ($validated['invoice_logo'] ?? ''));
            if ($logo === '') {
                $newVal['invoice_logo'] = '';
            } elseif (preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,/i', $logo) || str_starts_with($logo, 'http://') || str_starts_with($logo, 'https://')) {
                $newVal['invoice_logo'] = $logo;
            }
        }

        if ($bizOpt) {
            $bizOpt->update(['value' => $newVal]);
        } else {
            Option::create(['key' => 'business-settings', 'value' => $newVal]);
        }
        Cache::forget("business_setting_{$business->id}");

        return response()->json([
            'message' => __('Store settings updated.'),
            'business' => $business->fresh(),
            'business_settings' => $newVal,
        ]);
    }

    public function updateInvoiceSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'invoice_size' => ['required', 'in:a4,3_inch_80mm'],
        ]);

        $key = 'invoice_setting_' . $request->user()->business_id;
        Option::updateOrCreate(['key' => $key], ['value' => $validated['invoice_size']]);
        Cache::forget($key);

        return response()->json(['message' => __('Invoice print size updated.')]);
    }

    public function updateProductSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'modules' => ['required', 'array'],
        ]);

        $businessId = $request->user()->business_id;
        ProductSetting::updateOrCreate(
            ['business_id' => $businessId],
            ['modules' => $validated['modules']]
        );
        Cache::forget('product_setting_' . $businessId);

        return response()->json(['message' => __('Product field preferences saved.')]);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        return response()->json([
            'plans' => Plan::where('status', 1)->orderBy('subscriptionPrice')->get(),
            'gateways' => Gateway::where('status', 1)->orderBy('id')->get(['id', 'name', 'is_manual', 'instructions']),
            'history' => PlanSubscribe::with(['plan:id,subscriptionName', 'gateway:id,name'])
                ->where('business_id', $businessId)
                ->latest()
                ->get(),
        ]);
    }

    public function subscribePlan(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'gateway_id' => ['nullable', 'exists:gateways,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $plan = Plan::findOrFail($validated['plan_id']);
        $price = (float) ($plan->offerPrice ?? $plan->subscriptionPrice);
        $isFree = $price <= 0;

        $subscribe = DB::transaction(function () use ($businessId, $plan, $price, $isFree, $validated) {
            $sub = PlanSubscribe::create([
                'plan_id' => $plan->id,
                'business_id' => $businessId,
                'gateway_id' => $validated['gateway_id'] ?? null,
                'duration' => $plan->duration,
                'price' => $price,
                'notes' => $validated['notes'] ?? ($isFree ? 'Free plan activated' : 'Submitted from Store SPA'),
                'payment_status' => $isFree ? 'paid' : 'pending',
            ]);

            if ($isFree) {
                Business::where('id', $businessId)->update([
                    'subscriptionDate' => now(),
                    'plan_subscribe_id' => $sub->id,
                    'will_expire' => now()->addDays((int) $plan->duration),
                ]);
            }

            return $sub;
        });

        return response()->json([
            'message' => $isFree
                ? __('Free plan activated immediately.')
                : __('Subscription request submitted! Awaiting admin approval.'),
            'data' => $subscribe,
        ], 201);
    }

    public function notifications(Request $request): JsonResponse
    {
        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->take(25)
            ->get();

        $unreadCount = $notifications->count() < 25
            ? $notifications->whereNull('read_at')->count()
            : $request->user()->unreadNotifications()->count();

        return response()->json([
            'data' => $notifications,
            'unread_count' => $unreadCount,
        ]);
    }

    public function readAllNotifications(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);
        return response()->json(['message' => __('All notifications marked as read.')]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,' . $user->id],
            'phone' => ['nullable', 'string', 'max:30'],
            'current_password' => ['nullable', 'string'],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
        ]);

        if (!empty($validated['password'])) {
            if (empty($validated['current_password']) || !Hash::check($validated['current_password'], (string) $user->password)) {
                return response()->json(['message' => __('Current password does not match.')], 422);
            }
        }

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? $user->phone,
            'password' => !empty($validated['password']) ? Hash::make($validated['password']) : $user->password,
        ]);

        return response()->json([
            'message' => __('Profile updated successfully.'),
            'user' => $user->fresh(),
        ]);
    }
}
