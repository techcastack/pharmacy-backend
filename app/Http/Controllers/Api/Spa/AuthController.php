<?php

namespace App\Http\Controllers\Api\Spa;

use App\Http\Controllers\Controller;
use App\Mail\PasswordReset;
use App\Mail\RegistrationMail;
use App\Mail\WelcomeMail;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\Plan;
use App\Models\PlanSubscribe;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Nwidart\Modules\Facades\Module;
use Spatie\Permission\Models\Role;

class AuthController extends Controller
{
    private const ADMIN_ROLES = ['superadmin', 'admin', 'manager'];

    /**
     * Public list of active business categories for registration.
     */
    public function businessCategories(): JsonResponse
    {
        $categories = BusinessCategory::query()
            ->where('status', 1)
            ->latest()
            ->get(['id', 'name']);

        return response()->json([
            'data' => $categories,
        ]);
    }

    /**
     * Authenticate any valid user role for the React SPA.
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        /** @var User|null $user */
        $user = User::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('Invalid email or password.')],
            ]);
        }

        if (in_array($user->role, ['shop-owner', 'staff'], true)) {
            if (!Module::has('Business') || !Module::isEnabled('Business')) {
                return response()->json([
                    'message' => __('Business accounts cannot sign in right now.'),
                ], 403);
            }

            if ($user->remember_token && !$user->business_id) {
                $otpPayload = $this->issueOtp($user, WelcomeMail::class);

                return response()->json([
                    'needs_otp' => true,
                    'email' => $user->email,
                    'otp_expiration' => $otpPayload['otp_expiration'],
                    'message' => __('An OTP code has been sent to your email. Please verify to continue.'),
                ], 201);
            }
        }

        $token = $user->createToken('spa-web')->plainTextToken;

        return response()->json([
            'message' => __('Logged in successfully.'),
            'token' => $token,
            'user' => $this->serializeUser($user),
        ]);
    }

    /**
     * Register a new business & shop-owner user, sending email OTP.
     */
    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'companyName' => ['required', 'string', 'max:250'],
            'business_category_id' => ['required', 'exists:business_categories,id'],
            'phoneNumber' => ['required', 'string', 'max:15'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'max:100'],
            'address' => ['nullable', 'string', 'max:250'],
            'shopOpeningBalance' => ['nullable', 'numeric'],
        ]);

        if (User::where('email', $request->email)->exists()) {
            return response()->json([
                'message' => __('This email is already associated with an account.'),
            ], 409);
        }

        DB::beginTransaction();
        try {
            $freePlan = Plan::where('subscriptionPrice', '<=', 0)
                ->orWhere('offerPrice', '<=', 0)
                ->first();

            $business = Business::create([
                'address' => $request->address,
                'companyName' => $request->companyName,
                'phoneNumber' => $request->phoneNumber,
                'subscriptionDate' => $freePlan ? now() : null,
                'shopOpeningBalance' => $request->shopOpeningBalance ?? 0,
                'business_category_id' => $request->business_category_id,
                'will_expire' => $freePlan ? now()->addDays($freePlan->duration) : null,
            ]);

            $user = User::create([
                'business_id' => $business->id,
                'role' => 'shop-owner',
                'phone' => $request->phoneNumber,
                'name' => $business->companyName,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            if ($freePlan) {
                $subscribe = PlanSubscribe::create([
                    'plan_id' => $freePlan->id,
                    'business_id' => $business->id,
                    'duration' => $freePlan->duration,
                ]);

                $business->update([
                    'plan_subscribe_id' => $subscribe->id,
                ]);
            }

            $otpPayload = $this->issueOtp($user, RegistrationMail::class, $request->companyName);

            DB::commit();

            return response()->json([
                'message' => __('An OTP code has been sent to your email. Please verify to finish setup.'),
                'needs_otp' => true,
                'email' => $user->email,
                'otp_expiration' => $otpPayload['otp_expiration'],
            ], 201);
        } catch (\Throwable $th) {
            DB::rollBack();

            return response()->json([
                'message' => $th->getMessage() ?: __('Registration failed. Please contact the administrator.'),
            ], 422);
        }
    }

    /**
     * Verify registration/login OTP and issue a Sanctum token.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'string', 'min:4', 'max:15'],
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return response()->json(['message' => __('User not found.')], 404);
        }

        if ((string) $user->remember_token !== (string) $request->otp) {
            return response()->json(['message' => __('Invalid OTP code.')], 422);
        }

        if (!$user->email_verified_at || $user->email_verified_at->isPast()) {
            return response()->json(['message' => __('The verification OTP has expired.')], 400);
        }

        $user->update([
            'remember_token' => null,
            'email_verified_at' => now(),
        ]);

        $token = $user->createToken('spa-web')->plainTextToken;

        return response()->json([
            'message' => __('Account verified successfully.'),
            'token' => $token,
            'user' => $this->serializeUser($user),
        ]);
    }

    /**
     * Resend email verification OTP.
     */
    public function resendOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
        ]);

        $user = User::where('email', $request->email)->firstOrFail();
        $otpPayload = $this->issueOtp($user, WelcomeMail::class, $user->name);

        return response()->json([
            'message' => __('A new OTP code has been sent to your email.'),
            'otp_expiration' => $otpPayload['otp_expiration'],
        ]);
    }

    /**
     * Send password reset code to user email.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
        ]);

        $user = User::where('email', $request->email)->firstOrFail();
        $code = random_int(100000, 999999);
        $expire = now()->addHour();

        $user->update([
            'remember_token' => $code,
            'email_verified_at' => $expire,
        ]);

        $this->sendMail($user->email, new PasswordReset(['code' => $code]));

        return response()->json([
            'message' => __('Password reset code has been sent to your email.'),
        ]);
    }

    /**
     * Verify password reset code before allowing password update.
     */
    public function verifyResetCode(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'code' => ['required', 'string'],
        ]);

        $user = User::where('email', $request->email)->firstOrFail();

        if ((string) $user->remember_token !== (string) $request->code) {
            return response()->json(['message' => __('Invalid reset code.')], 422);
        }

        if (!$user->email_verified_at || $user->email_verified_at->isPast()) {
            return response()->json(['message' => __('The verification code has expired.')], 400);
        }

        return response()->json([
            'message' => __('Code verified successfully.'),
        ]);
    }

    /**
     * Reset password after verifying reset code.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'code' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = User::where('email', $request->email)->firstOrFail();

        if ((string) $user->remember_token !== (string) $request->code) {
            return response()->json(['message' => __('Invalid reset code.')], 422);
        }

        if (!$user->email_verified_at || $user->email_verified_at->isPast()) {
            return response()->json(['message' => __('The verification code has expired.')], 400);
        }

        $user->update([
            'password' => Hash::make($request->password),
            'remember_token' => null,
            'email_verified_at' => now(),
        ]);

        return response()->json([
            'message' => __('Your password has been updated. You can now sign in.'),
        ]);
    }

    /**
     * Return the currently authenticated user, role, permissions, and business info.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->serializeUser($request->user()),
        ]);
    }

    /**
     * Revoke the current SPA access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json([
            'message' => __('Signed out successfully.'),
        ]);
    }

    private function issueOtp(User $user, string $mailableClass, ?string $name = null): array
    {
        $code = random_int(100000, 999999);
        $visibilityMinutes = (int) config('app.otp_visibility_time', 3);
        $expire = now()->addMinutes($visibilityMinutes);

        $user->update([
            'remember_token' => $code,
            'email_verified_at' => $expire,
        ]);

        $this->sendMail($user->email, new $mailableClass([
            'code' => $code,
            'name' => $name ?? $user->name,
        ]));

        return [
            'otp_expiration' => now()->diffInSeconds($expire),
        ];
    }

    private function sendMail(string $recipient, object $mailable): void
    {
        if (!config('mail.mailers.smtp.username')) {
            throw new \RuntimeException(__('Mail service is not configured. Please contact your administrator.'));
        }

        if (config('app.queue_mail')) {
            Mail::to($recipient)->queue($mailable);
        } else {
            Mail::to($recipient)->send($mailable);
        }
    }

    private function serializeUser(User $user): array
    {
        $user->loadMissing('business');

        $permissions = $user->getAllPermissions()->pluck('name')->values()->all();

        // Fallback to role-linked permissions when `role` string column is populated without model_has_roles pivot
        if (empty($permissions) && $user->role) {
            $role = Role::where('name', $user->role)->first();
            if ($role) {
                $permissions = $role->permissions->pluck('name')->values()->all();
            }
        }

        $isAdmin = in_array($user->role, self::ADMIN_ROLES, true);
        $branches = !$isAdmin && $user->business_id
            ? $user->businesses()
                ->orderBy('businesses.companyName')
                ->get(['businesses.id', 'businesses.companyName', 'businesses.app_mode'])
                ->map(fn ($b) => [
                    'id' => $b->id,
                    'companyName' => $b->companyName,
                    'app_mode' => $b->app_mode ?? 'pharmacy',
                ])
                ->values()
                ->all()
            : [];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'is_admin' => $isAdmin,
            'image' => $user->image,
            'lang' => $user->lang ?? 'en',
            'business_id' => $user->business_id,
            'hms_doctor_id' => $user->hms_doctor_id,
            'staff_preset' => $user->staff_preset,
            'business' => $user->business ? [
                'id' => $user->business->id,
                'companyName' => $user->business->companyName,
                'will_expire' => $user->business->will_expire,
                'app_mode' => $user->business->app_mode ?? 'pharmacy',
                'enabled_modules' => $user->business->enabled_modules ?? null,
                'dl_number' => $user->business->dl_number ?? null,
            ] : null,
            'branches_count' => count($branches),
            'branches' => $branches,
            'visibility' => $user->visibility,
            'permissions' => $permissions,
        ];
    }
}
