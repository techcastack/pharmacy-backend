<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Party;
use App\Models\PurchaseRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    public function isConfigured(): bool
    {
        return ! empty(config('services.whatsapp.token'))
            && ! empty(config('services.whatsapp.phone_number_id'));
    }

    public function formatPhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if (! $digits) {
            return null;
        }
        $cc = (string) config('services.whatsapp.country_code', '91');
        if (strlen($digits) === 10) {
            return $cc . $digits;
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return $cc . substr($digits, 1);
        }

        return $digits;
    }

    public function buildWaLink(
        PurchaseRequest $pr,
        ?Business $business,
        ?Party $supplier,
        array $items = []
    ): ?string {
        $to = $this->formatPhone($supplier?->phone);
        if (! $to) {
            return null;
        }

        $storeName = $business?->companyName ?: config('app.name', 'Store');
        $vendorName = $supplier?->name ?? $pr->vendor_name ?? 'Vendor';
        $date = Carbon::parse($pr->request_date)->format('d-m-Y');
        $lines = array_map(
            fn ($it) => '• ' . $it['product_name'] . ' × ' . $it['qty'],
            $items
        );

        $text = "Hello {$vendorName},\n"
            . "New Purchase Request *{$pr->request_no}* from *{$storeName}* (Date: {$date}).\n\n"
            . implode("\n", $lines) . "\n\n"
            . 'Please confirm availability, batch details & pricing.';

        return "https://wa.me/{$to}?text=" . rawurlencode($text);
    }

    /**
     * Send an approved Meta WhatsApp Cloud API utility template for a Purchase Request.
     *
     * @return array{sent: bool, skipped: bool, error: ?string}
     */
    public function sendPurchaseRequest(
        PurchaseRequest $pr,
        ?Business $business,
        ?Party $supplier,
        array $items = []
    ): array {
        if (! $this->isConfigured()) {
            return ['sent' => false, 'skipped' => true, 'error' => null];
        }

        $to = $this->formatPhone($supplier?->phone);
        if (! $to) {
            return ['sent' => false, 'skipped' => true, 'error' => 'Vendor phone number missing.'];
        }

        $token = (string) config('services.whatsapp.token');
        $phoneId = (string) config('services.whatsapp.phone_number_id');
        $version = (string) config('services.whatsapp.api_version', 'v21.0');
        $template = (string) config('services.whatsapp.pr_template', 'purchase_request');
        $lang = (string) config('services.whatsapp.pr_lang', 'en_US');

        $storeName = $business?->companyName ?: config('app.name', 'Store');
        $vendorName = $supplier?->name ?? $pr->vendor_name ?? 'Vendor';
        $date = Carbon::parse($pr->request_date)->format('d-m-Y');
        $itemSummary = implode(', ', array_map(
            fn ($it) => $it['product_name'] . ' x ' . $it['qty'],
            $items
        ));
        if (strlen($itemSummary) > 900) {
            $itemSummary = substr($itemSummary, 0, 897) . '...';
        }

        $endpoint = "https://graph.facebook.com/{$version}/{$phoneId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $lang],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $vendorName],
                            ['type' => 'text', 'text' => $pr->request_no],
                            ['type' => 'text', 'text' => $storeName],
                            ['type' => 'text', 'text' => $date],
                            ['type' => 'text', 'text' => $itemSummary ?: '-'],
                        ],
                    ],
                ],
            ],
        ];

        try {
            $res = Http::withToken($token)->timeout(8)->post($endpoint, $payload);
            if ($res->successful()) {
                return ['sent' => true, 'skipped' => false, 'error' => null];
            }

            $errMsg = (string) ($res->json('error.message') ?? $res->body());
            Log::warning('WhatsApp Cloud API failed', [
                'purchase_request_id' => $pr->id,
                'status' => $res->status(),
                'error' => $errMsg,
            ]);

            return ['sent' => false, 'skipped' => false, 'error' => $errMsg];
        } catch (\Throwable $e) {
            Log::warning('WhatsApp Cloud API exception', [
                'purchase_request_id' => $pr->id,
                'error' => $e->getMessage(),
            ]);

            return ['sent' => false, 'skipped' => false, 'error' => $e->getMessage()];
        }
    }
}
