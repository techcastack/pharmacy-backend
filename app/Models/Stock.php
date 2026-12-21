<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'business_id',
        'product_id',
        'productStock',
        'batch_no',
        'mfg_date',
        'expire_date',
        'purchase_without_tax',
        'purchase_with_tax',
        'profit_percent',
        'sales_price',
        'wholesale_price',
        'dealer_price',
    ];

    protected $casts = [
        'productStock' => 'float',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
