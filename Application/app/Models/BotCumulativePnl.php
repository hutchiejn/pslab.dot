<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotCumulativePnl extends Model
{
    protected $fillable = [
        'bot_id',
        'net_pnl',
        'net_pnl_percentage',
        'total_cumulative_pnl',
        'total_cumulative_pnl_percentage',
    ];

    protected $casts = [
        'net_pnl' => 'decimal:8',
        'net_pnl_percentage' => 'decimal:4',
        'total_cumulative_pnl' => 'decimal:8',
        'total_cumulative_pnl_percentage' => 'decimal:4',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }
}
