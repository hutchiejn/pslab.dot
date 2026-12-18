<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotPositionPnl extends Model
{
    protected $fillable = [
        'bot_id',
        'bot_position_id',
        'amount',
    ];

    protected $casts = [
        'amount' => 'decimal:8',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(BotPosition::class, 'bot_position_id');
    }
}
