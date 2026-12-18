<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;

class BotConfigurationHistoryService
{
    private const BOT_FIELDS = [
        'exchange_api_key_id' => 'Exchange account',
        'name' => 'Bot name',
        'description' => 'Description',
        'bot_type' => 'Bot strategy',
        'investment_type' => 'Investment mode',
        'compounding_percentage' => 'Compounding percentage',
        'order_size' => 'Order size',
        'leverage' => 'Leverage',
        'margin_mode' => 'Margin mode',
        'scale_in_enabled' => 'Scale-In status',
        'scale_in_mode' => 'Scale-In mode',
        'scale_in_value' => 'Scale-In size',
        'max_scale_ins' => 'Maximum Scale-Ins',
        'max_position_margin' => 'Maximum position margin',
        'scale_in_min_distance_percent' => 'Minimum Scale-In distance',
        'scale_in_cooldown_minutes' => 'Scale-In cooldown',
        'is_live' => 'Execution mode',
    ];

    private const SL_TP_FIELDS = [
        'sl_tp_active' => 'SL/TP status',
        'stop_loss_type' => 'Stop Loss type',
        'stop_loss_value' => 'Stop Loss value',
        'take_profit_type' => 'Take Profit type',
        'take_profit_value' => 'Take Profit value',
    ];

    public function captureBot(Bot $bot): array
    {
        return $bot->only(array_keys(self::BOT_FIELDS));
    }

    public function captureSlTp(Bot $bot): array
    {
        return $bot->only(array_keys(self::SL_TP_FIELDS));
    }

    public function recordBotChanges(Bot $bot, array $before): ?BotHistory
    {
        return $this->record(
            $bot,
            'bot_configuration_changed',
            'Changed bot settings: ',
            self::BOT_FIELDS,
            $before
        );
    }

    public function recordSlTpChanges(Bot $bot, array $before): ?BotHistory
    {
        return $this->record(
            $bot,
            'sl_tp_configuration_changed',
            'Changed SL/TP settings: ',
            self::SL_TP_FIELDS,
            $before
        );
    }

    public static function safeLabelsForHistory(BotHistory $history): array
    {
        $fields = match ((string) $history->name) {
            'bot_configuration_changed' => self::BOT_FIELDS,
            'sl_tp_configuration_changed' => self::SL_TP_FIELDS,
            default => [],
        };

        if ($fields === []) {
            return [];
        }

        preg_match('/:\s*([a-z0-9_, ]+)\.$/D', (string) $history->description, $matches);
        $keys = array_filter(array_map('trim', explode(',', $matches[1] ?? '')));

        return array_values(array_intersect_key($fields, array_flip($keys)));
    }

    public static function slTpSnapshot(Bot $bot): array
    {
        return [
            'sl_tp_active' => (bool) $bot->sl_tp_active,
            'stop_loss_type' => filled($bot->stop_loss_type) ? (string) $bot->stop_loss_type : null,
            'stop_loss_value' => is_null($bot->stop_loss_value) ? null : (float) $bot->stop_loss_value,
            'take_profit_type' => filled($bot->take_profit_type) ? (string) $bot->take_profit_type : null,
            'take_profit_value' => is_null($bot->take_profit_value) ? null : (float) $bot->take_profit_value,
        ];
    }

    private function record(
        Bot $bot,
        string $name,
        string $descriptionPrefix,
        array $fields,
        array $before
    ): ?BotHistory {
        $changed = [];

        foreach (array_keys($fields) as $field) {
            if ($this->comparable($before[$field] ?? null) !== $this->comparable($bot->getAttribute($field))) {
                $changed[] = $field;
            }
        }

        if ($changed === []) {
            return null;
        }

        return BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => null,
            'bot_webhook_event_id' => null,
            'type' => 'status',
            'name' => $name,
            'description' => $descriptionPrefix . implode(', ', $changed) . '.',
            'configuration_snapshot' => $name === 'sl_tp_configuration_changed'
                ? self::slTpSnapshot($bot)
                : null,
            'pnl' => 0,
        ]);
    }

    private function comparable($value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_numeric($value)) {
            $normalized = rtrim(rtrim(number_format((float) $value, 8, '.', ''), '0'), '.');

            return $normalized === '' || $normalized === '-' ? '0' : $normalized;
        }

        return trim((string) $value);
    }
}
