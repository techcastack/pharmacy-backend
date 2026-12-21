<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HmsLabTest extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'code',
        'category',
        'sample_type',
        'price',
        'normal_range',
        'unit',
        'status',
    ];

    protected $casts = [
        'price' => 'float',
        'status' => 'boolean',
    ];
}
