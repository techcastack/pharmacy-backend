<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HmsInsuranceProvider extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'tpa_code',
        'contact_person',
        'phone',
        'email',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];
}
