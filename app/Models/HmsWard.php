<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HmsWard extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'ward_type',
        'floor',
        'daily_rate',
        'status',
    ];

    protected $casts = [
        'daily_rate' => 'float',
        'status' => 'boolean',
    ];

    public function beds(): HasMany
    {
        return $this->hasMany(HmsBed::class, 'ward_id')->orderBy('bed_no');
    }
}
