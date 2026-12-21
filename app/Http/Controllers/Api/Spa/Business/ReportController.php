<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\Business;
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
use Illuminate\Support\Facades\DB;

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

            case 'schedule-register':
                $schedFilter = strtoupper(trim((string) $request->input('schedule', 'ALL')));
                $q = DB::table('sale_details as sd')
                    ->join('sales as s', 's.id', '=', 'sd.sale_id')
                    ->join('products as p', 'p.id', '=', 'sd.product_id')
                    ->leftJoin('parties as pt', 'pt.id', '=', 's.party_id')
                    ->where('s.business_id', $businessId)
                    ->whereIn('p.drug_schedule', ['H', 'H1', 'X'])
                    ->when(in_array($schedFilter, ['H', 'H1', 'X'], true), fn ($w) => $w->where('p.drug_schedule', $schedFilter))
                    ->when($from, fn ($w) => $w->whereDate('s.saleDate', '>=', $from))
                    ->when($to, fn ($w) => $w->whereDate('s.saleDate', '<=', $to))
                    ->when($search !== '', function ($w) use ($search) {
                        $w->where(function ($sub) use ($search) {
                            $sub->where('s.invoiceNumber', 'like', "%{$search}%")
                                ->orWhere('p.productName', 'like', "%{$search}%")
                                ->orWhere('sd.batch_no', 'like', "%{$search}%")
                                ->orWhere('s.prescriber_name', 'like', "%{$search}%")
                                ->orWhere('s.rx_patient_name', 'like', "%{$search}%")
                                ->orWhere('pt.name', 'like', "%{$search}%");
                        });
                    })
                    ->select([
                        'sd.id',
                        's.invoiceNumber',
                        's.saleDate',
                        's.rx_patient_name',
                        's.rx_patient_age_gender',
                        's.prescriber_name',
                        's.prescriber_reg_no',
                        'pt.name as party_name',
                        'p.productName',
                        'p.drug_schedule',
                        'sd.batch_no',
                        'sd.expire_date',
                        'sd.quantities',
                        'sd.sale_unit_type',
                    ])
                    ->orderByDesc('s.saleDate')
                    ->orderByDesc('sd.id');

                $allSched = $q->get();
                $summary = [
                    'total_entries' => $allSched->count(),
                    'h1_count' => $allSched->where('drug_schedule', 'H1')->count(),
                    'x_count' => $allSched->where('drug_schedule', 'X')->count(),
                    'h_count' => $allSched->where('drug_schedule', 'H')->count(),
                ];
                $currentPage = max(1, (int) $request->input('page', 1));
                $mappedSched = $allSched->map(fn ($r) => [
                    'id' => $r->id,
                    'invoiceNumber' => $r->invoiceNumber,
                    'saleDate' => $r->saleDate,
                    'patient_name' => $r->rx_patient_name ?: ($r->party_name ?: 'Walk-in Patient'),
                    'patient_age_gender' => $r->rx_patient_age_gender ?: '—',
                    'prescriber_name' => $r->prescriber_name ?: '—',
                    'prescriber_reg_no' => $r->prescriber_reg_no ?: '—',
                    'productName' => $r->productName,
                    'drug_schedule' => $r->drug_schedule,
                    'batch_no' => $r->batch_no ?: '—',
                    'expire_date' => $r->expire_date,
                    'quantities' => (float) $r->quantities,
                    'sale_unit_type' => $r->sale_unit_type ?: 'strip',
                ]);
                $rows = new \Illuminate\Pagination\LengthAwarePaginator(
                    $mappedSched->forPage($currentPage, $perPage)->values(),
                    $mappedSched->count(),
                    $perPage,
                    $currentPage
                );
                break;

            case 'gstr1':
                $hsnRowsRaw = DB::table('sale_details as sd')
                    ->join('sales as s', 's.id', '=', 'sd.sale_id')
                    ->join('products as p', 'p.id', '=', 'sd.product_id')
                    ->where('s.business_id', $businessId)
                    ->when($from, fn ($w) => $w->whereDate('s.saleDate', '>=', $from))
                    ->when($to, fn ($w) => $w->whereDate('s.saleDate', '<=', $to))
                    ->when($search !== '', function ($w) use ($search) {
                        $w->where(function ($sub) use ($search) {
                            $sub->where('p.hsn_code', 'like', "%{$search}%")
                                ->orWhere('p.productName', 'like', "%{$search}%");
                        });
                    })
                    ->select([
                        DB::raw("COALESCE(NULLIF(TRIM(p.hsn_code), ''), 'UNASSIGNED') as hsn_code"),
                        'sd.gst_rate',
                        'sd.quantities',
                        'sd.price',
                        'sd.discount_amount',
                        'sd.cgst_amount',
                        'sd.sgst_amount',
                        'sd.igst_amount',
                    ])
                    ->get();

                $grouped = [];
                foreach ($hsnRowsRaw as $r) {
                    $rate = round((float) ($r->gst_rate ?? 0), 2);
                    $key = $r->hsn_code . '|' . $rate;
                    $lineGross = max(0, ((float) $r->price * (float) $r->quantities) - (float) ($r->discount_amount ?? 0));
                    $cgst = (float) ($r->cgst_amount ?? 0);
                    $sgst = (float) ($r->sgst_amount ?? 0);
                    $igst = (float) ($r->igst_amount ?? 0);
                    $totalTax = $cgst + $sgst + $igst;
                    $taxable = max(0, $lineGross - $totalTax);
                    if (!isset($grouped[$key])) {
                        $grouped[$key] = [
                            'id' => $key,
                            'hsn_code' => $r->hsn_code,
                            'gst_rate' => $rate,
                            'total_qty' => 0.0,
                            'taxable_value' => 0.0,
                            'cgst' => 0.0,
                            'sgst' => 0.0,
                            'igst' => 0.0,
                            'total_gst' => 0.0,
                            'invoice_value' => 0.0,
                        ];
                    }
                    $grouped[$key]['total_qty'] = round($grouped[$key]['total_qty'] + (float) $r->quantities, 2);
                    $grouped[$key]['taxable_value'] = round($grouped[$key]['taxable_value'] + $taxable, 2);
                    $grouped[$key]['cgst'] = round($grouped[$key]['cgst'] + $cgst, 2);
                    $grouped[$key]['sgst'] = round($grouped[$key]['sgst'] + $sgst, 2);
                    $grouped[$key]['igst'] = round($grouped[$key]['igst'] + $igst, 2);
                    $grouped[$key]['total_gst'] = round($grouped[$key]['total_gst'] + $totalTax, 2);
                    $grouped[$key]['invoice_value'] = round($grouped[$key]['invoice_value'] + $lineGross, 2);
                }

                $hsnCollection = collect(array_values($grouped))->sortBy([['hsn_code', 'asc'], ['gst_rate', 'asc']])->values();
                $summary = [
                    'hsn_count' => $hsnCollection->count(),
                    'total_taxable' => round((float) $hsnCollection->sum('taxable_value'), 2),
                    'total_cgst' => round((float) $hsnCollection->sum('cgst'), 2),
                    'total_sgst' => round((float) $hsnCollection->sum('sgst'), 2),
                    'total_igst' => round((float) $hsnCollection->sum('igst'), 2),
                    'total_gst' => round((float) $hsnCollection->sum('total_gst'), 2),
                ];
                $currentPage = max(1, (int) $request->input('page', 1));
                $rows = new \Illuminate\Pagination\LengthAwarePaginator(
                    $hsnCollection->forPage($currentPage, $perPage)->values(),
                    $hsnCollection->count(),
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

    public function liveAudit(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $from = $request->input('from_date');
        $to = $request->input('to_date');
        $business = Business::where('id', $businessId)
            ->first(['id', 'companyName', 'tax_no', 'dl_number', 'address', 'phoneNumber']);

        // Section A: Live Inventory Ledger (stocks + purchases GRN + sales qty)
        $purchasesByStock = DB::table('purchase_details as pd')
            ->join('purchases as p', 'p.id', '=', 'pd.purchase_id')
            ->where('p.business_id', $businessId)
            ->when($from, fn ($w) => $w->whereDate('p.purchaseDate', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('p.purchaseDate', '<=', $to))
            ->groupBy('pd.stock_id')
            ->selectRaw('pd.stock_id, COALESCE(SUM(pd.quantities + pd.free_qty), 0) as qty')
            ->pluck('qty', 'stock_id');

        $salesByStock = DB::table('sale_details as sd')
            ->join('sales as s', 's.id', '=', 'sd.sale_id')
            ->where('s.business_id', $businessId)
            ->when($from, fn ($w) => $w->whereDate('s.saleDate', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('s.saleDate', '<=', $to))
            ->groupBy('sd.stock_id')
            ->selectRaw('sd.stock_id, COALESCE(SUM(CASE WHEN sd.sale_unit_type = "loose" AND sd.pack_size > 1 THEN sd.quantities / sd.pack_size ELSE sd.quantities END), 0) as qty')
            ->pluck('qty', 'stock_id');

        $stocks = Stock::with(['product:id,productName,drug_schedule,pack_size,unit_id', 'product.unit:id,unitName'])
            ->where('business_id', $businessId)
            ->orderBy('expire_date', 'asc')
            ->limit(150)
            ->get();

        $sectionA = $stocks->map(function ($st) use ($purchasesByStock, $salesByStock, $business) {
            $grn = round((float) ($purchasesByStock[$st->id] ?? 0), 2);
            $sold = round((float) ($salesByStock[$st->id] ?? 0), 2);
            $closing = round((float) $st->productStock, 2);
            $opening = max(0, round($closing + $sold - $grn, 2));
            return [
                'id' => $st->id,
                'branch' => $business?->companyName ?: 'Main Pharmacy',
                'medicineName' => $st->product?->productName ?: 'Unknown',
                'schedule' => in_array($st->product?->drug_schedule, ['H', 'H1', 'X'], true) ? $st->product->drug_schedule : 'General',
                'batchNo' => $st->batch_no ?: '—',
                'expDate' => $st->expire_date ? Carbon::parse($st->expire_date)->format('d-m-Y') : 'N/A',
                'packSize' => '1x' . max(1, (int) ($st->product?->pack_size ?? 1)),
                'uom' => $st->product?->unit?->unitName ?: 'Unit',
                'openingStock' => $opening,
                'purchasesGrn' => $grn,
                'sales' => $sold,
                'physicalQty' => $closing,
                'mrp' => round((float) ($st->sales_price ?? 0), 2),
                'reason' => 'Live system stock snapshot',
                'auditedBy' => 'System Audit',
            ];
        })->values()->all();

        // Section B: Live Billing & Reverse GST Integrity
        $sales = Sale::with(['payment_type:id,name', 'details:id,sale_id,gst_rate,tax_type,igst_amount'])
            ->where('business_id', $businessId)
            ->when($from, fn ($w) => $w->whereDate('saleDate', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('saleDate', '<=', $to))
            ->latest('saleDate')
            ->limit(100)
            ->get();

        $sectionB = $sales->map(function ($s) use ($business) {
            $firstRate = (float) ($s->details->first()?->gst_rate ?? 0);
            $isIgst = $s->details->sum('igst_amount') > 0;
            $disc = (float) ($s->discountAmount ?? 0);
            $totalMrp = round((float) ($s->totalAmount ?? 0) + $disc, 2);
            return [
                'id' => $s->id,
                'branch' => $business?->companyName ?: 'Main Pharmacy',
                'invoiceNo' => $s->invoiceNumber,
                'date' => $s->saleDate ? Carbon::parse($s->saleDate)->format('d-m-Y') : '—',
                'paymentMode' => $s->payment_type?->name ?: ($s->paymentType ?: 'Cash'),
                'totalMrp' => $totalMrp,
                'gstRate' => round($firstRate, 2),
                'isIgst' => $isIgst,
                'discount' => round($disc, 2),
                'finalPaid' => round((float) ($s->paidAmount ?? 0), 2),
                'remarks' => $s->dueAmount > 0 ? 'Credit due pending' : 'Verified live invoice',
            ];
        })->values()->all();

        // Section C: Live Refunded / Returned Invoices Log
        $returns = SaleReturn::with(['sale:id,invoiceNumber,saleDate,totalAmount,user_id', 'sale.user:id,name'])
            ->withSum('details as total_return_amount', 'return_amount')
            ->where('business_id', $businessId)
            ->when($from, fn ($w) => $w->whereDate('return_date', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('return_date', '<=', $to))
            ->latest('return_date')
            ->limit(50)
            ->get();

        $sectionC = $returns->map(function ($r) use ($business) {
            $retAmt = round((float) ($r->total_return_amount ?? 0), 2);
            $afterAmt = round((float) ($r->sale?->totalAmount ?? 0), 2);
            return [
                'id' => $r->id,
                'branch' => $business?->companyName ?: 'Main Pharmacy',
                'invoiceNo' => $r->sale?->invoiceNumber ?: ($r->invoice_no ?: '—'),
                'originalDateTime' => $r->sale?->saleDate ? Carbon::parse($r->sale->saleDate)->format('d-m-Y H:i') : '—',
                'originalAmount' => round($afterAmt + $retAmt, 2),
                'action' => 'Refunded',
                'modifiedAmount' => $afterAmt,
                'reason' => 'Customer sales return (' . ($r->invoice_no ?: 'SR') . ')',
                'staffUserId' => $r->sale?->user?->name ?: 'Staff',
                'approvedBy' => 'Store Admin',
                'timestamp' => $r->return_date ? Carbon::parse($r->return_date)->format('d-m-Y H:i') : '—',
            ];
        })->values()->all();

        // Section D: Live Expired / Near-Expiry (<90 days) Stock Log
        $today = Carbon::today();
        $d90 = $today->copy()->addDays(90);
        $expStocks = Stock::with('product:id,productName,drug_schedule,pack_size')
            ->where('business_id', $businessId)
            ->where('productStock', '>', 0)
            ->whereNotNull('expire_date')
            ->whereDate('expire_date', '<=', $d90)
            ->orderBy('expire_date', 'asc')
            ->limit(100)
            ->get();

        $sectionD = $expStocks->map(function ($st) use ($today, $business) {
            $exp = Carbon::parse($st->expire_date)->startOfDay();
            $days = (int) $today->diffInDays($exp, false);
            $status = $days < 0 ? 'Expired' : ($days <= 30 ? '<30 Days' : '<90 Days');
            return [
                'id' => $st->id,
                'branch' => $business?->companyName ?: 'Main Pharmacy',
                'medicineName' => $st->product?->productName ?: 'Unknown',
                'schedule' => in_array($st->product?->drug_schedule, ['H', 'H1', 'X'], true) ? $st->product->drug_schedule : 'General',
                'batchNo' => $st->batch_no ?: '—',
                'expDate' => $exp->format('d-m-Y'),
                'status' => $status,
                'qty' => round((float) $st->productStock, 2),
                'packSize' => '1x' . max(1, (int) ($st->product?->pack_size ?? 1)),
                'mrp' => round((float) ($st->sales_price ?? 0), 2),
                'actionTaken' => $days < 0 ? 'Quarantined' : 'Supplier Return',
            ];
        })->values()->all();

        return response()->json([
            'metadata' => [
                'facilityName' => $business?->companyName ?: 'Pharmacy Store',
                'dlNumber' => $business?->dl_number ?: 'Not configured (set in Store Settings)',
                'gstin' => $business?->tax_no ?: 'Not configured',
                'address' => $business?->address ?: '',
                'phone' => $business?->phoneNumber ?: '',
            ],
            'section_a_inventory' => $sectionA,
            'section_b_billing' => $sectionB,
            'section_c_cancelled' => $sectionC,
            'section_d_expiry' => $sectionD,
        ]);
    }
}
