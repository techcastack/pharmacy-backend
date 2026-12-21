<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'productName',
        'composition_salt',
        'business_id',
        'category_id',
        'unit_id',
        'type_id',
        'manufacturer_id',
        'box_size_id',
        'purchase_without_tax',
        'purchase_with_tax',
        'profit_percent',
        'sales_price',
        'alert_qty',
        'wholesale_price',
        'productCode',
        'hsn_code',
        'drug_schedule',
        'rack_location',
        'pack_size',
        'loose_unit_name',
        'allow_loose_sale',
        'images',
        'meta',
        'tax_id',
        'tax_type',
    ];

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class)->where('productStock', '>', 0);
    }

    public function all_stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function expiring_item()
    {
        return $this->hasOne(Stock::class, 'product_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function manufacterer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class, 'manufacturer_id');
    }

    public function medicine_type(): BelongsTo
    {
        return $this->belongsTo(MedicineType::class, 'type_id');
    }

    public function box_size(): BelongsTo
    {
        return $this->belongsTo(BoxSize::class);
    }

    public function scopeNonExpired($query)
    {
        return $query->whereHas('stocks', function ($q) {
            $q->where(function ($sub) {
                $sub->whereDate('expire_date', '>=', date('Y-m-d'))
                    ->orWhereNull('expire_date');
            })->where('productStock', '>', 0);
        })->with(['stocks' => function ($q) {
            $q->where(function ($sub) {
                $sub->whereDate('expire_date', '>=', date('Y-m-d'))
                    ->orWhereNull('expire_date');
            })->where('productStock', '>', 0)
              ->orderByRaw('expire_date IS NULL, expire_date ASC, id ASC');
        }]);
    }

    protected $casts = [
        'meta' => 'json',
        'images' => 'json',
        'pack_size' => 'integer',
        'allow_loose_sale' => 'boolean',
    ];
}
