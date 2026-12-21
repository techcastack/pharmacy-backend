<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsWardIndentItem extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'indent_id',
        'product_id',
        'medicine_name',
        'requested_qty',
        'issued_qty',
        'returned_qty',
        'stock_id',
        'batch_no',
        'unit_price',
    ];

    protected $casts = [
        'requested_qty' => 'float',
        'issued_qty' => 'float',
        'returned_qty' => 'float',
        'unit_price' => 'float',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class, 'stock_id');
    }
}
