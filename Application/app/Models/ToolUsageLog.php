<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolUsageLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tool_name',
        'action',
        'user_id',
        'fingerprint_hash',
        'ip_address',
        'user_agent',
        'request_data',
        'is_subscribed',
        'created_at',
    ];

    protected $casts = [
        'request_data' => 'array',
        'is_subscribed' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
