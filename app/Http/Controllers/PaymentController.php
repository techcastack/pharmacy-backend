<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\User;
use App\Models\Gateway;
use App\Models\Business;
use App\Helpers\HasUploader;
use Illuminate\Http\Request;
use App\Models\PlanSubscribe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

class PaymentController extends Controller
{
    use HasUploader;
    /**
     * Display a listing of the resource.
    */
    public function index($id, $business_id)
    {
        $plan = Plan::findOrFail($id);
        session()->put('business_id', $business_id);
        $gateways = Gateway::with('currency:id,code,rate,symbol,position')->where('status', 1)->get();

        return view('payments.index', compact('gateways', 'plan'));
    }

    /**
     * Store a newly created resource in storage.
    */
    public function payment(Request $request, $plan_id, $gateway_id)
    {
        $request->validate([
            'phone' => 'max:15|min:5',
        ]);

        $plan = Plan::findOrFail($plan_id);
        $gateway = Gateway::findOrFail($gateway_id);
        $business = Business::findOrFail(session("business_id"));
        $user = User::where('business_id', $business->id)->firstOrFail();

        if ($gateway->is_manual) {
            $request->validate([
                'attachment' => 'required|file|max:2048|mimes:jpg,jpeg,png,webp,pdf',
            ]);

            DB::beginTransaction();
            try {

                $has_free_subscriptions = Plan::where('subscriptionPrice', '<=', 0)->orWhere('offerPrice', '<=', 0)->first();

                if ($plan->subscriptionPrice <= 0 && $has_free_subscriptions) {
                    return response()->json([
                        'status' => 406,
                        'message' => __('Sorry, you cannot subscribe to a free plan again.'),
                    ], 406);
                }

                $attachment = $request->attachment ? $this->upload($request, 'attachment') : NULL;

                $subscribe = PlanSubscribe::create([
                    'plan_id' => $plan->id,
                    'duration' => $plan->duration,
                    'business_id' => $business->id,
                    'price' => $plan->subscriptionPrice,
                    'gateway_id' => $gateway_id,
                    'payment_status' => 'unpaid',
                    'notes' => [
                        'manual_data' => $request->manual_data,
                        'attachment' => $attachment
                    ],
                ]);

                sendNotification($subscribe->id, route('admin.subscription-reports.index', ['id' => $subscribe->id]), __('New subscription purchased requested.'));

                DB::commit();
                return redirect(route('order.status', ['status' => 'success']))->with('message', __('New subscription purchased requested.'));

            } catch (\Exception $e) {
                DB::rollback();
                return redirect(route('order.status', ['status' => 'failed']))->with('message', __('Something went wrong!'));
            }
        }

        $amount = $plan->offerPrice ?? $plan->subscriptionPrice;

        if ($gateway->namespace == 'App\Library\SslCommerz') {
            Session::put('fund_callback.success_url', 'ssl-commerz/payment/success');
            Session::put('fund_callback.cancel_url', 'ssl-commerz/payment/failed');
        } else {
            Session::put('fund_callback.success_url', '/payment/success');
            Session::put('fund_callback.cancel_url', '/payment/failed');
        }

        $payment_data['currency'] = $gateway->currency->code ?? 'USD';
        $payment_data['email'] = $user->email;
        $payment_data['name'] = $business->phoneNumber;
        $payment_data['phone'] = $business->phoneNumber;
        $payment_data['billName'] = __('Make plan purchase payment');
        $payment_data['amount'] = $amount;
        $payment_data['mode'] = $gateway->mode;
        $payment_data['charge'] = $gateway->charge ?? 0;
        $payment_data['pay_amount'] = round(convert_money($amount, $gateway->currency) + $gateway->charge);
        $payment_data['gateway_id'] = $gateway->id;
        $payment_data['payment_type'] = 'plan_payment';
        $payment_data['request_from'] = 'merchant';
        $payment_data['business_id'] = $business->id;
        $payment_data['plan_id'] = $plan->id;

        foreach ($gateway->data ?? [] as $key => $info) {
            $payment_data[$key] = $info;
        }

        session()->put('gateway_id', $gateway->id);
        session()->put('plan', $plan);

        $redirect = $gateway->namespace::make_payment($payment_data);
        return $redirect;
    }

