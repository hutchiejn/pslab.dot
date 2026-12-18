<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotImportedTrade extends Model
{
    public const SOURCE_TRADINGVIEW = 'tradingview_import';

    protected $fillable = [
        'bot_id',
        'source',
        'source_trade_number',
        'direction',
        'entry_at',
        'exit_at',
        'entry_signal',
        'exit_signal',
        'entry_price',
        'exit_price',
        'position_size_qty',
        'position_size_value',
        'net_pnl_usdt',
        'net_pnl_percent',
        'source_file_name',
        'source_file_hash',
        'source_symbol',
        'imported_by_admin_id',
    ];

    protected $casts = [
        'entry_at' => 'datetime',
        'exit_at' => 'datetime',
        'entry_price' => 'decimal:8',
        'exit_price' => 'decimal:8',
        'position_size_qty' => 'decimal:8',
        'position_size_value' => 'decimal:8',
        'net_pnl_usdt' => 'decimal:8',
        'net_pnl_percent' => 'decimal:8',
    ];

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function importedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'imported_by_admin_id');
    }
}