<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotLeverageHistory extends Model
{
    protected $fillable = [
        'bot_id',
        'leverage',
    ];

    protected $casts = [
        'leverage' => 'integer',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }
}
