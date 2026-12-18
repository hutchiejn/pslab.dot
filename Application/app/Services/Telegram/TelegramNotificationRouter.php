<?php

namespace App\Services\Telegram;

use App\Jobs\SendTelegramNotification;
use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\TelegramConnection;
use Illuminate\Contracts\Bus\Dispatcher;

class TelegramNotificationRouter
{
    private const ACTIVITY_TYPES = [
        'open_success' => 'position_opened',
        'reversal_open_success' => 'position_opened',
        'scale_in_success' => 'position_scaled',
        'alert_failed' => 'tradingview_signal_failed',
        'alert_ignored' => 'tradingview_signal_ignored',
        'bot_paused' => 'bot_paused',
        'bot_resumed' => 'bot_resumed',
        'add_margin_success' => 'margin_added',
        'open_failed' => 'execution_failed',
        'reversal_open_failed' => 'execution_failed',
        'close_failed' => 'execution_failed',
        'manual_close_failed' => 'execution_failed',
        'add_margin_failed' => 'execution_failed',
        'scale_in_failed' => 'execution_failed',
        'scale_in_protection_degraded' => 'execution_failed',
        'add_margin_unsupported' => 'execution_failed',
        'add_margin_limit_exceeded' => 'execution_failed',
        'close_profit_sync_failed' => 'close_sync_failed',
        'close_profit_sync_recovered' => 'close_sync_recovered',
        'scheduled_open_cancelled' => 'scheduled_action_cancelled',
        'scheduled_close_cancelled' => 'scheduled_action_cancelled',
        'scheduled_open_failed' => 'scheduled_action_failed',
        'scheduled_close_failed' => 'scheduled_action_failed',
        'scheduled_open_skipped' => 'scheduled_action_skipped',
        'scheduled_close_skipped' => 'scheduled_action_skipped',
        'bot_configuration_changed' => 'configuration_changed',
        'sl_tp_configuration_changed' => 'configuration_changed',
        'bot_activation_failed' => 'activation_failed',
        'activation_sync_awaiting_flat' => 'reconciliation_warning',
        'position_reconciliation_warning' => 'reconciliation_warning',
        'copy_started' => 'copy_status',
        'copy_paused' => 'copy_status',
        'children_paused' => 'copy_status',
        'children_resumed' => 'copy_status',
        'copy_open_failed' => 'copy_failed',
        'copy_open_skipped_insufficient_balance' => 'copy_skipped',
        'copy_open_skipped_missed_entry' => 'copy_skipped',
        'copy_open_error' => 'copy_failed',
        'copy_open_ignored' => 'copy_skipped',
        'copy_close_failed' => 'copy_failed',
        'copy_close_error' => 'copy_failed',
        'copy_close_ignored' => 'copy_skipped',
        'copy_reverse_failed' => 'copy_failed',
        'copy_reverse_skipped_insufficient_balance' => 'copy_skipped',
        'copy_reverse_skipped_missed_entry' => 'copy_skipped',
        'copy_reverse_error' => 'copy_failed',
        'copy_reverse_ignored' => 'copy_skipped',
        'copy_add_margin_failed' => 'copy_failed',
        'copy_add_margin_skipped_insufficient_balance' => 'copy_skipped',
        'copy_add_margin_skipped_missed_entry' => 'copy_skipped',
        'copy_add_margin_error' => 'copy_failed',
        'copy_add_margin_ignored' => 'copy_skipped',
        'copy_scale_in_failed' => 'copy_failed',
        'copy_scale_in_skipped_insufficient_balance' => 'copy_skipped',
        'copy_scale_in_skipped_missed_entry' => 'copy_skipped',
        'copy_scale_in_error' => 'copy_failed',
        'copy_scale_in_ignored' => 'copy_skipped',
        'copy_child_open_failed' => 'copy_failed',
        'copy_child_open_skipped_insufficient_balance' => 'copy_skipped',
        'copy_child_open_skipped_missed_entry' => 'copy_skipped',
        'copy_child_open_error' => 'copy_failed',
        'copy_child_open_ignored' => 'copy_skipped',
        'copy_child_close_failed' => 'copy_failed',
        'copy_child_close_error' => 'copy_failed',
        'copy_child_close_ignored' => 'copy_skipped',
        'copy_child_reverse_failed' => 'copy_failed',
        'copy_child_reverse_skipped_insufficient_balance' => 'copy_skipped',
        'copy_child_reverse_skipped_missed_entry' => 'copy_skipped',
        'copy_child_reverse_error' => 'copy_failed',
        'copy_child_reverse_ignored' => 'copy_skipped',
        'copy_child_add_margin_failed' => 'copy_failed',
        'copy_child_add_margin_skipped_insufficient_balance' => 'copy_skipped',
        'copy_child_add_margin_skipped_missed_entry' => 'copy_skipped',
        'copy_child_add_margin_error' => 'copy_failed',
        'copy_child_add_margin_ignored' => 'copy_skipped',
        'copy_child_scale_in_failed' => 'copy_failed',
        'copy_child_scale_in_skipped_insufficient_balance' => 'copy_skipped',
        'copy_child_scale_in_skipped_missed_entry' => 'copy_skipped',
        'copy_child_scale_in_error' => 'copy_failed',
        'copy_child_scale_in_ignored' => 'copy_skipped',
    ];

