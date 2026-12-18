<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotInitialMarginHistory extends Model
{
    protected $fillable = [
        'bot_id',
        'amount',
    ];

    protected $casts = [
        'amount' => 'decimal:8',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }
}
