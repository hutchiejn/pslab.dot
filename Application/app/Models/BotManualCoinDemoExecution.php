<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BotManualCoinDemoExecution extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['submitted_at' => 'immutable_datetime', 'reconciled_at' => 'immutable_datetime', 'wire_claimed_at' => 'immutable_datetime',
        'requested_quantity' => 'decimal:8', 'prior_quantity' => 'decimal:8', 'prior_entry' => 'decimal:8',
        'accounted_quantity' => 'decimal:8', 'contract_value' => 'decimal:8', 'post_quantity' => 'decimal:8'];

    public static function credentialDigest(ExchangeApiKey $account): string
    {
        return hash_hmac('sha256', json_encode([$account->id, $account->exchange_id, $account->user_id,
            $account->exchange?->driverKey(), $account->key, $account->secret, $account->passphrase], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }
}