    private const TYPE_CATEGORIES = [
        'position_opened' => TelegramNotificationPreferences::POSITION_OPENED,
        'position_scaled' => TelegramNotificationPreferences::POSITION_OPENED,
        'tradingview_signal_failed' => TelegramNotificationPreferences::TRADINGVIEW_SIGNALS,
        'tradingview_signal_ignored' => TelegramNotificationPreferences::TRADINGVIEW_SIGNALS,
        'bot_paused' => TelegramNotificationPreferences::BOT_STATUS,
        'bot_resumed' => TelegramNotificationPreferences::BOT_STATUS,
        'margin_added' => TelegramNotificationPreferences::MARGIN_ADDED,
        'execution_failed' => TelegramNotificationPreferences::EXECUTION_FAILURES,
        'close_sync_failed' => TelegramNotificationPreferences::EXECUTION_FAILURES,
        'close_sync_recovered' => TelegramNotificationPreferences::EXECUTION_FAILURES,
        'scheduled_action_cancelled' => TelegramNotificationPreferences::SCHEDULED_ACTIONS,
        'scheduled_action_failed' => TelegramNotificationPreferences::SCHEDULED_ACTIONS,
        'scheduled_action_skipped' => TelegramNotificationPreferences::SCHEDULED_ACTIONS,
        'configuration_changed' => TelegramNotificationPreferences::CONFIGURATION_CHANGES,
        'activation_failed' => TelegramNotificationPreferences::EXECUTION_FAILURES,
        'reconciliation_warning' => TelegramNotificationPreferences::EXECUTION_FAILURES,
        'copy_status' => TelegramNotificationPreferences::COPY_TRADING,
        'copy_failed' => TelegramNotificationPreferences::COPY_TRADING,
        'copy_skipped' => TelegramNotificationPreferences::COPY_TRADING,
    ];

    public function __construct(
        private Dispatcher $bus,
        private TelegramNotificationPreferences $preferences,
        private TelegramConfigurationService $configuration
    ) {
    }

    public function routeActivity(int $activityId): bool
    {
        $activity = BotHistory::query()
            ->select(['id', 'bot_id', 'name', 'description'])
            ->find($activityId);
        $type = $activity ? $this->notificationTypeForActivity($activity) : null;

        if (!$activity || $type === null) {
            return false;
        }

        $userId = Bot::query()->whereKey($activity->bot_id)->value('user_id');

        return $userId
            ? $this->queue(
                SendTelegramNotification::KIND_ACTIVITY,
                $activity->id,
                (int) $userId,
                $this->notificationCategoryForType($type)
            )
            : false;
    }

    public function routeFinalizedClose(int $positionId): bool
    {
        $position = BotPosition::query()->select(['id', 'bot_id', 'closing_data'])->find($positionId);
        $userId = $position
            ? Bot::query()->whereKey($position->bot_id)->value('user_id')
            : null;

        return $userId
            ? $this->queue(
                SendTelegramNotification::KIND_FINALIZED_CLOSE,
                $position->id,
                (int) $userId,
                $this->notificationCategoryForFinalizedClose($position)
            )
            : false;
    }

    public function routeTest(int $userId): bool
    {
        return $this->queue(SendTelegramNotification::KIND_TEST, $userId, $userId, null);
    }

    public function notificationTypeForActivityName(string $name): ?string
    {
        return self::ACTIVITY_TYPES[$name] ?? null;
    }

    public function notificationTypeForActivity(BotHistory $activity): ?string
    {
        $type = $this->notificationTypeForActivityName((string) $activity->name);

        if ($type !== 'execution_failed') {
            return $type;
        }

        $source = BotHistory::sourceFromDescription($activity->description);

        return in_array($source, [
            BotHistory::SOURCE_TRADINGVIEW,
            BotHistory::SOURCE_SCHEDULED_ACTION,
            BotHistory::SOURCE_COPY_TRADING,
        ], true) ? null : $type;
    }

    public function notificationCategoryForType(string $type): ?string
    {
        return self::TYPE_CATEGORIES[$type] ?? null;
    }

    public function notificationCategoryForFinalizedClose(BotPosition $position): string
    {
        return in_array((string) data_get($position->closing_data, 'close_reason'), [
            'stop_loss',
            'take_profit',
        ], true)
            ? TelegramNotificationPreferences::STOP_LOSS_TAKE_PROFIT
            : TelegramNotificationPreferences::POSITION_CLOSED;
    }

    public function allowsConnection(TelegramConnection $connection, ?string $category): bool
    {
        return $this->preferences->allows($connection, $category);
    }

    private function queue(string $kind, int $recordId, int $userId, ?string $category): bool
    {
        $connection = $this->activeConnection($userId);

        if (!$this->isEnabled()
            || !$connection
            || !$this->allowsConnection($connection, $category)) {
            return false;
        }

        $this->bus->dispatch(new SendTelegramNotification($kind, $recordId));

        return true;
    }

    public function isEnabled(): bool
    {
        return $this->configuration->enabled();
    }

    private function activeConnection(int $userId): ?TelegramConnection
    {
        return TelegramConnection::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->whereNotNull('telegram_chat_id')
            ->first();
    }
}
