<?php

namespace App\Http\Controllers\Api\Spa\Business;

use AgeekDev\Barcode\Enums\Type as BarcodeType;
use AgeekDev\Barcode\Facades\Barcode;
use App\Helpers\HasUploader;
use App\Http\Controllers\Controller;
use App\Models\BoxSize;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\MedicineType;
use App\Models\Party;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Tax;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;

class CatalogController extends Controller
{
    use HasUploader;

    private const ATTRIBUTE_MODELS = [
        'categories' => ['model' => Category::class, 'nameCol' => 'categoryName', 'hasDesc' => true],
        'units' => ['model' => Unit::class, 'nameCol' => 'unitName', 'hasDesc' => false],
        'medicine-types' => ['model' => MedicineType::class, 'nameCol' => 'name', 'hasDesc' => false],
        'manufacturers' => ['model' => Manufacturer::class, 'nameCol' => 'name', 'hasDesc' => true],
        'box-sizes' => ['model' => BoxSize::class, 'nameCol' => 'name', 'hasDesc' => false],
    ];

    public function meta(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $nextId = (Product::max('id') ?? 0) + 1;

        return response()->json([
            'categories' => Category::where('business_id', $businessId)->where('status', 1)->orderBy('categoryName')->get(['id', 'categoryName']),
            'units' => Unit::where('business_id', $businessId)->where('status', 1)->orderBy('unitName')->get(['id', 'unitName']),
            'medicine_types' => MedicineType::where('business_id', $businessId)->where('status', 1)->orderBy('name')->get(['id', 'name']),
            'manufacturers' => Manufacturer::where('business_id', $businessId)->where('status', 1)->orderBy('name')->get(['id', 'name']),
            'box_sizes' => BoxSize::where('business_id', $businessId)->where('status', 1)->orderBy('name')->get(['id', 'name']),
            'taxes' => Tax::where('business_id', $businessId)->where('status', 1)->get(['id', 'name', 'rate']),
            'suggested_code' => str_pad((string) $nextId, 4, '0', STR_PAD_LEFT),
            'barcode_types' => array_map(fn ($c) => $c->value, BarcodeType::cases()),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $products = Product::with([
            'unit:id,unitName',
            'category:id,categoryName',
            'manufacterer:id,name',
            'medicine_type:id,name',
            'box_size:id,name',
            'stocks' => fn ($q) => $q->orderByRaw('expire_date IS NULL, expire_date ASC, id ASC'),
        ])
            ->withSum('stocks', 'productStock')
            ->where('business_id', $businessId)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('productName', 'like', "%{$search}%")
                        ->orWhere('productCode', 'like', "%{$search}%")
                        ->orWhere('composition_salt', 'like', "%{$search}%")
                        ->orWhere('hsn_code', 'like', "%{$search}%")
                        ->orWhere('rack_location', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($c) => $c->where('categoryName', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return $this->paginated($products);
    }

    public function substitutes(Request $request, Product $product): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($product->business_id !== $businessId, 403);

        $salt = trim((string) ($product->composition_salt ?? ''));
        if ($salt === '') {
            return response()->json([
                'composition_salt' => null,
                'data' => [],
            ]);
        }

        $alternatives = Product::with(['category:id,categoryName', 'unit:id,unitName', 'manufacterer:id,name', 'tax:id,name,rate'])
            ->where('business_id', $businessId)
            ->where('id', '!=', $product->id)
            ->whereRaw('LOWER(TRIM(composition_salt)) = ?', [strtolower($salt)])
            ->nonExpired()
            ->get();

        return response()->json([
            'composition_salt' => $salt,
            'data' => $alternatives,
        ]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        if ($request->filled('tax_type')) {
            $request->merge(['tax_type' => strtolower((string) $request->input('tax_type'))]);
        }
        if ($request->has('allow_loose_sale')) {
            $request->merge(['allow_loose_sale' => $request->boolean('allow_loose_sale')]);
        }

        $validated = $request->validate([
            'productName' => ['required', 'string', 'max:255'],
            'composition_salt' => ['nullable', 'string', 'max:191'],
            'productCode' => ['nullable', 'string', 'max:100', Rule::unique('products')->where('business_id', $businessId)],
            'hsn_code' => ['nullable', 'string', 'max:20'],
            'drug_schedule' => ['nullable', 'in:General,H,H1,X'],
            'rack_location' => ['nullable', 'string', 'max:50'],
            'pack_size' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'loose_unit_name' => ['nullable', 'string', 'max:30'],
            'allow_loose_sale' => ['nullable', 'boolean'],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('business_id', $businessId)],
            'unit_id' => ['nullable', Rule::exists('units', 'id')->where('business_id', $businessId)],
            'type_id' => ['nullable', Rule::exists('medicine_types', 'id')->where('business_id', $businessId)],
            'manufacturer_id' => ['nullable', Rule::exists('manufacturers', 'id')->where('business_id', $businessId)],
            'box_size_id' => ['nullable', Rule::exists('box_sizes', 'id')->where('business_id', $businessId)],
            'tax_id' => ['nullable', Rule::exists('taxes', 'id')->where('business_id', $businessId)],
            'tax_type' => ['nullable', 'in:inclusive,exclusive'],
            'alert_qty' => ['nullable', 'numeric', 'min:0'],
            'batch_no' => ['nullable', 'string', 'max:100'],
            'productStock' => ['nullable', 'numeric', 'min:0'],
            'purchase_without_tax' => ['nullable', 'numeric', 'min:0'],
            'purchase_with_tax' => ['nullable', 'numeric', 'min:0'],
            'profit_percent' => ['nullable', 'numeric'],
            'sales_price' => ['required', 'numeric', 'min:0'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'dealer_price' => ['nullable', 'numeric', 'min:0'],
            'mfg_date' => ['nullable', 'date'],
            'expire_date' => ['nullable', 'date'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        $imagePath = $request->hasFile('image') ? $this->upload($request, 'image') : null;

        $product = DB::transaction(function () use ($businessId, $validated, $imagePath) {
            $purchaseNoTax = (float) ($validated['purchase_without_tax'] ?? 0);
            $purchaseWithTax = (float) ($validated['purchase_with_tax'] ?? $purchaseNoTax);

            $product = Product::create([
                'business_id' => $businessId,
                'productName' => $validated['productName'],
                'composition_salt' => !empty($validated['composition_salt']) ? trim($validated['composition_salt']) : null,
                'productCode' => $validated['productCode'] ?: str_pad((string) ((Product::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT),
                'hsn_code' => !empty($validated['hsn_code']) ? trim($validated['hsn_code']) : null,
                'drug_schedule' => $validated['drug_schedule'] ?? 'General',
                'rack_location' => !empty($validated['rack_location']) ? trim($validated['rack_location']) : null,
                'pack_size' => max(1, (int) ($validated['pack_size'] ?? 1)),
                'loose_unit_name' => !empty($validated['loose_unit_name']) ? trim($validated['loose_unit_name']) : null,
                'allow_loose_sale' => (bool) ($validated['allow_loose_sale'] ?? false),
                'category_id' => $validated['category_id'] ?? null,
                'unit_id' => $validated['unit_id'] ?? null,
                'type_id' => $validated['type_id'] ?? null,
                'manufacturer_id' => $validated['manufacturer_id'] ?? null,
                'box_size_id' => $validated['box_size_id'] ?? null,
                'tax_id' => $validated['tax_id'] ?? null,
                'tax_type' => $validated['tax_type'] ?? 'exclusive',
                'alert_qty' => $validated['alert_qty'] ?? 5,
                'purchase_without_tax' => $purchaseNoTax,
                'purchase_with_tax' => $purchaseWithTax,
                'profit_percent' => $validated['profit_percent'] ?? 0,
                'sales_price' => $validated['sales_price'],
                'wholesale_price' => $validated['wholesale_price'] ?? $validated['sales_price'],
                'images' => $imagePath ? [$imagePath] : null,
            ]);

            if (isset($validated['productStock']) || !empty($validated['batch_no'])) {
                Stock::create([
                    'business_id' => $businessId,
                    'product_id' => $product->id,
                    'batch_no' => !empty($validated['batch_no']) ? $validated['batch_no'] : ('B-' . $product->id . '-1'),
                    'productStock' => $validated['productStock'] ?? 0,
                    'purchase_without_tax' => $purchaseNoTax,
                    'purchase_with_tax' => $purchaseWithTax,
                    'profit_percent' => $validated['profit_percent'] ?? 0,
                    'sales_price' => $validated['sales_price'],
                    'wholesale_price' => $validated['wholesale_price'] ?? $validated['sales_price'],
                    'dealer_price' => $validated['dealer_price'] ?? $validated['sales_price'],
                    'mfg_date' => $validated['mfg_date'] ?? null,
                    'expire_date' => $validated['expire_date'] ?? null,
                ]);
            }

            return $product;
        });

        return response()->json([
            'message' => __('Product created successfully.'),
            'data' => $product->load(['unit:id,unitName', 'category:id,categoryName', 'stocks']),
        ], 201);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($product->business_id !== $businessId, 403);

        if ($request->filled('tax_type')) {
            $request->merge(['tax_type' => strtolower((string) $request->input('tax_type'))]);
        }
        if ($request->has('allow_loose_sale')) {
            $request->merge(['allow_loose_sale' => $request->boolean('allow_loose_sale')]);
        }

        $validated = $request->validate([
            'productName' => ['required', 'string', 'max:255'],
            'composition_salt' => ['nullable', 'string', 'max:191'],
            'productCode' => ['nullable', 'string', 'max:100', Rule::unique('products')->where('business_id', $businessId)->ignore($product->id)],
            'hsn_code' => ['nullable', 'string', 'max:20'],
            'drug_schedule' => ['nullable', 'in:General,H,H1,X'],
            'rack_location' => ['nullable', 'string', 'max:50'],
            'pack_size' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'loose_unit_name' => ['nullable', 'string', 'max:30'],
            'allow_loose_sale' => ['nullable', 'boolean'],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('business_id', $businessId)],
            'unit_id' => ['nullable', Rule::exists('units', 'id')->where('business_id', $businessId)],
            'type_id' => ['nullable', Rule::exists('medicine_types', 'id')->where('business_id', $businessId)],
            'manufacturer_id' => ['nullable', Rule::exists('manufacturers', 'id')->where('business_id', $businessId)],
            'box_size_id' => ['nullable', Rule::exists('box_sizes', 'id')->where('business_id', $businessId)],
            'tax_id' => ['nullable', Rule::exists('taxes', 'id')->where('business_id', $businessId)],
            'tax_type' => ['nullable', 'in:inclusive,exclusive'],
            'alert_qty' => ['nullable', 'numeric', 'min:0'],
            'sales_price' => ['required', 'numeric', 'min:0'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'purchase_without_tax' => ['nullable', 'numeric', 'min:0'],
            'purchase_with_tax' => ['nullable', 'numeric', 'min:0'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('image')) {
            $validated['images'] = [$this->upload($request, 'image')];
        }
        unset($validated['image']);

        if (array_key_exists('composition_salt', $validated)) {
            $validated['composition_salt'] = !empty($validated['composition_salt']) ? trim($validated['composition_salt']) : null;
        }
        if (array_key_exists('hsn_code', $validated)) {
            $validated['hsn_code'] = !empty($validated['hsn_code']) ? trim($validated['hsn_code']) : null;
        }
        if (array_key_exists('rack_location', $validated)) {
            $validated['rack_location'] = !empty($validated['rack_location']) ? trim($validated['rack_location']) : null;
        }
        if (array_key_exists('loose_unit_name', $validated)) {
            $validated['loose_unit_name'] = !empty($validated['loose_unit_name']) ? trim($validated['loose_unit_name']) : null;
        }
        if (array_key_exists('drug_schedule', $validated)) {
            $validated['drug_schedule'] = $validated['drug_schedule'] ?: 'General';
        }
        if (array_key_exists('pack_size', $validated)) {
            $validated['pack_size'] = max(1, (int) ($validated['pack_size'] ?? 1));
        }
        if (array_key_exists('allow_loose_sale', $validated)) {
            $validated['allow_loose_sale'] = (bool) ($validated['allow_loose_sale'] ?? false);
        }

        $product->update($validated);

        return response()->json([
            'message' => __('Product updated successfully.'),
            'data' => $product->fresh()->load(['unit:id,unitName', 'category:id,categoryName', 'stocks']),
        ]);
    }

    public function addStock(Request $request, Product $product): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($product->business_id !== $businessId, 403);

        $validated = $request->validate([
            'batch_no' => ['required', 'string', 'max:100'],
            'productStock' => ['required', 'numeric', 'min:0.01'],
            'purchase_without_tax' => ['nullable', 'numeric', 'min:0'],
            'purchase_with_tax' => ['nullable', 'numeric', 'min:0'],
            'sales_price' => ['required', 'numeric', 'min:0'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'dealer_price' => ['nullable', 'numeric', 'min:0'],
            'mfg_date' => ['nullable', 'date'],
            'expire_date' => ['nullable', 'date'],
        ]);

        $existing = Stock::where('business_id', $businessId)
            ->where('product_id', $product->id)
            ->where('batch_no', $validated['batch_no'])
            ->first();

        $stock = Stock::updateOrCreate(
            ['business_id' => $businessId, 'product_id' => $product->id, 'batch_no' => $validated['batch_no']],
            [
                'productStock' => ($existing->productStock ?? 0) + (float) $validated['productStock'],
                'purchase_without_tax' => $validated['purchase_without_tax'] ?? ($product->purchase_without_tax ?? 0),
                'purchase_with_tax' => $validated['purchase_with_tax'] ?? ($product->purchase_with_tax ?? 0),
                'sales_price' => $validated['sales_price'],
                'wholesale_price' => $validated['wholesale_price'] ?? $validated['sales_price'],
                'dealer_price' => $validated['dealer_price'] ?? $validated['sales_price'],
                'mfg_date' => $validated['mfg_date'] ?? null,
                'expire_date' => $validated['expire_date'] ?? null,
            ]
        );

        return response()->json([
            'message' => __('Batch stock updated successfully.'),
            'data' => $stock,
        ], 201);
    }

    public function destroyProduct(Request $request, Product $product): JsonResponse
    {
        abort_if($product->business_id !== $request->user()->business_id, 403);
        $product->delete();
        return response()->json(['message' => __('Product deleted successfully.')]);
    }

    public function stocks(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $expiredOnly = $request->boolean('expired');
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $stocks = Stock::with(['product:id,productName,productCode,composition_salt,hsn_code,drug_schedule,rack_location,pack_size,loose_unit_name,allow_loose_sale,alert_qty,category_id,unit_id,tax_id,images', 'product.category:id,categoryName', 'product.unit:id,unitName', 'product.tax:id,name,rate'])
            ->where('business_id', $businessId)
            ->when($expiredOnly, function ($q) {
                $q->whereNotNull('expire_date')
                    ->whereDate('expire_date', '<', Carbon::today())
                    ->where('productStock', '>', 0);
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('batch_no', 'like', "%{$search}%")
                        ->orWhereHas('product', fn ($p) => $p->where('productName', 'like', "%{$search}%")->orWhere('productCode', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return $this->paginated($stocks);
    }

    // Unified Attributes CRUD (categories, units, medicine-types, manufacturers, box-sizes)
    public function listAttributes(Request $request, string $type): JsonResponse
    {
        $cfg = $this->resolveAttr($type);
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $rows = $cfg['model']::where('business_id', $businessId)
            ->when($search !== '', fn ($q) => $q->where($cfg['nameCol'], 'like', "%{$search}%"))
            ->latest()
            ->paginate($perPage);

        return $this->paginated($rows);
    }

    public function storeAttribute(Request $request, string $type): JsonResponse
    {
        $cfg = $this->resolveAttr($type);
        $businessId = $request->user()->business_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['boolean'],
        ]);

        $payload = [
            'business_id' => $businessId,
            $cfg['nameCol'] => $validated['name'],
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ];
        if ($cfg['hasDesc']) {
            $payload['description'] = $validated['description'] ?? null;
        }

        $item = $cfg['model']::create($payload);
        return response()->json(['message' => __('Saved successfully.'), 'data' => $item], 201);
    }

    public function updateAttribute(Request $request, string $type, int $id): JsonResponse
    {
        $cfg = $this->resolveAttr($type);
        $businessId = $request->user()->business_id;
        $item = $cfg['model']::where('business_id', $businessId)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['boolean'],
        ]);

        $payload = [
            $cfg['nameCol'] => $validated['name'],
            'status' => ($validated['status'] ?? $item->status) ? 1 : 0,
        ];
        if ($cfg['hasDesc']) {
            $payload['description'] = $validated['description'] ?? null;
        }

        $item->update($payload);
        return response()->json(['message' => __('Updated successfully.'), 'data' => $item->fresh()]);
    }

    public function toggleAttributeStatus(Request $request, string $type, int $id): JsonResponse
    {
        $cfg = $this->resolveAttr($type);
        $item = $cfg['model']::where('business_id', $request->user()->business_id)->findOrFail($id);
        $item->update(['status' => $item->status ? 0 : 1]);
        return response()->json(['message' => __('Status updated.'), 'data' => $item->fresh()]);
    }

    public function destroyAttribute(Request $request, string $type, int $id): JsonResponse
    {
        $cfg = $this->resolveAttr($type);
        $item = $cfg['model']::where('business_id', $request->user()->business_id)->findOrFail($id);
        $item->delete();
        return response()->json(['message' => __('Deleted successfully.')]);
    }

    public function generateBarcodes(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $validated = $request->validate([
            'barcode_type' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $request->user()->business_id)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100'],
            'items.*.packing_date' => ['nullable', 'string', 'max:40'],
        ]);

        $typeEnum = BarcodeType::tryFrom($validated['barcode_type'] ?? BarcodeType::TYPE_CODE_128->value)
            ?? BarcodeType::TYPE_CODE_128;

        $labels = [];
        foreach ($validated['items'] as $entry) {
            $product = Product::where('business_id', $businessId)->find($entry['product_id']);
            if (!$product || !$product->productCode) {
                continue;
            }
            $svg = Barcode::imageType('svg')->type($typeEnum)->generate((string) $product->productCode);
            for ($i = 0; $i < (int) $entry['qty']; $i++) {
                $labels[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->productName,
                    'product_code' => $product->productCode,
                    'sales_price' => $product->sales_price,
                    'packing_date' => $entry['packing_date'] ?? null,
                    'barcode_svg' => $svg,
                ];
            }
        }

        return response()->json([
            'labels' => $labels,
            'barcode_types' => array_map(fn ($c) => $c->value, BarcodeType::cases()),
        ]);
    }

    public function bulkUploadProducts(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        $businessId = $request->user()->business_id;
        $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);

        if (count($rows) < 2) {
            return response()->json(['message' => __('Spreadsheet has no data rows.')], 422);
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        $created = 0;

        DB::transaction(function () use ($rows, $headers, $businessId, &$created) {
            foreach (array_slice($rows, 1) as $row) {
                if (count(array_filter($row, fn ($v) => $v !== null && $v !== '')) === 0) {
                    continue;
                }
                $assoc = [];
                foreach ($headers as $idx => $key) {
                    if ($key !== '') {
                        $assoc[$key] = $row[$idx] ?? null;
                    }
                }
                $name = trim((string) ($assoc['productname'] ?? $assoc['product_name'] ?? $assoc['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $catId = null;
                $catName = trim((string) ($assoc['category'] ?? ''));
                if ($catName !== '') {
                    $catId = Category::firstOrCreate(
                        ['business_id' => $businessId, 'categoryName' => $catName],
                        ['status' => 1]
                    )->id;
                }

                $unitId = null;
                $unitName = trim((string) ($assoc['unit'] ?? ''));
                if ($unitName !== '') {
                    $unitId = Unit::firstOrCreate(
                        ['business_id' => $businessId, 'unitName' => $unitName],
                        ['status' => 1]
                    )->id;
                }

                $code = trim((string) ($assoc['productcode'] ?? $assoc['code'] ?? ''));
                $purchase = (float) ($assoc['purchase_price'] ?? $assoc['purchase_with_tax'] ?? 0);
                $sale = (float) ($assoc['sales_price'] ?? $assoc['sale_price'] ?? 0);
                $stockQty = (float) ($assoc['stock'] ?? $assoc['qty'] ?? 0);

                $product = Product::create([
                    'business_id' => $businessId,
                    'productName' => $name,
                    'productCode' => $code !== '' ? $code : str_pad((string) ((Product::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT),
                    'category_id' => $catId,
                    'unit_id' => $unitId,
                    'purchase_without_tax' => $purchase,
                    'purchase_with_tax' => $purchase,
                    'sales_price' => $sale,
                    'wholesale_price' => (float) ($assoc['wholesale_price'] ?? $sale),
                    'alert_qty' => (float) ($assoc['alert_qty'] ?? 5),
                ]);

                if ($stockQty > 0) {
                    Stock::create([
                        'business_id' => $businessId,
                        'product_id' => $product->id,
                        'batch_no' => trim((string) ($assoc['batch_no'] ?? '')) ?: ('B-' . $product->id),
                        'productStock' => $stockQty,
                        'purchase_without_tax' => $purchase,
                        'purchase_with_tax' => $purchase,
                        'sales_price' => $sale,
                        'wholesale_price' => $sale,
                        'dealer_price' => $sale,
                        'expire_date' => !empty($assoc['expire_date']) ? $assoc['expire_date'] : null,
                    ]);
                }
                $created++;
            }
        });

        return response()->json([
            'message' => __("Imported {$created} product(s) successfully."),
            'imported' => $created,
        ]);
    }

    public function bulkUploadParties(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        $businessId = $request->user()->business_id;
        $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);

        if (count($rows) < 2) {
            return response()->json(['message' => __('Spreadsheet has no data rows.')], 422);
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        $created = 0;

        DB::transaction(function () use ($rows, $headers, $businessId, &$created) {
            foreach (array_slice($rows, 1) as $row) {
                $assoc = [];
                foreach ($headers as $idx => $key) {
                    if ($key !== '') {
                        $assoc[$key] = $row[$idx] ?? null;
                    }
                }
                $name = trim((string) ($assoc['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $rawType = trim((string) ($assoc['type'] ?? 'Retailer'));
                $type = in_array($rawType, ['Retailer', 'Dealer', 'Wholesaler', 'Supplier'], true) ? $rawType : 'Retailer';
                $due = (float) ($assoc['due'] ?? 0);

                Party::create([
                    'business_id' => $businessId,
                    'name' => $name,
                    'type' => $type,
                    'phone' => trim((string) ($assoc['phone'] ?? '')) ?: null,
                    'email' => trim((string) ($assoc['email'] ?? '')) ?: null,
                    'address' => trim((string) ($assoc['address'] ?? '')) ?: null,
                    'due' => $due,
                    'opening_balance' => $due,
                ]);
                $created++;
            }
        });

        return response()->json([
            'message' => __("Imported {$created} party record(s) successfully."),
            'imported' => $created,
        ]);
    }

    private function resolveAttr(string $type): array
    {
        abort_unless(isset(self::ATTRIBUTE_MODELS[$type]), 404, 'Unknown catalog attribute type.');
        return self::ATTRIBUTE_MODELS[$type];
    }

    private function paginated($paginator): JsonResponse
    {
        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
