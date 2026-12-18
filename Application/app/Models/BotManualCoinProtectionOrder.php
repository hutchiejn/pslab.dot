<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BotManualCoinProtectionOrder extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['cancel_claimed_at' => 'immutable_datetime', 'execution_order_ids' => 'array'];
}
