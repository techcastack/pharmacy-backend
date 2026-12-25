<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Option;
use App\Models\Party;
use App\Models\PaymentType;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleDetails;
use App\Models\SaleReturn;
use App\Models\SaleReturnDetails;
use App\Models\Stock;
use App\Models\Tax;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PosSaleController extends Controller
{
    private function getBusinessInvoiceSettings(int $businessId): array
    {
        $opt = Option::where('key', 'business-settings')
            ->where('value->business_id', $businessId)
            ->first();
        $val = is_array($opt?->value) ? $opt->value : [];

        return [
            'invoice_logo' => $val['invoice_logo'] ?? null,
            'email' => $val['email'] ?? null,
            'dl_no' => $val['dl_no'] ?? null,
            'invoice_note' => $val['invoice_note'] ?? null,
        ];
    }

    public function posInit(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $products = Product::with(['category:id,categoryName', 'unit:id,unitName', 'manufacterer:id,name', 'tax:id,name,rate'])
            ->where('business_id', $businessId)
            ->nonExpired()
            ->latest()
            ->get();

        $customers = Party::where('business_id', $businessId)
            ->where('type', '!=', 'Supplier')
            ->latest()
            ->get(['id', 'name', 'phone', 'address', 'type', 'due']);

        $paymentTypes = PaymentType::where('business_id', $businessId)->where('status', 1)->get(['id', 'name']);
        if ($paymentTypes->isEmpty()) {
            $paymentTypes = collect([PaymentType::firstOrCreate(['business_id' => $businessId, 'name' => 'Cash'], ['status' => 1])]);
        }

        $business = Business::where('id', $businessId)
            ->first(['id', 'companyName', 'address', 'phoneNumber', 'tax_name', 'tax_no', 'dl_number', 'app_mode', 'pictureUrl']);

        return response()->json([
            'business' => $business,
            'business_settings' => $this->getBusinessInvoiceSettings($businessId),
            'products' => $products,
            'customers' => $customers,
            'categories' => Category::where('business_id', $businessId)->where('status', 1)->get(['id', 'categoryName']),
            'manufacturers' => Manufacturer::where('business_id', $businessId)->where('status', 1)->get(['id', 'name']),
            'taxes' => Tax::where('business_id', $businessId)->where('status', 1)->get(['id', 'name', 'rate']),
            'payment_types' => $paymentTypes,
            'next_invoice' => 'S-' . str_pad((string) (Sale::where('business_id', $businessId)->count() + 1), 5, '0', STR_PAD_LEFT),
        ]);
    }

    public function sales(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $sales = Sale::with([
            'user:id,name',
            'business:id,companyName,address,phoneNumber,tax_name,tax_no,dl_number,app_mode,pictureUrl',
            'party:id,name,phone,address,type',
            'payment_type:id,name',
            'tax:id,name,rate',
            'details.product:id,productName,productCode',
        ])
            ->withCount('saleReturns')
            ->where('business_id', $businessId)
            ->when($request->boolean('today'), fn ($q) => $q->whereDate('created_at', today()))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoiceNumber', 'like', "%{$search}%")
                        ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $sales->items(),
            'business_settings' => $this->getBusinessInvoiceSettings($businessId),
            'meta' => [
                'current_page' => $sales->currentPage(),
                'last_page' => $sales->lastPage(),
                'per_page' => $sales->perPage(),
                'total' => $sales->total(),
            ],
        ]);
    }

    public function showSale(Request $request, Sale $sale): JsonResponse
    {
        abort_if($sale->business_id !== $request->user()->business_id, 403);
        return response()->json([
            'data' => $sale->load([
                'business:id,companyName,address,phoneNumber,tax_name,tax_no,dl_number,app_mode,pictureUrl',
                'party:id,name,phone,address,type',
                'user:id,name',
                'payment_type:id,name',
                'tax:id,name,rate',
                'details.product:id,productName,productCode',
            ]),
            'business_settings' => $this->getBusinessInvoiceSettings($request->user()->business_id),
        ]);
    }

    public function storeSale(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $validated = $request->validate([
            'party_id' => ['nullable', Rule::exists('parties', 'id')->where('business_id', $businessId)],
            'patient_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'prescription_id' => ['nullable', 'integer'],
            'payment_type_id' => ['required', Rule::exists('payment_types', 'id')->where('business_id', $businessId)],
            'tax_id' => ['nullable', Rule::exists('taxes', 'id')->where('business_id', $businessId)],
            'tax_rate' => ['nullable', 'numeric', 'min:0'],
            'tax_type' => ['nullable', 'in:cgst_sgst,igst'],
            'discountAmount' => ['nullable', 'numeric', 'min:0'],
            'discount_type' => ['nullable', 'in:flat,percent'],
            'shipping_charge' => ['nullable', 'numeric', 'min:0'],
            'receive_amount' => ['nullable', 'numeric', 'min:0'],
            'saleDate' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'prescriber_name' => ['nullable', 'string', 'max:120'],
            'prescriber_reg_no' => ['nullable', 'string', 'max:60'],
            'rx_patient_name' => ['nullable', 'string', 'max:120'],
            'rx_patient_age_gender' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $businessId)],
            'items.*.stock_id' => ['required', Rule::exists('stocks', 'id')->where('business_id', $businessId)],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.sale_unit_type' => ['nullable', 'in:strip,loose'],
            'items.*.pack_size' => ['nullable', 'integer', 'min:1'],
        ]);

        return DB::transaction(function () use ($businessId, $validated, $request) {
            $tax = !empty($validated['tax_id']) ? Tax::where('business_id', $businessId)->find($validated['tax_id']) : null;
            $legacyBillTaxRate = isset($validated['tax_rate']) ? (float) $validated['tax_rate'] : (float) ($tax?->rate ?? 0);
            $taxType = $validated['tax_type'] ?? 'cgst_sgst';
            $hasItemGst = collect($validated['items'])->contains(fn ($i) => array_key_exists('gst_rate', $i) && $i['gst_rate'] !== null);

            $subtotalExclGst = 0.0;
            $grossTotalInclGst = 0.0;
            $totalCgst = 0.0;
            $totalSgst = 0.0;
            $totalIgst = 0.0;
            $totalLineDiscount = 0.0;
            $preparedItems = [];

            foreach ($validated['items'] as $item) {
                $qty = (float) $item['qty'];
                // Sale price / MRP is GST-inclusive; GST is extracted strictly for breakdown & reporting.
                $mrpPrice = (float) $item['price'];
                $lineDiscount = (float) ($item['discount'] ?? 0);
                $itemGstRate = $hasItemGst ? (float) ($item['gst_rate'] ?? 0) : $legacyBillTaxRate;

                $lineGross = round($mrpPrice * $qty, 2);
                $linePayable = max(0.0, round($lineGross - $lineDiscount, 2));
                $divisor = 1.0 + ($itemGstRate / 100.0);

                $netUnitPrice = $itemGstRate > 0 ? round($mrpPrice / $divisor, 2) : $mrpPrice;
                $lineTaxable = $itemGstRate > 0 ? round($linePayable / $divisor, 2) : $linePayable;
                $lineTaxTotal = round($linePayable - $lineTaxable, 2);

                if ($taxType === 'igst') {
                    $cgstPct = 0.0;
                    $sgstPct = 0.0;
                    $igstPct = round($itemGstRate, 2);
                    $cgstAmt = 0.0;
                    $sgstAmt = 0.0;
                    $igstAmt = $lineTaxTotal;
                } else {
                    $cgstPct = round($itemGstRate / 2, 2);
                    $sgstPct = round($itemGstRate / 2, 2);
                    $igstPct = 0.0;
                    $cgstAmt = round($lineTaxTotal / 2, 2);
                    $sgstAmt = round($lineTaxTotal - $cgstAmt, 2);
                    $igstAmt = 0.0;
                }

                $subtotalExclGst += $lineTaxable;
                $grossTotalInclGst += $linePayable;
                $totalCgst += $cgstAmt;
                $totalSgst += $sgstAmt;
                $totalIgst += $igstAmt;
                $totalLineDiscount += $lineDiscount;

                $preparedItems[] = [
                    'raw' => $item,
                    'qty' => $qty,
                    'mrp_price' => $mrpPrice,
                    'net_price' => $netUnitPrice,
                    'discount_amount' => $lineDiscount,
                    'gst_rate' => $itemGstRate,
                    'tax_type' => $taxType,
                    'cgst_percent' => $cgstPct,
                    'cgst_amount' => $cgstAmt,
                    'sgst_percent' => $sgstPct,
                    'sgst_amount' => $sgstAmt,
                    'igst_percent' => $igstPct,
                    'igst_amount' => $igstAmt,
                ];
            }

            $taxAmount = round($totalCgst + $totalSgst + $totalIgst, 2);
            $subtotalAfterLineDisc = max(0, round($grossTotalInclGst, 2));

            $rawDiscount = (float) ($validated['discountAmount'] ?? 0);
            $finalDiscount = ($validated['discount_type'] ?? 'flat') === 'percent'
                ? round(($subtotalAfterLineDisc * $rawDiscount) / 100, 2)
                : $rawDiscount;

            if ($finalDiscount > $subtotalAfterLineDisc) {
                return response()->json(['message' => __('Discount cannot exceed total amount.')], 422);
            }

            $discountAmount = round($finalDiscount + $totalLineDiscount, 2);
            $shipping = (float) ($validated['shipping_charge'] ?? 0);
            $actualTotal = $subtotalAfterLineDisc - $finalDiscount + $shipping;
            $totalAmount = function_exists('sale_rounding') ? sale_rounding($actualTotal) : round($actualTotal, 2);
            $roundingAmount = $totalAmount - $actualTotal;

            $receiveAmount = (float) ($validated['receive_amount'] ?? $totalAmount);
            $changeAmount = max($receiveAmount - $totalAmount, 0);
            $dueAmount = max($totalAmount - $receiveAmount, 0);
            $paidAmount = min($receiveAmount - $changeAmount, $totalAmount);

            $business = Business::findOrFail($businessId);
            $business->update([
                'remainingShopBalance' => $business->remainingShopBalance + $paidAmount,
            ]);

            if ($dueAmount > 0 && !empty($validated['party_id'])) {
                $party = Party::where('business_id', $businessId)->findOrFail($validated['party_id']);
                $party->update(['due' => $party->due + $dueAmount]);
            }

            $openShiftId = \App\Models\CashShift::where('business_id', $businessId)
                ->where('status', 'open')
                ->value('id');

            $sale = Sale::create([
                'user_id' => $request->user()->id,
                'business_id' => $businessId,
                'cash_shift_id' => $openShiftId,
                'type' => 'sale',
                'prescriber_name' => !empty($validated['prescriber_name']) ? trim($validated['prescriber_name']) : null,
                'prescriber_reg_no' => !empty($validated['prescriber_reg_no']) ? trim($validated['prescriber_reg_no']) : null,
                'rx_patient_name' => !empty($validated['rx_patient_name']) ? trim($validated['rx_patient_name']) : null,
                'rx_patient_age_gender' => !empty($validated['rx_patient_age_gender']) ? trim($validated['rx_patient_age_gender']) : null,
                'party_id' => $validated['party_id'] ?? null,
                'patient_id' => $validated['patient_id'] ?? null,
                'doctor_id' => $validated['doctor_id'] ?? null,
                'prescription_id' => $validated['prescription_id'] ?? null,
                'saleDate' => $validated['saleDate'] ?? now(),
                'tax_id' => $validated['tax_id'] ?? null,
                'tax_amount' => $taxAmount,
                'discountAmount' => $discountAmount,
                'discount_type' => $validated['discount_type'] ?? 'flat',
                'discount_percent' => ($validated['discount_type'] ?? 'flat') === 'percent' ? $rawDiscount : 0,
                'totalAmount' => $totalAmount,
                'actual_total_amount' => $actualTotal,
                'rounding_amount' => $roundingAmount,
                'paidAmount' => $paidAmount,
                'change_amount' => $changeAmount,
                'dueAmount' => $dueAmount,
                'payment_type_id' => $validated['payment_type_id'],
                'shipping_charge' => $shipping,
                'isPaid' => $dueAmount > 0 ? 0 : 1,
                'lossProfit' => 0,
                'meta' => [
                    'note' => $validated['note'] ?? null,
                    'tax_type' => $taxType,
                    'gst_inclusive' => true,
                    'taxable_subtotal' => round($subtotalExclGst, 2),
                    'total_cgst' => round($totalCgst, 2),
                    'total_sgst' => round($totalSgst, 2),
                    'total_igst' => round($totalIgst, 2),
                    'line_discount' => round($totalLineDiscount, 2),
                    'final_discount' => round($finalDiscount, 2),
                ],
            ]);

            $sale->paymentTypes()->sync([
                $validated['payment_type_id'] => ['amount' => $paidAmount, 'ref_code' => 'P-' . $sale->id],
            ]);

            $avgFinalDiscount = $finalDiscount / max(count($preparedItems), 1);
            $totalLossProfit = 0;
            $details = [];

            foreach ($preparedItems as $pItem) {
                $item = $pItem['raw'];
                $stock = Stock::where('business_id', $businessId)->lockForUpdate()->findOrFail($item['stock_id']);
                $product = Product::where('business_id', $businessId)->find($item['product_id']);
                $saleUnitType = ($item['sale_unit_type'] ?? 'strip') === 'loose' ? 'loose' : 'strip';
                $packSize = max(1, (int) ($item['pack_size'] ?? $product?->pack_size ?? 1));
                $deductQty = ($saleUnitType === 'loose' && $packSize > 1)
                    ? round($pItem['qty'] / $packSize, 4)
                    : $pItem['qty'];

                // Handle fractional rounding tolerance on the final loose tablet of a strip
                if ($stock->productStock < $deductQty && ($deductQty - (float) $stock->productStock) <= 0.002 && $stock->productStock > 0) {
                    $deductQty = (float) $stock->productStock;
                }

                if ($stock->productStock < $deductQty) {
                    $availLabel = ($saleUnitType === 'loose' && $packSize > 1)
                        ? floor((float) $stock->productStock * $packSize) . ' loose unit(s)'
                        : $stock->productStock;
                    abort(422, "Insufficient stock for batch {$stock->batch_no}. Available: {$availLabel}");
                }

                $stock->decrement('productStock', $deductQty);
                $basePurchase = (float) ($stock->purchase_with_tax ?? 0);
                $purchasePrice = ($saleUnitType === 'loose' && $packSize > 1)
                    ? round($basePurchase / $packSize, 2)
                    : $basePurchase;
                $lineProfit = (($pItem['mrp_price'] - $purchasePrice) * $pItem['qty']) - $pItem['discount_amount'] - $avgFinalDiscount;
                $totalLossProfit += $lineProfit;

                $details[] = [
                    'sale_id' => $sale->id,
                    'stock_id' => $stock->id,
                    'product_id' => $item['product_id'],
                    'batch_no' => $stock->batch_no,
                    'price' => $pItem['mrp_price'],
                    'net_price' => $pItem['net_price'],
                    'discount_amount' => $pItem['discount_amount'],
                    'gst_rate' => $pItem['gst_rate'],
                    'tax_type' => $pItem['tax_type'],
                    'cgst_percent' => $pItem['cgst_percent'],
                    'cgst_amount' => $pItem['cgst_amount'],
                    'sgst_percent' => $pItem['sgst_percent'],
                    'sgst_amount' => $pItem['sgst_amount'],
                    'igst_percent' => $pItem['igst_percent'],
                    'igst_amount' => $pItem['igst_amount'],
                    'lossProfit' => $lineProfit,
                    'quantities' => $pItem['qty'],
                    'sale_unit_type' => $saleUnitType,
                    'pack_size' => $packSize,
                    'purchase_price' => $purchasePrice,
                    'expire_date' => $stock->expire_date,
                ];
            }

            SaleDetails::insert($details);
            $sale->update(['lossProfit' => $totalLossProfit]);

            if (!empty($validated['prescription_id']) && \Illuminate\Support\Facades\Schema::hasTable('hms_prescriptions')) {
                \App\Models\HmsPrescription::where('business_id', $businessId)
                    ->where('id', (int) $validated['prescription_id'])
                    ->update([
                        'status' => 'dispensed',
                        'dispensed_sale_id' => $sale->id,
                    ]);
            }

            return response()->json([
                'message' => __('Sale completed successfully.'),
                'data' => $sale->fresh()->load([
                    'business:id,companyName,address,phoneNumber,tax_name,tax_no,dl_number,app_mode,pictureUrl',
                    'party:id,name,phone,address,type',
                    'payment_type:id,name',
                    'tax:id,name,rate',
                    'details.product:id,productName,productCode',
                ]),
                'business_settings' => $this->getBusinessInvoiceSettings($businessId),
            ], 201);
        });
    }

    public function destroySale(Request $request, Sale $sale): JsonResponse
    {
        abort_if($sale->business_id !== $request->user()->business_id, 403);
        $sale->delete();
        return response()->json(['message' => __('Sale deleted successfully.')]);
    }

    public function saleReturns(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $returns = SaleReturn::with(['sale:id,invoiceNumber,party_id,totalAmount', 'sale.party:id,name'])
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

    public function storeSaleReturn(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $validated = $request->validate([
            'sale_id' => ['required', Rule::exists('sales', 'id')->where('business_id', $businessId)],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_detail_id' => ['required', 'exists:sale_details,id'],
            'items.*.return_qty' => ['required', 'numeric', 'min:0.01'],
        ]);

        return DB::transaction(function () use ($businessId, $validated) {
            $sale = Sale::with('details')->where('business_id', $businessId)->findOrFail($validated['sale_id']);
            $saleReturn = SaleReturn::create([
                'business_id' => $businessId,
                'sale_id' => $sale->id,
                'return_date' => now(),
            ]);

            $totalReturnAmount = 0;
            $totalProfitAdjust = 0;
            $returnDetails = [];

            foreach ($validated['items'] as $row) {
                $detail = $sale->details->firstWhere('id', $row['sale_detail_id']);
                if (!$detail || $row['return_qty'] > $detail->quantities) {
                    abort(422, 'Invalid return quantity.');
                }

                $returnAmount = (float) $detail->price * (float) $row['return_qty'];
                $profitAdjust = ((float) $detail->price - (float) ($detail->purchase_price ?? 0)) * (float) $row['return_qty'];

                $stock = Stock::where('business_id', $businessId)
                    ->where('id', $detail->stock_id)
                    ->first();
                if ($stock) {
                    $detailPackSize = max(1, (int) ($detail->pack_size ?? 1));
                    $restoreQty = (($detail->sale_unit_type ?? 'strip') === 'loose' && $detailPackSize > 1)
                        ? round((float) $row['return_qty'] / $detailPackSize, 4)
                        : (float) $row['return_qty'];
                    $stock->increment('productStock', $restoreQty);
                }

                $detail->quantities -= $row['return_qty'];
                $detail->lossProfit -= $profitAdjust;
                $detail->timestamps = false;
                $detail->save();

                $totalReturnAmount += $returnAmount;
                $totalProfitAdjust += $profitAdjust;

                $returnDetails[] = [
                    'sale_detail_id' => $detail->id,
                    'sale_return_id' => $saleReturn->id,
                    'return_qty' => $row['return_qty'],
                    'business_id' => $businessId,
                    'return_amount' => $returnAmount,
                ];
            }

            SaleReturnDetails::insert($returnDetails);

            $sale->update([
                'totalAmount' => max(0, $sale->totalAmount - $totalReturnAmount),
                'dueAmount' => max(0, $sale->dueAmount - $totalReturnAmount),
                'lossProfit' => $sale->lossProfit - $totalProfitAdjust,
            ]);

            return response()->json([
                'message' => __('Sale return processed successfully.'),
                'data' => $saleReturn,
            ], 201);
        });
    }
}
