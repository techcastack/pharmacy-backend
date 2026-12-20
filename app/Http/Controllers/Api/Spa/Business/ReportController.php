<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\DueCollect;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Party;
use App\Models\PlanSubscribe;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Stock;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function show(Request $request, string $type): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $from = $request->input('from_date');
        $to = $request->input('to_date');
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $applyDate = function ($q, string $col = 'created_at') use ($from, $to) {
            return $q->when($from, fn ($sub) => $sub->whereDate($col, '>=', $from))
                ->when($to, fn ($sub) => $sub->whereDate($col, '<=', $to));
        };

        switch ($type) {
            case 'sales':
                $q = $applyDate(Sale::with(['party:id,name', 'payment_type:id,name'])->where('business_id', $businessId), 'saleDate');
                $summary = ['total' => (float) (clone $q)->sum('totalAmount'), 'paid' => (float) (clone $q)->sum('paidAmount'), 'due' => (float) (clone $q)->sum('dueAmount')];
                $rows = $q->when($search !== '', fn ($s) => $s->where('invoiceNumber', 'like', "%{$search}%"))->latest()->paginate($perPage);
                break;

            case 'sale-returns':
                $q = $applyDate(SaleReturn::with(['sale:id,invoiceNumber,party_id', 'sale.party:id,name'])->withSum('details as total_return_amount', 'return_amount')->where('business_id', $businessId), 'return_date');
                $summary = ['count' => (clone $q)->count()];
                $rows = $q->when($search !== '', fn ($s) => $s->where('invoice_no', 'like', "%{$search}%"))->latest()->paginate($perPage);
                break;

            case 'purchases':
                $q = $applyDate(Purchase::with(['party:id,name', 'payment_type:id,name'])->where('business_id', $businessId), 'purchaseDate');
                $summary = ['total' => (float) (clone $q)->sum('totalAmount'), 'paid' => (float) (clone $q)->sum('paidAmount'), 'due' => (float) (clone $q)->sum('dueAmount')];
                $rows = $q->when($search !== '', fn ($s) => $s->where('invoiceNumber', 'like', "%{$search}%"))->latest()->paginate($perPage);
                break;

            case 'purchase-returns':
                $q = $applyDate(PurchaseReturn::with(['purchase:id,invoiceNumber,party_id', 'purchase.party:id,name'])->withSum('details as total_return_amount', 'return_amount')->where('business_id', $businessId), 'return_date');
                $summary = ['count' => (clone $q)->count()];
                $rows = $q->when($search !== '', fn ($s) => $s->where('invoice_no', 'like', "%{$search}%"))->latest()->paginate($perPage);
                break;

            case 'stocks':
                $q = Stock::with('product:id,productName,productCode,alert_qty')->where('business_id', $businessId);
                $summary = [
                    'total_qty' => (float) (clone $q)->sum('productStock'),
                    'total_stock_value' => round((float) (clone $q)->selectRaw('COALESCE(SUM(productStock * purchase_with_tax), 0) as val')->value('val'), 2),
                ];
                $rows = $q->when($search !== '', fn ($s) => $s->where(fn ($sub) => $sub->where('batch_no', 'like', "%{$search}%")->orWhereHas('product', fn ($p) => $p->where('productName', 'like', "%{$search}%"))))->latest()->paginate($perPage);
                break;

            case 'expired':
                $q = Stock::with('product:id,productName,productCode')->where('business_id', $businessId)->whereNotNull('expire_date')->whereDate('expire_date', '<', Carbon::today())->where('productStock', '>', 0);
                $summary = ['total_expired_batches' => (clone $q)->count()];
                $rows = $q->when($search !== '', fn ($s) => $s->where(fn ($sub) => $sub->where('batch_no', 'like', "%{$search}%")->orWhereHas('product', fn ($p) => $p->where('productName', 'like', "%{$search}%"))))->latest()->paginate($perPage);
                break;

            case 'customer-dues':
                $q = Party::where('business_id', $businessId)->where('type', '!=', 'Supplier')->where('due', '>', 0);
                $summary = ['total_due' => (float) (clone $q)->sum('due')];
                $rows = $q->when($search !== '', fn ($s) => $s->where(fn ($sub) => $sub->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))->latest()->paginate($perPage);
                break;

            case 'supplier-dues':
                $q = Party::where('business_id', $businessId)->where('type', 'Supplier')->where('due', '>', 0);
                $summary = ['total_due' => (float) (clone $q)->sum('due')];
                $rows = $q->when($search !== '', fn ($s) => $s->where(fn ($sub) => $sub->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))->latest()->paginate($perPage);
                break;

            case 'loss-profit':
                $q = $applyDate(Sale::with('party:id,name')->where('business_id', $businessId), 'saleDate');
                $profit = (float) (clone $q)->where('lossProfit', '>', 0)->sum('lossProfit');
                $loss = (float) (clone $q)->where('lossProfit', '<=', 0)->selectRaw('COALESCE(SUM(ABS(lossProfit)), 0) as agg')->value('agg');
                $summary = ['profit' => $profit, 'loss' => $loss, 'net' => $profit - $loss];
                $rows = $q->when($search !== '', fn ($s) => $s->where('invoiceNumber', 'like', "%{$search}%"))->latest()->paginate($perPage);
                break;

            case 'incomes':
                $q = $applyDate(Income::with(['category:id,categoryName', 'payment_type:id,name'])->where('business_id', $businessId), 'incomeDate');
                $summary = ['total' => (float) (clone $q)->sum('amount')];
                $rows = $q->when($search !== '', fn ($s) => $s->where('incomeFor', 'like', "%{$search}%"))->latest()->paginate($perPage);
                break;

            case 'expenses':
                $q = $applyDate(Expense::with(['category:id,categoryName', 'payment_type:id,name'])->where('business_id', $businessId), 'expenseDate');
                $summary = ['total' => (float) (clone $q)->sum('amount')];
                $rows = $q->when($search !== '', fn ($s) => $s->where('expanseFor', 'like', "%{$search}%"))->latest()->paginate($perPage);
                break;

            case 'transactions':
                $q = $applyDate(DueCollect::with(['party:id,name,type', 'payment_type:id,name'])->where('business_id', $businessId), 'paymentDate');
                $summary = ['total_collected' => (float) (clone $q)->sum('payDueAmount')];
                $rows = $q->when($search !== '', fn ($s) => $s->where('invoiceNumber', 'like', "%{$search}%"))->latest()->paginate($perPage);
                break;

            case 'subscriptions':
                $q = PlanSubscribe::with(['plan:id,subscriptionName', 'gateway:id,name'])->where('business_id', $businessId);
                $summary = ['total_spent' => (float) (clone $q)->where('payment_status', 'paid')->sum('price')];
                $rows = $q->latest()->paginate($perPage);
                break;

            case 'gst':
                $gstFilter = (string) $request->input('gst_filter', 'all');
                $salesQ = $applyDate(
                    Sale::with([
                        'party:id,name',
                        'tax:id,name,rate',
                        'details:id,sale_id,gst_rate,tax_type,cgst_amount,sgst_amount,igst_amount',
                    ])->where('business_id', $businessId),
                    'saleDate'
                );
                $purchQ = $applyDate(
                    Purchase::with(['party:id,name', 'tax:id,name,rate'])->where('business_id', $businessId),
                    'purchaseDate'
                );
                if ($search !== '') {
                    $salesQ->where(fn ($sub) => $sub->where('invoiceNumber', 'like', "%{$search}%")->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$search}%")));
                    $purchQ->where(fn ($sub) => $sub->where('invoiceNumber', 'like', "%{$search}%")->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$search}%")));
                }

                $fmtPct = fn (float $r) => rtrim(rtrim(number_format($r, 2, '.', ''), '0'), '.') . '%';

                $mapGstRow = function ($row, string $entryType, string $dateField) use ($fmtPct) {
                    $net = (float) ($row->totalAmount ?? 0);
                    $taxName = trim(strtoupper((string) ($row->tax?->name ?? '')));
                    $taxRate = (float) ($row->tax?->rate ?? 0);
                    $meta = is_array($row->meta ?? null) ? $row->meta : [];
                    $metaTaxType = strtolower((string) ($meta['tax_type'] ?? ''));

                    $detailCgst = 0.0;
                    $detailSgst = 0.0;
                    $detailIgst = 0.0;
                    $detailRates = [];
                    $hasDetailGst = false;

                    if ($entryType === 'Sale' && $row->relationLoaded('details')) {
                        foreach ($row->details as $d) {
                            $dc = (float) ($d->cgst_amount ?? 0);
                            $ds = (float) ($d->sgst_amount ?? 0);
                            $di = (float) ($d->igst_amount ?? 0);
                            $dr = (float) ($d->gst_rate ?? 0);
                            if (($dc + $ds + $di) > 0 || $dr > 0) {
                                $hasDetailGst = true;
                                $detailCgst += $dc;
                                $detailSgst += $ds;
                                $detailIgst += $di;
                                if ($dr > 0) {
                                    $detailRates[] = round($dr, 2);
                                }
                            }
                        }
                    }

                    if ($hasDetailGst && ($detailCgst + $detailSgst + $detailIgst) > 0) {
                        $cgst = round($detailCgst, 2);
                        $sgst = round($detailSgst, 2);
                        $igst = round($detailIgst, 2);
                        $taxAmt = round($cgst + $sgst + $igst, 2);
                        $uniqueRates = collect($detailRates)->unique()->sort()->values()->all();
                        $prefix = ($igst > 0 && ($cgst + $sgst) <= 0)
                            ? 'IGST'
                            : (($igst > 0 && ($cgst + $sgst) > 0) ? 'Mixed GST' : 'CGST+SGST');
                        if (count($uniqueRates) === 1) {
                            $gstTypeLabel = "{$prefix} " . $fmtPct((float) $uniqueRates[0]);
                        } elseif (count($uniqueRates) > 1) {
                            $gstTypeLabel = "{$prefix} (" . implode(', ', array_map($fmtPct, $uniqueRates)) . ')';
                        } else {
                            $gstTypeLabel = $prefix;
                        }
                    } else {
                        $taxAmt = (float) ($row->tax_amount ?? $row->vat_amount ?? 0);
                        $isIgst = str_contains($taxName, 'IGST') || $metaTaxType === 'igst';
                        if ($taxAmt > 0) {
                            $cgst = $isIgst ? 0.0 : round($taxAmt / 2, 2);
                            $sgst = $isIgst ? 0.0 : round($taxAmt - $cgst, 2);
                            $igst = $isIgst ? round($taxAmt, 2) : 0.0;
                            if ($taxName !== '') {
                                $gstTypeLabel = ($taxRate > 0 && !str_contains($taxName, '%'))
                                    ? "{$taxName} " . $fmtPct($taxRate)
                                    : $taxName;
                            } else {
                                $prefix = $isIgst ? 'IGST' : 'CGST+SGST';
                                $gstTypeLabel = $taxRate > 0 ? "{$prefix} " . $fmtPct($taxRate) : $prefix;
                            }
                        } else {
                            $cgst = 0.0;
                            $sgst = 0.0;
                            $igst = 0.0;
                            $gstTypeLabel = 'No Tax';
                        }
                    }

                    $taxable = max(0, $net - $taxAmt);

                    return [
                        'id' => "{$entryType}-{$row->id}",
                        'entry_type' => $entryType,
                        'invoiceNumber' => $row->invoiceNumber,
                        'date' => (string) ($row->{$dateField} ?? $row->created_at ?? ''),
                        'party_name' => $row->party?->name ?? ($entryType === 'Sale' ? 'Walk-in Customer' : '—'),
                        'taxable_amount' => round($taxable, 2),
                        'gst_type' => $gstTypeLabel,
                        'cgst' => $cgst,
                        'sgst' => $sgst,
                        'igst' => $igst,
                        'total_gst' => round($taxAmt, 2),
                        'net_total' => round($net, 2),
                    ];
                };

                $allGst = $salesQ->get()->map(fn ($s) => $mapGstRow($s, 'Sale', 'saleDate'))
                    ->concat($purchQ->get()->map(fn ($p) => $mapGstRow($p, 'Purchase', 'purchaseDate')))
                    ->when($gstFilter === 'gst', fn ($c) => $c->filter(fn ($r) => (float) $r['total_gst'] > 0))
                    ->when($gstFilter === 'non_gst', fn ($c) => $c->filter(fn ($r) => (float) $r['total_gst'] <= 0))
                    ->sortByDesc('date')
                    ->values();
                $summary = [
                    'total_cgst' => round((float) $allGst->sum('cgst'), 2),
                    'total_sgst' => round((float) $allGst->sum('sgst'), 2),
                    'total_igst' => round((float) $allGst->sum('igst'), 2),
                    'total_gst' => round((float) $allGst->sum('total_gst'), 2),
                ];
                $currentPage = max(1, (int) $request->input('page', 1));
                $rows = new \Illuminate\Pagination\LengthAwarePaginator(
                    $allGst->forPage($currentPage, $perPage)->values(),
                    $allGst->count(),
                    $perPage,
                    $currentPage
                );
                break;

            default:
                abort(404, 'Unknown report type.');
        }

        return response()->json([
            'type' => $type,
            'summary' => $summary,
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }
}
