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
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Http;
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

        $products = Product::with(['category:id,categoryName', 'tax:id,name,rate'])
            ->where('business_id', $businessId)
            ->withSum('stocks', 'productStock')
            ->latest()
            ->get(['id', 'productName', 'productCode', 'category_id', 'tax_id', 'tax_type', 'images', 'purchase_without_tax', 'purchase_with_tax', 'profit_percent', 'sales_price', 'wholesale_price']);

        $productIds = $products->pluck('id')->all();
        $lastPurchaseDetails = collect();
        $lastStocks = collect();

        if (! empty($productIds)) {
            $lastPurchaseDetails = PurchaseDetails::query()
                ->join('purchases', 'purchases.id', '=', 'purchase_details.purchase_id')
                ->where('purchases.business_id', $businessId)
                ->whereIn('purchase_details.product_id', $productIds)
                ->orderByDesc('purchase_details.id')
                ->get([
                    'purchase_details.product_id',
                    'purchase_details.purchase_without_tax',
                    'purchase_details.purchase_with_tax',
                    'purchase_details.profit_percent',
                    'purchase_details.sales_price',
                    'purchase_details.wholesale_price',
                    'purchase_details.dealer_price',
                ])
                ->unique('product_id')
                ->keyBy('product_id');

            $lastStocks = Stock::where('business_id', $businessId)
                ->whereIn('product_id', $productIds)
                ->orderByDesc('id')
                ->get(['product_id', 'purchase_without_tax', 'purchase_with_tax', 'profit_percent', 'sales_price', 'wholesale_price', 'dealer_price'])
                ->unique('product_id')
                ->keyBy('product_id');
        }

        $products->transform(function (Product $p) use ($lastPurchaseDetails, $lastStocks) {
            $last = $lastPurchaseDetails->get($p->id) ?? $lastStocks->get($p->id);
            $p->stocks_sum_product_stock = (float) ($p->stocks_sum_product_stock ?? 0);

            if ($last) {
                $purWith = (float) ($last->purchase_with_tax ?? 0);
                $purWithout = (float) ($last->purchase_without_tax ?? 0);
                $sale = (float) ($last->sales_price ?? 0);
                $wholesale = (float) ($last->wholesale_price ?? 0);
                $dealer = (float) ($last->dealer_price ?? 0);

                if ($purWith > 0) {
                    $p->purchase_with_tax = $purWith;
                    $p->purchase_without_tax = $purWithout > 0 ? $purWithout : $purWith;
                } elseif ((float) $p->purchase_with_tax > 0) {
                    $p->purchase_with_tax = (float) $p->purchase_with_tax;
                    $p->purchase_without_tax = (float) ($p->purchase_without_tax ?: $p->purchase_with_tax);
                }

                if (isset($last->profit_percent) && (float) $last->profit_percent != 0.0) {
                    $p->profit_percent = (float) $last->profit_percent;
                }
                if ($sale > 0) {
                    $p->sales_price = $sale;
                }
                if ($wholesale > 0) {
                    $p->wholesale_price = $wholesale;
                }
                $p->setAttribute('dealer_price', $dealer > 0 ? $dealer : (float) ($p->sales_price ?? 0));
            } else {
                $p->setAttribute('dealer_price', (float) ($p->sales_price ?? 0));
            }

            return $p;
        });

        return response()->json([
            'business' => Business::where('id', $businessId)->first(['id', 'companyName', 'address', 'phoneNumber']),
            'suppliers' => Party::where('business_id', $businessId)->where('type', 'Supplier')->latest()->get(['id', 'name', 'phone', 'email', 'due']),
            'products' => $products,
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
            'data' => $purchase->load(['party', 'payment_type:id,name', 'tax:id,name,rate', 'details.product:id,productName,productCode']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $validated = $request->validate([
            'party_id' => ['required', Rule::exists('parties', 'id')->where('business_id', $businessId)],
            'purchase_request_id' => ['nullable', 'integer'],
            'payment_type_id' => ['required', Rule::exists('payment_types', 'id')->where('business_id', $businessId)],
            'tax_id' => ['nullable', Rule::exists('taxes', 'id')->where('business_id', $businessId)],
            'tax_rate' => ['nullable', 'numeric', 'min:0'],
            'discountAmount' => ['nullable', 'numeric', 'min:0'],
            'discount_type' => ['nullable', 'in:flat,percent'],
            'shipping_charge' => ['nullable', 'numeric', 'min:0'],
            'receive_amount' => ['nullable', 'numeric', 'min:0'],
            'purchaseDate' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $businessId)],
            'items.*.batch_no' => ['required', 'string', 'max:100'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.free_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.scheme_discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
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
            // Payable bill only charges billed qty minus optional scheme discount; free_qty increases stock only.
            $subtotal = collect($validated['items'])->sum(function ($i) {
                $qty = (float) $i['qty'];
                $unitPrice = (float) $i['purchase_with_tax'];
                $schemeDisc = min(100.0, max(0.0, (float) ($i['scheme_discount_pct'] ?? 0)));
                $lineGross = $unitPrice * $qty;
                return round($lineGross * (1.0 - $schemeDisc / 100.0), 2);
            });
            $tax = !empty($validated['tax_id']) ? Tax::where('business_id', $businessId)->find($validated['tax_id']) : null;
            $effectiveTaxRate = isset($validated['tax_rate']) ? (float) $validated['tax_rate'] : (float) ($tax?->rate ?? 0);
            $invoiceTaxAmount = ($subtotal * $effectiveTaxRate) / 100;

            $itemIncludedTax = collect($validated['items'])->sum(function ($i) {
                $qty = (float) $i['qty'];
                $withTax = (float) $i['purchase_with_tax'];
                $withoutTax = (float) ($i['purchase_without_tax'] ?? $withTax);
                $schemeDisc = min(100.0, max(0.0, (float) ($i['scheme_discount_pct'] ?? 0)));
                $diff = max(0.0, $withTax - $withoutTax);
                return round($diff * $qty * (1.0 - $schemeDisc / 100.0), 2);
            });

            $rawDiscount = (float) ($validated['discountAmount'] ?? 0);
            $discountAmount = ($validated['discount_type'] ?? 'flat') === 'percent'
                ? ($subtotal * $rawDiscount) / 100
                : $rawDiscount;

            $shipping = (float) ($validated['shipping_charge'] ?? 0);
            $totalAmount = max(0, $subtotal + $invoiceTaxAmount - $discountAmount + $shipping);
            // When no invoice-level tax is added on top, store item-level included GST on tax_amount for reporting/print.
            $storedTaxAmount = $invoiceTaxAmount > 0 ? round($invoiceTaxAmount, 2) : round($itemIncludedTax, 2);

            $receiveAmount = (float) ($validated['receive_amount'] ?? $totalAmount);
            $changeAmount = max($receiveAmount - $totalAmount, 0);
            $dueAmount = max($totalAmount - $receiveAmount, 0);
            $paidAmount = $receiveAmount - $changeAmount;

            if ($dueAmount > 0) {
                $party = Party::where('business_id', $businessId)->findOrFail($validated['party_id']);
                $party->update(['due' => $party->due + $dueAmount]);
            }

            $business = Business::findOrFail($businessId);
            $business->update(['remainingShopBalance' => $business->remainingShopBalance - $paidAmount]);

            $purchase = Purchase::create([
                'business_id' => $businessId,
                'user_id' => $request->user()->id,
                'party_id' => $validated['party_id'],
                'tax_id' => $validated['tax_id'] ?? null,
                'tax_amount' => $storedTaxAmount,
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
                $qty = (float) $item['qty'];
                $freeQty = max(0.0, (float) ($item['free_qty'] ?? 0));
                $schemeDisc = min(100.0, max(0.0, (float) ($item['scheme_discount_pct'] ?? 0)));
                $totalStockQty = $qty + $freeQty;
                $unitWithTax = (float) $item['purchase_with_tax'];
                $unitWithoutTax = (float) ($item['purchase_without_tax'] ?? $unitWithTax);
                $linePayable = round(($qty * $unitWithTax) * (1.0 - $schemeDisc / 100.0), 2);
                $effectiveLandedCost = $totalStockQty > 0 ? round($linePayable / $totalStockQty, 4) : $unitWithTax;
                $effectiveExclCost = $totalStockQty > 0
                    ? round((($qty * $unitWithoutTax) * (1.0 - $schemeDisc / 100.0)) / $totalStockQty, 4)
                    : $unitWithoutTax;

                $existing = Stock::where([
                    'batch_no' => $item['batch_no'],
                    'business_id' => $businessId,
                    'product_id' => $item['product_id'],
                ])->first();

                $stock = Stock::updateOrCreate(
                    ['batch_no' => $item['batch_no'], 'business_id' => $businessId, 'product_id' => $item['product_id']],
                    [
                        'productStock' => ($existing->productStock ?? 0) + $totalStockQty,
                        'purchase_without_tax' => $effectiveExclCost,
                        'purchase_with_tax' => $effectiveLandedCost,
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
                    'quantities' => $qty,
                    'free_qty' => $freeQty,
                    'scheme_discount_pct' => $schemeDisc,
                    'effective_landed_cost' => $effectiveLandedCost,
                    'purchase_without_tax' => $unitWithoutTax,
                    'purchase_with_tax' => $unitWithTax,
                    'profit_percent' => $item['profit_percent'] ?? 0,
                    'sales_price' => $item['sales_price'],
                    'wholesale_price' => $item['wholesale_price'] ?? $item['sales_price'],
                    'dealer_price' => $item['dealer_price'] ?? $item['sales_price'],
                    'expire_date' => $item['expire_date'] ?? null,
                    'mfg_date' => $item['mfg_date'] ?? null,
                ];

                // Keep product reference prices synced with the latest purchase entry for prefill.
                Product::where('business_id', $businessId)
                    ->where('id', $item['product_id'])
                    ->update([
                        'purchase_without_tax' => $unitWithoutTax,
                        'purchase_with_tax' => $unitWithTax,
                        'profit_percent' => $item['profit_percent'] ?? 0,
                        'sales_price' => $item['sales_price'],
                        'wholesale_price' => $item['wholesale_price'] ?? $item['sales_price'],
                    ]);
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

    public function nearExpiry(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $bucket = strtolower(trim((string) $request->input('bucket', 'all')));
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $today = now()->startOfDay();
        $d30 = $today->copy()->addDays(30)->toDateString();
        $d60 = $today->copy()->addDays(60)->toDateString();
        $d90 = $today->copy()->addDays(90)->toDateString();
        $todayStr = $today->toDateString();

        // Single pass summary over all expiring/expired batches within 90 days
        $all = Stock::with(['product:id,productName,productCode,rack_location,drug_schedule,unit_id', 'product.unit:id,unitName'])
            ->where('business_id', $businessId)
            ->where('productStock', '>', 0)
            ->whereNotNull('expire_date')
            ->whereDate('expire_date', '<=', $d90)
            ->orderBy('expire_date', 'asc')
            ->get();

        $summary = [
            'expired_count' => 0,
            'expired_value' => 0.0,
            'days_30_count' => 0,
            'days_30_value' => 0.0,
            'days_60_count' => 0,
            'days_60_value' => 0.0,
            'days_90_count' => 0,
            'days_90_value' => 0.0,
        ];

        foreach ($all as $st) {
            $exp = substr((string) $st->expire_date, 0, 10);
            $val = round((float) $st->productStock * (float) ($st->purchase_with_tax ?? 0), 2);
            if ($exp < $todayStr) {
                $summary['expired_count']++;
                $summary['expired_value'] = round($summary['expired_value'] + $val, 2);
            } elseif ($exp <= $d30) {
                $summary['days_30_count']++;
                $summary['days_30_value'] = round($summary['days_30_value'] + $val, 2);
            } elseif ($exp <= $d60) {
                $summary['days_60_count']++;
                $summary['days_60_value'] = round($summary['days_60_value'] + $val, 2);
            } else {
                $summary['days_90_count']++;
                $summary['days_90_value'] = round($summary['days_90_value'] + $val, 2);
            }
        }

        $query = Stock::with(['product:id,productName,productCode,rack_location,drug_schedule,unit_id', 'product.unit:id,unitName'])
            ->where('business_id', $businessId)
            ->where('productStock', '>', 0)
            ->whereNotNull('expire_date')
            ->when($bucket === 'expired', fn ($q) => $q->whereDate('expire_date', '<', $todayStr))
            ->when($bucket === '30', fn ($q) => $q->whereDate('expire_date', '>=', $todayStr)->whereDate('expire_date', '<=', $d30))
            ->when($bucket === '60', fn ($q) => $q->whereDate('expire_date', '>', $d30)->whereDate('expire_date', '<=', $d60))
            ->when($bucket === '90', fn ($q) => $q->whereDate('expire_date', '>', $d60)->whereDate('expire_date', '<=', $d90))
            ->when($bucket === 'all', fn ($q) => $q->whereDate('expire_date', '<=', $d90))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('batch_no', 'like', "%{$search}%")
                        ->orWhereHas('product', fn ($p) => $p->where('productName', 'like', "%{$search}%")->orWhere('productCode', 'like', "%{$search}%"));
                });
            })
            ->orderBy('expire_date', 'asc')
            ->paginate($perPage);

        // Attach last purchase vendor for each batch in one grouped query
        $stockIds = collect($query->items())->pluck('id')->all();
        $productIds = collect($query->items())->pluck('product_id')->unique()->all();
        $lastVendorByStock = [];
        $lastVendorByProduct = [];
        if ($productIds) {
            $recentDetails = DB::table('purchase_details as pd')
                ->join('purchases as p', 'p.id', '=', 'pd.purchase_id')
                ->leftJoin('parties as pt', 'pt.id', '=', 'p.party_id')
                ->where('p.business_id', $businessId)
                ->whereIn('pd.product_id', $productIds)
                ->orderByDesc('p.id')
                ->get(['pd.stock_id', 'pd.product_id', 'p.id as purchase_id', 'p.invoiceNumber', 'pt.id as party_id', 'pt.name as party_name', 'pt.phone as party_phone']);

            foreach ($recentDetails as $rd) {
                if ($rd->stock_id && !isset($lastVendorByStock[$rd->stock_id]) && in_array($rd->stock_id, $stockIds, true)) {
                    $lastVendorByStock[$rd->stock_id] = [
                        'purchase_id' => $rd->purchase_id,
                        'invoiceNumber' => $rd->invoiceNumber,
                        'party_id' => $rd->party_id,
                        'name' => $rd->party_name,
                        'phone' => $rd->party_phone,
                    ];
                }
                if (!isset($lastVendorByProduct[$rd->product_id])) {
                    $lastVendorByProduct[$rd->product_id] = [
                        'purchase_id' => $rd->purchase_id,
                        'invoiceNumber' => $rd->invoiceNumber,
                        'party_id' => $rd->party_id,
                        'name' => $rd->party_name,
                        'phone' => $rd->party_phone,
                    ];
                }
            }
        }

        $items = collect($query->items())->map(function ($st) use ($today, $lastVendorByStock, $lastVendorByProduct) {
            $expDate = \Carbon\Carbon::parse($st->expire_date)->startOfDay();
            $daysLeft = (int) $today->diffInDays($expDate, false);
            $cost = (float) ($st->purchase_with_tax ?? 0);
            return [
                'id' => $st->id,
                'product_id' => $st->product_id,
                'batch_no' => $st->batch_no,
                'expire_date' => $st->expire_date,
                'days_to_expiry' => $daysLeft,
                'productStock' => (float) $st->productStock,
                'purchase_with_tax' => $cost,
                'sales_price' => (float) ($st->sales_price ?? 0),
                'stock_value' => round((float) $st->productStock * $cost, 2),
                'product' => $st->product,
                'last_vendor' => $lastVendorByStock[$st->id] ?? $lastVendorByProduct[$st->product_id] ?? null,
            ];
        })->values()->all();

        return response()->json([
            'summary' => $summary,
            'data' => $items,
            'meta' => [
                'current_page' => $query->currentPage(),
                'last_page' => $query->lastPage(),
                'per_page' => $query->perPage(),
                'total' => $query->total(),
            ],
        ]);
    }

    public function returns(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $statusFilter = strtolower(trim((string) $request->input('settlement_status', '')));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $allForSummary = PurchaseReturn::withSum('details as total_return_amount', 'return_amount')
            ->where('business_id', $businessId)
            ->get(['id', 'credit_note_amount', 'settlement_status']);

        $summary = [
            'total_return_amount' => 0.0,
            'pending_count' => 0,
            'pending_amount' => 0.0,
            'settled_count' => 0,
            'settled_amount' => 0.0,
            'adjusted_count' => 0,
            'adjusted_amount' => 0.0,
        ];
        foreach ($allForSummary as $r) {
            $amt = (float) ($r->credit_note_amount > 0 ? $r->credit_note_amount : ($r->total_return_amount ?? 0));
            $summary['total_return_amount'] = round($summary['total_return_amount'] + $amt, 2);
            $st = $r->settlement_status ?: 'pending';
            if ($st === 'settled') {
                $summary['settled_count']++;
                $summary['settled_amount'] = round($summary['settled_amount'] + $amt, 2);
            } elseif ($st === 'adjusted') {
                $summary['adjusted_count']++;
                $summary['adjusted_amount'] = round($summary['adjusted_amount'] + $amt, 2);
            } else {
                $summary['pending_count']++;
                $summary['pending_amount'] = round($summary['pending_amount'] + $amt, 2);
            }
        }

        $returns = PurchaseReturn::with(['purchase:id,invoiceNumber,party_id,totalAmount,paidAmount,dueAmount', 'purchase.party:id,name'])
            ->withSum('details as total_return_amount', 'return_amount')
            ->where('business_id', $businessId)
            ->when(in_array($statusFilter, ['pending', 'settled', 'adjusted'], true), fn ($q) => $q->where('settlement_status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_no', 'like', "%{$search}%")
                        ->orWhere('credit_note_no', 'like', "%{$search}%")
                        ->orWhereHas('purchase.party', fn ($p) => $p->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'summary' => $summary,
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
            'purchase_id' => ['required', Rule::exists('purchases', 'id')->where('business_id', $businessId)],
            'credit_note_no' => ['nullable', 'string', 'max:60'],
            'credit_note_date' => ['nullable', 'date'],
            'settlement_note' => ['nullable', 'string', 'max:255'],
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
                'credit_note_no' => !empty($validated['credit_note_no']) ? trim($validated['credit_note_no']) : null,
                'credit_note_date' => $validated['credit_note_date'] ?? null,
                'settlement_status' => 'pending',
                'settlement_note' => !empty($validated['settlement_note']) ? trim($validated['settlement_note']) : null,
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

            $pr->update(['credit_note_amount' => round($totalReturnAmount, 2)]);

            if ($purchase->party_id) {
                $party = Party::where('business_id', $businessId)->find($purchase->party_id);
                if ($party) {
                    $party->update(['due' => max(0, $party->due - $totalReturnAmount)]);
                }
            }

            $purchase->update([
                'totalAmount' => max(0, $purchase->totalAmount - $totalReturnAmount),
                'dueAmount' => max(0, $purchase->dueAmount - $totalReturnAmount),
            ]);

            return response()->json([
                'message' => __('Purchase return processed and credit note tracker initialized.'),
                'data' => $pr->fresh(),
            ], 201);
        });
    }

    public function updateReturnSettlement(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        abort_if($purchaseReturn->business_id !== $request->user()->business_id, 403);

        $validated = $request->validate([
            'credit_note_no' => ['nullable', 'string', 'max:60'],
            'credit_note_date' => ['nullable', 'date'],
            'credit_note_amount' => ['nullable', 'numeric', 'min:0'],
            'settlement_status' => ['required', 'in:pending,settled,adjusted'],
            'settlement_note' => ['nullable', 'string', 'max:255'],
        ]);

        $status = $validated['settlement_status'];
        $purchaseReturn->update([
            'credit_note_no' => !empty($validated['credit_note_no']) ? trim($validated['credit_note_no']) : null,
            'credit_note_date' => $validated['credit_note_date'] ?? null,
            'credit_note_amount' => $validated['credit_note_amount'] ?? $purchaseReturn->credit_note_amount,
            'settlement_status' => $status,
            'settlement_note' => !empty($validated['settlement_note']) ? trim($validated['settlement_note']) : null,
            'settled_at' => in_array($status, ['settled', 'adjusted'], true) ? ($purchaseReturn->settled_at ?? now()) : null,
        ]);

        return response()->json([
            'message' => __('Credit note settlement updated.'),
            'data' => $purchaseReturn->fresh()->load(['purchase:id,invoiceNumber,party_id,totalAmount,paidAmount,dueAmount', 'purchase.party:id,name']),
        ]);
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

            $productIds = collect($data['items'])->pluck('product_id')->unique()->values()->all();
            $productsMap = Product::where('business_id', $businessId)
                ->whereIn('id', $productIds)
                ->get(['id', 'productName', 'productCode'])
                ->keyBy('id');

            $rowsToInsert = [];
            foreach ($data['items'] as $item) {
                $prod = $productsMap->get($item['product_id']);
                $pName = $prod?->productName ?? ($item['product_name'] ?? 'Product');
                $qty = (int) $item['qty'];
                $rowsToInsert[] = [
                    'purchase_request_id' => $pr->id,
                    'product_id' => $item['product_id'],
                    'product_name' => $pName,
                    'qty' => $qty,
                ];
                $mailItems[] = [
                    'product_name' => $pName,
                    'product_code' => $prod?->productCode ?? null,
                    'qty' => $qty,
                ];
            }
            if (! empty($rowsToInsert)) {
                PurchaseRequestItem::insert($rowsToInsert);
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
                $this->sendPurchaseRequestEmail(
                    $pr,
                    $business,
                    $supplier,
                    $mailItems,
                    $validCc ? $storeEmail : null,
                );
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
            $productIds = collect($data['items'])->pluck('product_id')->unique()->values()->all();
            $productsMap = Product::where('business_id', $businessId)
                ->whereIn('id', $productIds)
                ->get(['id', 'productName'])
                ->keyBy('id');

            $rowsToInsert = [];
            foreach ($data['items'] as $item) {
                $prod = $productsMap->get($item['product_id']);
                $rowsToInsert[] = [
                    'purchase_request_id' => $purchaseRequest->id,
                    'product_id' => $item['product_id'],
                    'product_name' => $prod?->productName ?? ($item['product_name'] ?? 'Product'),
                    'qty' => (int) $item['qty'],
                ];
            }
            if (! empty($rowsToInsert)) {
                PurchaseRequestItem::insert($rowsToInsert);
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

    public function importCsv(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $request->validate([
            'party_id' => ['required', Rule::exists('parties', 'id')->where('business_id', $businessId)],
            'payment_type_id' => ['nullable', Rule::exists('payment_types', 'id')->where('business_id', $businessId)],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:5120'],
        ]);

        Party::where('business_id', $businessId)->findOrFail((int) $request->input('party_id'));

        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($request->file('file')->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        if (count($rows) < 2) {
            return response()->json(['message' => __('CSV has no data rows.')], 422);
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        $ptId = $request->input('payment_type_id')
            ?: PaymentType::firstOrCreate(['business_id' => $businessId, 'name' => 'Cash'], ['status' => 1])->id;

        $result = DB::transaction(function () use ($rows, $headers, $businessId, $ptId, $request) {
            $items = [];
            $subtotal = 0.0;

            foreach (array_slice($rows, 1) as $row) {
                if (count(array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== '')) === 0) {
                    continue;
                }
                $assoc = [];
                foreach ($headers as $idx => $key) {
                    if ($key !== '') {
                        $assoc[$key] = trim((string) ($row[$idx] ?? ''));
                    }
                }
                $name = $assoc['product_name'] ?? $assoc['productname'] ?? $assoc['medicine'] ?? $assoc['name'] ?? '';
                if ($name === '') {
                    continue;
                }

                $qty = max(0.01, (float) ($assoc['qty'] ?? $assoc['quantity'] ?? 1));
                $freeQty = max(0.0, (float) ($assoc['free_qty'] ?? $assoc['free'] ?? 0));
                $schemeDisc = min(100.0, max(0.0, (float) ($assoc['scheme_discount_pct'] ?? $assoc['disc_pct'] ?? 0)));
                $cost = max(0.0, (float) ($assoc['purchase_price'] ?? $assoc['purchase_with_tax'] ?? $assoc['rate'] ?? $assoc['cost'] ?? 0));
                $mrp = max(0.0, (float) ($assoc['sales_price'] ?? $assoc['mrp'] ?? $cost));
                $batchNo = ($assoc['batch_no'] ?? $assoc['batch'] ?? '') !== '' ? ($assoc['batch_no'] ?? $assoc['batch']) : ('IMP-' . strtoupper(substr(md5($name . microtime()), 0, 5)));
                $expDate = !empty($assoc['expire_date'] ?? $assoc['expiry'] ?? '') ? ($assoc['expire_date'] ?? $assoc['expiry']) : null;
                $mfgDate = !empty($assoc['mfg_date'] ?? '') ? $assoc['mfg_date'] : null;
                $hsn = ($assoc['hsn_code'] ?? $assoc['hsn'] ?? '') !== '' ? ($assoc['hsn_code'] ?? $assoc['hsn']) : null;

                $product = Product::where('business_id', $businessId)
                    ->whereRaw('LOWER(TRIM(productName)) = ?', [strtolower($name)])
                    ->first();

                if (!$product) {
                    $product = Product::create([
                        'business_id' => $businessId,
                        'productName' => $name,
                        'productCode' => 'IMP-' . str_pad((string) ((Product::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT),
                        'hsn_code' => $hsn,
                        'purchase_without_tax' => $cost,
                        'purchase_with_tax' => $cost,
                        'sales_price' => $mrp,
                        'wholesale_price' => $mrp,
                        'alert_qty' => 5,
                    ]);
                }

                $linePayable = round(($qty * $cost) * (1.0 - $schemeDisc / 100.0), 2);
                $totalStockQty = $qty + $freeQty;
                $landed = $totalStockQty > 0 ? round($linePayable / $totalStockQty, 4) : $cost;
                $subtotal += $linePayable;

                $existing = Stock::where([
                    'batch_no' => $batchNo,
                    'business_id' => $businessId,
                    'product_id' => $product->id,
                ])->first();

                $stock = Stock::updateOrCreate(
                    ['batch_no' => $batchNo, 'business_id' => $businessId, 'product_id' => $product->id],
                    [
                        'productStock' => ($existing->productStock ?? 0) + $totalStockQty,
                        'purchase_without_tax' => $landed,
                        'purchase_with_tax' => $landed,
                        'sales_price' => $mrp,
                        'wholesale_price' => $mrp,
                        'dealer_price' => $mrp,
                        'mfg_date' => $mfgDate,
                        'expire_date' => $expDate,
                    ]
                );

                $items[] = [
                    'stock_id' => $stock->id,
                    'product_id' => $product->id,
                    'batch_no' => $batchNo,
                    'quantities' => $qty,
                    'free_qty' => $freeQty,
                    'scheme_discount_pct' => $schemeDisc,
                    'effective_landed_cost' => $landed,
                    'purchase_without_tax' => $cost,
                    'purchase_with_tax' => $cost,
                    'profit_percent' => 0,
                    'sales_price' => $mrp,
                    'wholesale_price' => $mrp,
                    'dealer_price' => $mrp,
                    'expire_date' => $expDate,
                    'mfg_date' => $mfgDate,
                ];
            }

            if (empty($items)) {
                abort(422, 'No valid rows found in CSV.');
            }

            $purchase = Purchase::create([
                'business_id' => $businessId,
                'user_id' => $request->user()->id,
                'party_id' => (int) $request->input('party_id'),
                'payment_type_id' => (int) $ptId,
                'totalAmount' => round($subtotal, 2),
                'paidAmount' => round($subtotal, 2),
                'dueAmount' => 0,
                'purchaseDate' => now(),
                'status' => 'final',
                'isPaid' => 1,
                'note' => 'Imported via Distributor CSV',
            ]);

            foreach ($items as &$it) {
                $it['purchase_id'] = $purchase->id;
            }
            PurchaseDetails::insert($items);

            return ['purchase' => $purchase, 'count' => count($items)];
        });

        return response()->json([
            'message' => __('Imported :count item(s) into Purchase :inv.', [
                'count' => $result['count'],
                'inv' => $result['purchase']->invoiceNumber,
            ]),
            'data' => $result['purchase']->load(['party:id,name', 'details.product:id,productName']),
        ], 201);
    }

    /**
     * Send purchase request email fast via ZeptoMail HTTPS REST API (reusing existing
     * MAIL_PASSWORD token) with automatic fallback to Laravel SMTP mailer.
     */
    private function sendPurchaseRequestEmail(
        PurchaseRequest $pr,
        ?Business $business,
        Party $supplier,
        array $mailItems,
        ?string $ccEmail = null,
    ): void {
        $mailable = new PurchaseRequestMail($pr, $business, $supplier, $mailItems, $ccEmail);

        $mailHost = strtolower((string) config('mail.mailers.smtp.host', ''));
        $apiToken = trim((string) config('mail.mailers.smtp.password', ''));

        if (str_contains($mailHost, 'zeptomail') && $apiToken !== '') {
            $apiHost = str_replace('smtp.', 'api.', $mailHost);
            $endpoint = "https://{$apiHost}/v1.1/email";
            $storeName = $business?->companyName ?: config('mail.from.name', config('app.name', 'Store'));
            $fromAddress = (string) config('mail.from.address', 'noreply@castack.in');
            $senderAddress = (string) config('mail.sender.address', '');
            $senderName = (string) config('mail.sender.name', $storeName);

            $payload = [
                'from' => [
                    'address' => $fromAddress,
                    'name' => $storeName,
                ],
                'to' => [
                    [
                        'email_address' => [
                            'address' => $supplier->email,
                            'name' => $supplier->name ?? 'Supplier',
                        ],
                    ],
                ],
                'subject' => "Purchase Request {$pr->request_no} - {$storeName}",
                'htmlbody' => $mailable->render(),
            ];

            if ($ccEmail) {
                $payload['cc'] = [
                    [
                        'email_address' => [
                            'address' => $ccEmail,
                            'name' => $storeName,
                        ],
                    ],
                ];
            }

            if ($senderAddress !== '') {
                $payload['reply_to'] = [
                    [
                        'address' => $senderAddress,
                        'name' => $senderName,
                    ],
                ];
            }

            try {
                $response = Http::timeout(6)
                    ->acceptJson()
                    ->withHeaders([
                        'Authorization' => 'Zoho-enczapikey ' . $apiToken,
                    ])
                    ->post($endpoint, $payload);

                if ($response->successful()) {
                    return;
                }

                Log::warning('ZeptoMail HTTP API returned non-2xx; falling back to SMTP', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('ZeptoMail HTTP API failed; falling back to SMTP', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Standard SMTP fallback
        $mailer = Mail::to($supplier->email);
        if ($ccEmail) {
            $mailer->cc($ccEmail);
        }
        $mailer->send($mailable);
    }
}
