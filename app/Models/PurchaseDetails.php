<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseDetails extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'stock_id',
        'purchase_id',
        'product_id',
        'purchase_without_tax',
        'purchase_with_tax',
        'profit_percent',
        'sales_price',
        'wholesale_price',
        'dealer_price',
        'quantities',
        'free_qty',
        'scheme_discount_pct',
        'effective_landed_cost',
        'batch_no',
        'mfg_date',
        'expire_date',
    ];

    protected $casts = [
        'quantities' => 'float',
        'free_qty' => 'float',
        'scheme_discount_pct' => 'float',
        'effective_landed_cost' => 'float',
    ];

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    public function product() : BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function purchase() : BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'purchase_id');
    }
}
