<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicBotSyntheticCopier extends Model
{
    protected $fillable = [
        'bot_id',
        'exchange_id',
        'first_name',
        'email',
        'initial_margin',
        'leverage',
        'start_source_trade_number',
        'started_at',
    ];

    protected $casts = [
        'initial_margin' => 'decimal:8',
        'leverage' => 'integer',
        'started_at' => 'datetime',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function exchange(): BelongsTo
    {
        return $this->belongsTo(Exchange::class);
    }
}
