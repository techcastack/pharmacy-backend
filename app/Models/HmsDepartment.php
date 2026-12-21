<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HmsDepartment extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'code',
        'floor_room',
        'description',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    public function doctors(): HasMany
    {
        return $this->hasMany(HmsDoctor::class, 'department_id');
    }
}
