<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsPrescriptionItem extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'prescription_id',
        'product_id',
        'medicine_name',
        'dosage',
        'duration',
        'qty',
        'instructions',
    ];

    protected $casts = [
        'qty' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
