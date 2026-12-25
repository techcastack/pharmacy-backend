<?php

namespace App\Library;

use Stripe\Stripe;
use App\Models\Gateway;
use Illuminate\Http\Request;

class StripeGateway
{
    public static function make_payment($array)
    {
        $gateway = Gateway::findOrFail($array['gateway_id']);
        Stripe::setApiKey($gateway->data['stripe_secret']);
        $amount = $array['pay_amount'] * 100;

        $session = \Stripe\Checkout\Session::create([
            'line_items'  => [
                [
                    'price_data' => [
                        'currency'     => 'USD',
                        'product_data' => [
                            "name" => $array['billName'],
                        ],
                        'unit_amount'  => $amount,
                    ],
                    'quantity' => 1,
                ],
            ],
            'mode' => 'payment',
            'metadata' => [
                'business_id' => (string) ($array['business_id'] ?? ''),
                'plan_id' => (string) ($array['plan_id'] ?? ''),
                'gateway_id' => (string) ($array['gateway_id'] ?? ''),
            ],
            'success_url' => route('payment.success') . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'  => route('payment.failed'),
        ]);

        session()->put('stripe_checkout_session_id', $session->id);

        return redirect()->away($session->url);
    }
}
