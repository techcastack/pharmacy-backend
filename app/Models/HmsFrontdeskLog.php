<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsFrontdeskLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'log_type',
        'name',
        'phone',
        'assigned_to',
        'subject',
        'notes',
        'priority',
        'status',
        'logged_by',
        'resolved_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }
}
