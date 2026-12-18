<?php

namespace App\Services\Telegram;

use App\Models\TelegramConnection;

class TelegramNotificationPreferences
{
    public const POSITION_OPENED = 'position_opened';
    public const POSITION_CLOSED = 'position_closed';
    public const STOP_LOSS_TAKE_PROFIT = 'stop_loss_take_profit';
    public const TRADINGVIEW_SIGNALS = 'tradingview_signals';
    public const SCHEDULED_ACTIONS = 'scheduled_actions';
    public const EXECUTION_FAILURES = 'execution_failures';
    public const BOT_STATUS = 'bot_status';
    public const CONFIGURATION_CHANGES = 'configuration_changes';
    public const COPY_TRADING = 'copy_trading';
    public const MARGIN_ADDED = 'margin_added';

    private const LABELS = [
        self::POSITION_OPENED => 'Position Opened',
        self::POSITION_CLOSED => 'Position Closed',
        self::STOP_LOSS_TAKE_PROFIT => 'Stop Loss / Take Profit',
        self::TRADINGVIEW_SIGNALS => 'TradingView Signals',
        self::SCHEDULED_ACTIONS => 'Scheduled Actions',
        self::EXECUTION_FAILURES => 'Errors / execution failures',
        self::BOT_STATUS => 'Bot Pause / Resume',
        self::CONFIGURATION_CHANGES => 'Configuration Changes',
        self::COPY_TRADING => 'Copy Trading',
        self::MARGIN_ADDED => 'Add Margin',
    ];

    public function labels(): array
    {
        return self::LABELS;
    }

    public function keys(): array
    {
        return array_keys(self::LABELS);
    }

    public function resolved(?array $preferences): array
    {
        $preferences ??= [];
        $resolved = [];

        foreach ($this->keys() as $key) {
            $resolved[$key] = !array_key_exists($key, $preferences)
                || filter_var($preferences[$key], FILTER_VALIDATE_BOOL);
        }

        return $resolved;
    }

    public function allows(TelegramConnection $connection, ?string $category = null): bool
    {
        if (!$connection->is_active
            || !$connection->notifications_enabled
            || !$connection->telegram_chat_id) {
            return false;
        }

        if ($category === null) {
            return true;
        }

        return (bool) ($this->resolved($connection->preferences)[$category] ?? false);
    }
}
