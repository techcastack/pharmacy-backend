<?php

namespace App\Http\Controllers\Api\Spa\Admin;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Gateway;
use App\Models\Notification;
use App\Models\Option;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class SettingsController extends Controller
{
    public function currencies(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $currencies = Currency::query()
            ->orderByDesc('is_default')
            ->orderByDesc('status')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('country_name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('symbol', 'like', "%{$search}%");
                });
            })
            ->paginate($perPage);

        return response()->json([
            'data' => $currencies->items(),
            'meta' => [
                'current_page' => $currencies->currentPage(),
                'last_page' => $currencies->lastPage(),
                'per_page' => $currencies->perPage(),
                'total' => $currencies->total(),
            ],
        ]);
    }

    public function storeCurrency(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:30', 'unique:currencies,name'],
            'country_name' => ['nullable', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10', 'unique:currencies,code'],
            'rate' => ['nullable', 'numeric', 'min:0'],
            'symbol' => ['nullable', 'string', 'max:5'],
            'position' => ['nullable', 'string', 'in:left,right'],
            'status' => ['boolean'],
        ]);

        $currency = Currency::create([
            ...$validated,
            'rate' => $validated['rate'] ?? 1,
            'position' => $validated['position'] ?? 'left',
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ]);

        return response()->json([
            'message' => __('Currency created successfully.'),
            'data' => $currency,
        ], 201);
    }

    public function updateCurrency(Request $request, Currency $currency): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:30', 'unique:currencies,name,' . $currency->id],
            'country_name' => ['nullable', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10', 'unique:currencies,code,' . $currency->id],
            'rate' => ['nullable', 'numeric', 'min:0'],
            'symbol' => ['nullable', 'string', 'max:5'],
            'position' => ['nullable', 'string', 'in:left,right'],
            'status' => ['boolean'],
        ]);

        $currency->update([
            ...$validated,
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ]);

        return response()->json([
            'message' => __('Currency updated successfully.'),
            'data' => $currency->fresh(),
        ]);
    }

    public function setDefaultCurrency(Currency $currency): JsonResponse
    {
        Currency::where('id', '!=', $currency->id)->update(['is_default' => 0]);
        $currency->update(['is_default' => 1, 'status' => 1]);
        Cache::forget('default_currency');

        return response()->json([
            'message' => __('Default currency updated.'),
            'data' => $currency->fresh(),
        ]);
    }

    public function destroyCurrency(Currency $currency): JsonResponse
    {
        if ($currency->is_default) {
            return response()->json(['message' => __('Cannot delete the default currency.')], 422);
        }

        $currency->delete();

        return response()->json([
            'message' => __('Currency deleted successfully.'),
        ]);
    }

    public function gateways(): JsonResponse
    {
        return response()->json([
            'data' => Gateway::with('currency:id,name,code,symbol')->orderBy('id')->get(),
            'currencies' => Currency::where('status', 1)->orderBy('name')->get(['id', 'name', 'code', 'symbol']),
        ]);
    }

    public function updateGateway(Request $request, Gateway $gateway): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'charge' => ['nullable', 'numeric', 'min:0'],
            'mode' => ['nullable', 'string', 'in:Sandbox,Live,sandbox,live'],
            'status' => ['boolean'],
            'instructions' => ['nullable', 'string'],
            'data' => ['nullable', 'array'],
        ]);

        $gateway->update([
            'name' => $validated['name'],
            'currency_id' => $validated['currency_id'] ?? $gateway->currency_id,
            'charge' => $validated['charge'] ?? $gateway->charge,
            'mode' => $validated['mode'] ?? $gateway->mode,
            'status' => ($validated['status'] ?? $gateway->status) ? 1 : 0,
            'instructions' => $validated['instructions'] ?? $gateway->instructions,
            'data' => $validated['data'] ?? $gateway->data,
        ]);

        return response()->json([
            'message' => __('Payment gateway updated successfully.'),
            'data' => $gateway->fresh()->load('currency:id,name,code,symbol'),
        ]);
    }

    public function generalSettings(): JsonResponse
    {
        $general = Option::where('key', 'general')->first();

        return response()->json([
            'data' => $general?->value ?? [],
        ]);
    }

    public function updateGeneralSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'copy_right' => ['nullable', 'string', 'max:255'],
            'admin_footer_text' => ['nullable', 'string', 'max:255'],
            'admin_footer_link_text' => ['nullable', 'string', 'max:255'],
            'admin_footer_link' => ['nullable', 'string', 'max:255'],
        ]);

        $general = Option::firstOrCreate(
            ['key' => 'general'],
            ['value' => [], 'status' => 1]
        );

        $merged = array_merge(is_array($general->value) ? $general->value : [], $validated);
        $general->update(['value' => $merged]);
        Cache::forget('general');

        return response()->json([
            'message' => __('General settings updated successfully.'),
            'data' => $general->fresh()->value,
        ]);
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
                return response()->json([
                    'message' => __('Current password does not match.'),
                ], 422);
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

        return response()->json([
            'message' => __('All notifications marked as read.'),
        ]);
    }
}
