<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyToolUsage extends Model
{
    protected $table = 'daily_tool_usage';

    protected $fillable = [
        'usage_date',
        'tool_name',
        'identifier_type',
        'identifier_value',
        'usage_count',
        'is_subscribed',
    ];

    protected $casts = [
        'usage_date' => 'date',
        'usage_count' => 'integer',
        'is_subscribed' => 'boolean',
    ];
}