    public function success(Request $request)
    {
        DB::beginTransaction();
        try {

            $plan = session('plan');
            $gateway_id = session('gateway_id');

            if (!$plan || !$gateway_id) {
                return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Transaction failed, Please try again.'));
            }

            $gateway = Gateway::find($gateway_id);
            if (!$gateway) {
                return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Payment gateway not found.'));
            }

            $verified = (bool) session('payment_verified', false);

            // Verify server-to-server for Stripe Checkout sessions
            if ($gateway->namespace === 'App\Library\StripeGateway') {
                $expectedSessionId = (string) session('stripe_checkout_session_id', '');
                $sessionId = (string) $request->query('session_id', '');
                if ($expectedSessionId === '' || $sessionId === '' || !hash_equals($expectedSessionId, $sessionId)) {
                    Log::warning('Unverified Stripe payment success attempt blocked', ['gateway_id' => $gateway_id]);
                    DB::rollback();
                    return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Payment could not be verified.'));
                }

                \Stripe\Stripe::setApiKey($gateway->data['stripe_secret'] ?? '');
                $checkoutSession = \Stripe\Checkout\Session::retrieve($sessionId);
                if (($checkoutSession->payment_status ?? '') !== 'paid') {
                    Log::warning('Incomplete Stripe checkout session rejected', ['session_id' => $sessionId, 'status' => $checkoutSession->payment_status ?? null]);
                    DB::rollback();
                    return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Payment has not been completed.'));
                }
                $verified = true;
            }

            // Fail closed if the gateway callback did not explicitly verify payment server-side
            if (!$verified) {
                Log::warning('Unverified payment.success hit blocked', ['gateway_id' => $gateway_id, 'namespace' => $gateway->namespace]);
                DB::rollback();
                return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Payment verification required.'));
            }

            $business = Business::findOrFail(session("business_id"));
            $has_free_subscriptions = Plan::where('subscriptionPrice', '<=', 0)->orWhere('offerPrice', '<=', 0)->first();

            if ($plan->subscriptionPrice <= 0 && $has_free_subscriptions) {
                DB::rollback();
                return response()->json([
                    'status' => 406,
                    'message' => __('Sorry, you cannot subscribe to a free plan again.'),
                ], 406);
            }

            $subscribe = PlanSubscribe::create([
                            'plan_id' => $plan->id,
                            'duration' => $plan->duration,
                            'business_id' => $business->id,
                            'price' => $plan->subscriptionPrice,
                            'gateway_id' => $gateway_id,
                            'payment_status' => 'paid',
                        ]);

            $business->update([
                'subscriptionDate' => now(),
                'plan_subscribe_id' => $subscribe->id,
                'will_expire' => now()->addDays($plan->duration),
            ]);

            session()->forget(['gateway_id', 'plan', 'stripe_checkout_session_id', 'payment_verified']);

            DB::commit();
            return redirect(route('order.status', ['status' => 'success']))->with('message', __('New subscription order successfully.'));

        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Payment success verification failed', ['error' => $e->getMessage()]);
            return redirect(route('order.status', ['status' => 'failed']))->with('message', __('Something went wrong!'));
        }
    }

    public function failed()
    {
        return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Transaction failed, Please try again.'));
    }

    public function sslCommerzSuccess(Request $request)
    {
        DB::beginTransaction();
        try {

            if (!$request->value_a || !$request->value_b || !$request->value_c || !$request->val_id) {
                DB::rollback();
                return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Transaction failed, Please try again.'));
            }

            $plan = Plan::find($request->value_a);
            $gateway_id = $request->value_b;
            $gateway = Gateway::find($gateway_id);

            if (!$plan || !$gateway) {
                DB::rollback();
                return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Transaction failed, Please try again.'));
            }

            // Server-to-server SSLCommerz transaction validation
            $isSandbox = strtolower((string) $gateway->mode) === 'sandbox';
            $valUrl = $isSandbox
                ? 'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php'
                : 'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php';

            $valRes = Http::timeout(10)->get($valUrl, [
                'val_id' => $request->val_id,
                'store_id' => $gateway->data['store_id'] ?? '',
                'store_passwd' => $gateway->data['store_password'] ?? ($gateway->data['store_passwd'] ?? ''),
                'format' => 'json',
            ]);

            $valStatus = strtoupper((string) ($valRes->json('status') ?? ''));
            if (!$valRes->successful() || !in_array($valStatus, ['VALID', 'VALIDATED'], true)) {
                Log::warning('Unverified SSLCommerz callback rejected', ['val_id' => $request->val_id, 'status' => $valStatus]);
                DB::rollback();
                return redirect(route('order.status', ['status' => 'failed']))->with('error', __('Payment could not be verified.'));
            }

            $business = Business::findOrFail($request->value_c);
            $has_free_subscriptions = Plan::where('subscriptionPrice', '<=', 0)->orWhere('offerPrice', '<=', 0)->first();

            if ($plan->subscriptionPrice <= 0 && $has_free_subscriptions) {
                return response()->json([
                    'status' => 406,
                    'message' => __('Sorry, you cannot subscribe to a free plan again.'),
                ], 406);
            }

            $subscribe = PlanSubscribe::create([
                            'plan_id' => $plan->id,
                            'duration' => $plan->duration,
                            'business_id' => $business->id,
                            'price' => $plan->subscriptionPrice,
                            'gateway_id' => $gateway_id,
                            'payment_status' => 'paid',
                        ]);

            $business->update([
                'subscriptionDate' => now(),
                'plan_subscribe_id' => $subscribe->id,
                'will_expire' => now()->addDays($plan->duration),
            ]);

            session()->forget('gateway_id');
            session()->forget('plan');

            DB::commit();
            return redirect(route('order.status', ['status' => 'success']))->with('message', __('New subscription order successfully.'));

        } catch (\Exception $e) {
            DB::rollback();
            return redirect(route('order.status', ['status' => 'failed']))->with('message', __('Something went wrong!'));
        }
    }

    public function sslCommerzFailed()
    {
        return request('status');
    }

    public function orderStatus()
    {
        return request('status');
    }
}
