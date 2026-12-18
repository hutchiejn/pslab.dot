<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBotDashboardMetric extends Model
{
    protected $fillable = [
        'user_id',
        'total_bots',
        'active_bots',
        'total_trades',
        'total_wins',
        'total_losses',
        'cumulative_pnl',
        'win_rate',
        'chart_data',
        'calculated_at',
    ];

    protected $casts = [
        'total_bots' => 'integer',
        'active_bots' => 'integer',
        'total_trades' => 'integer',
        'total_wins' => 'integer',
        'total_losses' => 'integer',
        'cumulative_pnl' => 'decimal:8',
        'win_rate' => 'decimal:4',
        'chart_data' => 'array',
        'calculated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}