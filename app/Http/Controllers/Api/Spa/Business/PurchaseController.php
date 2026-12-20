<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Mail\PurchaseRequestMail;
use App\Models\Business;
use App\Models\Option;
use App\Models\Party;
use App\Models\PaymentType;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseDetails;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnDetail;
use App\Models\Stock;
use App\Models\Tax;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PurchaseController extends Controller
{
    public function init(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $paymentTypes = PaymentType::where('business_id', $businessId)->where('status', 1)->get(['id', 'name']);
        if ($paymentTypes->isEmpty()) {
            $paymentTypes = collect([PaymentType::firstOrCreate(['business_id' => $businessId, 'name' => 'Cash'], ['status' => 1])]);
        }

        return response()->json([
            'business' => Business::where('id', $businessId)->first(['id', 'companyName', 'address', 'phoneNumber']),
            'suppliers' => Party::where('business_id', $businessId)->where('type', 'Supplier')->latest()->get(['id', 'name', 'phone', 'email', 'due']),
            'products' => Product::with('category:id,categoryName')
                ->where('business_id', $businessId)
                ->withSum('stocks', 'productStock')
                ->latest()
                ->get(['id', 'productName', 'productCode', 'category_id', 'images', 'purchase_without_tax', 'purchase_with_tax', 'profit_percent', 'sales_price', 'wholesale_price']),
            'taxes' => Tax::where('business_id', $businessId)->where('status', 1)->get(['id', 'name', 'rate']),
            'payment_types' => $paymentTypes,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $purchases = Purchase::with(['party:id,name,phone', 'payment_type:id,name', 'tax:id,name,rate', 'details.product:id,productName'])
            ->withCount('purchaseReturns')
            ->where('business_id', $businessId)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoiceNumber', 'like', "%{$search}%")
                        ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $purchases->items(),
            'meta' => [
                'current_page' => $purchases->currentPage(),
                'last_page' => $purchases->lastPage(),
                'per_page' => $purchases->perPage(),
                'total' => $purchases->total(),
            ],
        ]);
    }

    public function show(Request $request, Purchase $purchase): JsonResponse
    {
        abort_if($purchase->business_id !== $request->user()->business_id, 403);
        return response()->json([
            'data' => $purchase->load(['party', 'payment_type:id,name', 'details.product:id,productName,productCode']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $validated = $request->validate([
            'party_id' => ['required', 'exists:parties,id'],
            'purchase_request_id' => ['nullable', 'integer'],
            'payment_type_id' => ['required', 'exists:payment_types,id'],
            'tax_id' => ['nullable', 'exists:taxes,id'],
            'tax_rate' => ['nullable', 'numeric', 'min:0'],
            'discountAmount' => ['nullable', 'numeric', 'min:0'],
            'discount_type' => ['nullable', 'in:flat,percent'],
            'shipping_charge' => ['nullable', 'numeric', 'min:0'],
            'receive_amount' => ['nullable', 'numeric', 'min:0'],
            'purchaseDate' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.batch_no' => ['required', 'string', 'max:100'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.purchase_without_tax' => ['nullable', 'numeric', 'min:0'],
            'items.*.purchase_with_tax' => ['required', 'numeric', 'min:0'],
            'items.*.profit_percent' => ['nullable', 'numeric'],
            'items.*.sales_price' => ['required', 'numeric', 'min:0'],
            'items.*.wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.dealer_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.expire_date' => ['nullable', 'date'],
            'items.*.mfg_date' => ['nullable', 'date'],
        ]);

        return DB::transaction(function () use ($businessId, $validated, $request) {
            $subtotal = collect($validated['items'])->sum(fn ($i) => (float) $i['purchase_with_tax'] * (float) $i['qty']);
            $tax = !empty($validated['tax_id']) ? Tax::find($validated['tax_id']) : null;
            $effectiveTaxRate = isset($validated['tax_rate']) ? (float) $validated['tax_rate'] : (float) ($tax?->rate ?? 0);
            $taxAmount = ($subtotal * $effectiveTaxRate) / 100;

            $rawDiscount = (float) ($validated['discountAmount'] ?? 0);
            $discountAmount = ($validated['discount_type'] ?? 'flat') === 'percent'
                ? ($subtotal * $rawDiscount) / 100
                : $rawDiscount;

            $shipping = (float) ($validated['shipping_charge'] ?? 0);
            $totalAmount = max(0, $subtotal + $taxAmount - $discountAmount + $shipping);

            $receiveAmount = (float) ($validated['receive_amount'] ?? $totalAmount);
            $changeAmount = max($receiveAmount - $totalAmount, 0);
            $dueAmount = max($totalAmount - $receiveAmount, 0);
            $paidAmount = $receiveAmount - $changeAmount;

            if ($dueAmount > 0) {
                $party = Party::findOrFail($validated['party_id']);
                $party->update(['due' => $party->due + $dueAmount]);
            }

            $business = Business::findOrFail($businessId);
            $business->update(['remainingShopBalance' => $business->remainingShopBalance - $paidAmount]);

            $purchase = Purchase::create([
                'business_id' => $businessId,
                'user_id' => $request->user()->id,
                'party_id' => $validated['party_id'],
                'tax_id' => $validated['tax_id'] ?? null,
                'tax_amount' => $taxAmount,
                'discountAmount' => $discountAmount,
                'discount_type' => $validated['discount_type'] ?? 'flat',
                'discount_percent' => ($validated['discount_type'] ?? 'flat') === 'percent' ? $rawDiscount : 0,
                'totalAmount' => $totalAmount,
                'paidAmount' => $paidAmount,
                'change_amount' => $changeAmount,
                'dueAmount' => $dueAmount,
                'payment_type_id' => $validated['payment_type_id'],
                'shipping_charge' => $shipping,
                'purchaseDate' => $validated['purchaseDate'] ?? now(),
                'status' => 'final',
                'isPaid' => $dueAmount > 0 ? 0 : 1,
            ]);

            $details = [];
            foreach ($validated['items'] as $item) {
                $existing = Stock::where([
                    'batch_no' => $item['batch_no'],
                    'business_id' => $businessId,
                    'product_id' => $item['product_id'],
                ])->first();

                $stock = Stock::updateOrCreate(
                    ['batch_no' => $item['batch_no'], 'business_id' => $businessId, 'product_id' => $item['product_id']],
                    [
                        'productStock' => ($existing->productStock ?? 0) + (float) $item['qty'],
                        'purchase_without_tax' => $item['purchase_without_tax'] ?? $item['purchase_with_tax'],
                        'purchase_with_tax' => $item['purchase_with_tax'],
                        'profit_percent' => $item['profit_percent'] ?? 0,
                        'sales_price' => $item['sales_price'],
                        'wholesale_price' => $item['wholesale_price'] ?? $item['sales_price'],
                        'dealer_price' => $item['dealer_price'] ?? $item['sales_price'],
                        'mfg_date' => $item['mfg_date'] ?? null,
                        'expire_date' => $item['expire_date'] ?? null,
                    ]
                );

                $details[] = [
                    'stock_id' => $stock->id,
                    'purchase_id' => $purchase->id,
                    'product_id' => $item['product_id'],
                    'batch_no' => $item['batch_no'],
                    'quantities' => $item['qty'],
                    'purchase_without_tax' => $item['purchase_without_tax'] ?? $item['purchase_with_tax'],
                    'purchase_with_tax' => $item['purchase_with_tax'],
                    'profit_percent' => $item['profit_percent'] ?? 0,
                    'sales_price' => $item['sales_price'],
                    'wholesale_price' => $item['wholesale_price'] ?? $item['sales_price'],
                    'dealer_price' => $item['dealer_price'] ?? $item['sales_price'],
                    'expire_date' => $item['expire_date'] ?? null,
                    'mfg_date' => $item['mfg_date'] ?? null,
                ];
            }

            PurchaseDetails::insert($details);

            if (! empty($validated['purchase_request_id'])) {
                PurchaseRequest::where('business_id', $businessId)
                    ->where('id', $validated['purchase_request_id'])
                    ->update([
                        'purchase_id' => $purchase->id,
                        'status' => 'Accepted',
                    ]);
            }

            return response()->json([
                'message' => __('Purchase saved and stock updated.'),
                'data' => $purchase->fresh()->load(['party:id,name,phone', 'payment_type:id,name', 'tax:id,name,rate', 'details.product:id,productName']),
            ], 201);
        });
    }

    public function destroy(Request $request, Purchase $purchase): JsonResponse
    {
        abort_if($purchase->business_id !== $request->user()->business_id, 403);
        $purchase->delete();
        return response()->json(['message' => __('Purchase deleted successfully.')]);
    }

    public function returns(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $returns = PurchaseReturn::with(['purchase:id,invoiceNumber,party_id,totalAmount', 'purchase.party:id,name'])
            ->withSum('details as total_return_amount', 'return_amount')
            ->where('business_id', $businessId)
            ->latest()
            ->paginate(10);

        return response()->json([
            'data' => $returns->items(),
            'meta' => [
                'current_page' => $returns->currentPage(),
                'last_page' => $returns->lastPage(),
                'per_page' => $returns->perPage(),
                'total' => $returns->total(),
            ],
        ]);
    }

    public function storeReturn(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $validated = $request->validate([
            'purchase_id' => ['required', 'exists:purchases,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_detail_id' => ['required', 'exists:purchase_details,id'],
            'items.*.return_qty' => ['required', 'numeric', 'min:0.01'],
        ]);

        return DB::transaction(function () use ($businessId, $validated) {
            $purchase = Purchase::with('details')->where('business_id', $businessId)->findOrFail($validated['purchase_id']);
            $pr = PurchaseReturn::create([
                'business_id' => $businessId,
                'purchase_id' => $purchase->id,
                'return_date' => now(),
            ]);

            $totalReturnAmount = 0;
            $details = [];

            foreach ($validated['items'] as $row) {
                $detail = $purchase->details->firstWhere('id', $row['purchase_detail_id']);
                if (!$detail || $row['return_qty'] > $detail->quantities) {
                    abort(422, 'Invalid return quantity.');
                }

                $returnAmount = (float) $detail->purchase_with_tax * (float) $row['return_qty'];
                $stock = Stock::where('business_id', $businessId)->where('id', $detail->stock_id)->first();
                if ($stock) {
                    $stock->decrement('productStock', min($stock->productStock, $row['return_qty']));
                }

                $detail->update(['quantities' => $detail->quantities - $row['return_qty']]);
                $totalReturnAmount += $returnAmount;

                $details[] = [
                    'purchase_detail_id' => $detail->id,
                    'purchase_return_id' => $pr->id,
                    'return_qty' => $row['return_qty'],
                    'business_id' => $businessId,
                    'return_amount' => $returnAmount,
                ];
            }

            PurchaseReturnDetail::insert($details);

            if ($purchase->party_id) {
                $party = Party::find($purchase->party_id);
                if ($party) {
                    $party->update(['due' => max(0, $party->due - $totalReturnAmount)]);
                }
            }

            $purchase->update([
                'totalAmount' => max(0, $purchase->totalAmount - $totalReturnAmount),
                'dueAmount' => max(0, $purchase->dueAmount - $totalReturnAmount),
            ]);

            return response()->json([
                'message' => __('Purchase return processed successfully.'),
                'data' => $pr,
            ], 201);
        });
    }

    public function requests(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->query('search', ''));

        $rows = PurchaseRequest::with([
            'party:id,name,email,phone',
            'items',
            'purchase.party:id,name,phone',
            'purchase.payment_type:id,name',
            'purchase.tax:id,name,rate',
            'purchase.details.product:id,productName',
        ])
            ->where('business_id', $businessId)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($qq) use ($search) {
                    $qq->where('request_no', 'like', "%{$search}%")
                        ->orWhere('vendor_name', 'like', "%{$search}%")
                        ->orWhereHas('party', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function showRequest(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        abort_if($purchaseRequest->business_id !== $request->user()->business_id, 403);

        return response()->json([
            'data' => $purchaseRequest->load(['party:id,name,email,phone', 'items']),
        ]);
    }

    public function storeRequest(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $data = $request->validate([
            'party_id' => ['nullable', 'integer'],
            'vendor_name' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_name' => ['nullable', 'string', 'max:255'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ]);

        $supplier = null;
        $mailItems = [];

        $pr = DB::transaction(function () use ($request, $businessId, $data, &$supplier, &$mailItems) {
            $count = PurchaseRequest::where('business_id', $businessId)->count();
            $requestNo = 'PR-' . str_pad((string) ($count + 1), 5, '0', STR_PAD_LEFT);

            $vendorName = $data['vendor_name'] ?? 'Any Vendor';
            if (! empty($data['party_id'])) {
                $supplier = Party::where('business_id', $businessId)->find($data['party_id']);
                if ($supplier) {
                    $vendorName = $supplier->name;
                }
            }

            $pr = PurchaseRequest::create([
                'business_id' => $businessId,
                'user_id' => $request->user()->id,
                'party_id' => $data['party_id'] ?? null,
                'vendor_name' => $vendorName,
                'request_no' => $requestNo,
                'request_date' => now()->toDateString(),
                'status' => 'Pending',
            ]);

            foreach ($data['items'] as $item) {
                $prod = Product::where('business_id', $businessId)->find($item['product_id']);
                $pName = $prod?->productName ?? ($item['product_name'] ?? 'Product');
                $qty = (int) $item['qty'];
                PurchaseRequestItem::create([
                    'purchase_request_id' => $pr->id,
                    'product_id' => $item['product_id'],
                    'product_name' => $pName,
                    'qty' => $qty,
                ]);
                $mailItems[] = [
                    'product_name' => $pName,
                    'product_code' => $prod?->productCode ?? null,
                    'qty' => $qty,
                ];
            }

            return $pr;
        });

        $mailSent = false;
        $whatsappSent = false;
        $whatsappUrl = null;
        $message = __('Purchase request :no created successfully.', ['no' => $pr->request_no]);
        $business = Business::find($businessId);

        // Store email from Store Settings (options -> business-settings) for CC
        $bizOpt = Option::where('key', 'business-settings')
            ->where('value->business_id', $businessId)
            ->first();
        $storeEmail = trim((string) (is_array($bizOpt?->value) ? ($bizOpt->value['email'] ?? '') : ''));
        $validCc = $storeEmail !== ''
            && filter_var($storeEmail, FILTER_VALIDATE_EMAIL)
            && strtolower($storeEmail) !== strtolower((string) ($supplier?->email ?? ''));

        if ($supplier && ! empty($supplier->email)) {
            try {
                $mailer = Mail::to($supplier->email);
                if ($validCc) {
                    $mailer->cc($storeEmail);
                }
                $mailer->send(new PurchaseRequestMail($pr, $business, $supplier, $mailItems, $storeEmail ?: null));
                $mailSent = true;
                $message = $validCc
                    ? __('Purchase request :no created & emailed to :email (CC: :cc).', [
                        'no' => $pr->request_no,
                        'email' => $supplier->email,
                        'cc' => $storeEmail,
                    ])
                    : __('Purchase request :no created & emailed to :email.', [
                        'no' => $pr->request_no,
                        'email' => $supplier->email,
                    ]);
            } catch (\Throwable $e) {
                Log::warning('Purchase request email failed', [
                    'purchase_request_id' => $pr->id,
                    'error' => $e->getMessage(),
                ]);
                $message = __('Purchase request :no created, but email failed to send (:reason).', [
                    'no' => $pr->request_no,
                    'reason' => $e->getMessage(),
                ]);
            }
        } elseif ($supplier) {
            $message = __('Purchase request :no created (vendor has no email address).', [
                'no' => $pr->request_no,
            ]);
        }

        if ($supplier) {
            $wa = app(WhatsAppService::class);
            $whatsappUrl = $wa->buildWaLink($pr, $business, $supplier, $mailItems);
            $waResult = $wa->sendPurchaseRequest($pr, $business, $supplier, $mailItems);
            $whatsappSent = $waResult['sent'];
            if ($whatsappSent) {
                $message .= ' ' . __('WhatsApp sent.');
            }
        }

        return response()->json([
            'message' => $message,
            'mail_sent' => $mailSent,
            'whatsapp_sent' => $whatsappSent,
            'whatsapp_url' => $whatsappUrl,
            'data' => $pr->load(['party:id,name,email,phone', 'items']),
        ], 201);
    }

    public function updateRequest(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($purchaseRequest->business_id !== $businessId, 403);

        $data = $request->validate([
            'party_id' => ['nullable', 'integer'],
            'vendor_name' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_name' => ['nullable', 'string', 'max:255'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ]);

        return DB::transaction(function () use ($purchaseRequest, $businessId, $data) {
            $vendorName = $data['vendor_name'] ?? 'Any Vendor';
            if (! empty($data['party_id'])) {
                $party = Party::where('business_id', $businessId)->find($data['party_id']);
                if ($party) {
                    $vendorName = $party->name;
                }
            }

            $purchaseRequest->update([
                'party_id' => $data['party_id'] ?? null,
                'vendor_name' => $vendorName,
            ]);

            $purchaseRequest->items()->delete();
            foreach ($data['items'] as $item) {
                $prod = Product::where('business_id', $businessId)->find($item['product_id']);
                PurchaseRequestItem::create([
                    'purchase_request_id' => $purchaseRequest->id,
                    'product_id' => $item['product_id'],
                    'product_name' => $prod?->productName ?? ($item['product_name'] ?? 'Product'),
                    'qty' => (int) $item['qty'],
                ]);
            }

            return response()->json([
                'message' => __('Purchase request updated successfully.'),
                'data' => $purchaseRequest->load(['party:id,name', 'items']),
            ]);
        });
    }

    public function updateRequestStatus(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        abort_if($purchaseRequest->business_id !== $request->user()->business_id, 403);

        $data = $request->validate([
            'status' => ['required', 'in:Pending,Accepted,Cancelled'],
        ]);

        $purchaseRequest->update(['status' => $data['status']]);

        return response()->json([
            'message' => __('Purchase request status updated.'),
            'data' => $purchaseRequest->load(['party:id,name', 'items']),
        ]);
    }

    public function destroyRequest(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        abort_if($purchaseRequest->business_id !== $request->user()->business_id, 403);
        $purchaseRequest->delete();

        return response()->json([
            'message' => __('Purchase request deleted.'),
        ]);
    }
}
