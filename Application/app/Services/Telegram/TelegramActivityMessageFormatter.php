<?php

namespace App\Services\Telegram;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\User;
use App\Services\TradingBots\BotActivityDetailService;
use App\Services\TradingBots\BotConfigurationHistoryService;
use App\Services\UserTimezoneService;
use Carbon\Carbon;
use DateTimeInterface;

class TelegramActivityMessageFormatter
{
    private const MAX_MESSAGE_BYTES = 4096;

    public function __construct(
        private UserTimezoneService $timezones,
        private BotActivityDetailService $activityDetails
    ) {
    }

    public function formatActivity(BotHistory $activity, string $type): ?string
    {
        $bot = $activity->bot;

        if (!$bot) {
            return null;
        }

        $target = $activity->executionTarget ?? $activity->position?->executionTarget;
        if ($target) {
            $bot = $bot->forExecutionTarget($target);
        }

        return match ($type) {
            'position_opened' => $this->formatOpenedPosition($activity, $bot),
            'position_scaled' => $this->formatScaledPosition($activity, $bot),
            'tradingview_signal_failed' => $this->tradingViewFailureActivity($activity, $bot),
            'tradingview_signal_ignored' => $this->simpleActivity(
                '⚠️ TRADINGVIEW SIGNAL IGNORED',
                $activity,
                $bot,
                ['Status: Ignored']
            ),
            'bot_paused' => $this->simpleActivity('⏸️ BOT PAUSED', $activity, $bot),
            'bot_resumed' => $this->simpleActivity('▶️ BOT RESUMED', $activity, $bot),
            'margin_added' => $this->marginAddedActivity($activity, $bot),
            'execution_failed' => $this->executionFailureActivity($activity, $bot),
            'close_sync_failed' => $this->simpleActivity(
                '⚠️ CLOSE PROFIT SYNC FAILED',
                $activity,
                $bot,
                ['Status: Tradeless will retry the final close reconciliation.']
            ),
            'close_sync_recovered' => $this->simpleActivity(
                '✅ CLOSE PROFIT SYNC RECOVERED',
                $activity,
                $bot,
                ['Status: Final close reconciliation recovered.']
            ),
            'scheduled_action_cancelled' => $this->scheduledActivity('SCHEDULED ACTION CANCELLED', $activity, $bot),
            'scheduled_action_failed' => $this->scheduledActivity('SCHEDULED ACTION FAILED', $activity, $bot),
            'scheduled_action_skipped' => $this->scheduledActivity('SCHEDULED ACTION SKIPPED', $activity, $bot),
            'configuration_changed' => $this->configurationActivity($activity, $bot),
            'activation_failed' => $this->simpleActivity(
                'BOT ACTIVATION FAILED',
                $activity,
                $bot,
                ['Reason: Bot activation requirements were not met.']
            ),
            'reconciliation_warning' => $this->simpleActivity(
                'POSITION RECONCILIATION WARNING',
                $activity,
                $bot,
                ['Status: Exchange and local position state required safe reconciliation.']
            ),
            'copy_status' => $this->copyStatusActivity($activity, $bot),
            'copy_failed' => $this->simpleActivity(
                '⚠️ COPY TRADING ACTION FAILED',
                $activity,
                $bot,
                ['Action: ' . $this->failureAction((string) $activity->name)]
            ),
            'copy_skipped' => $this->copySkippedActivity($activity, $bot),
            default => null,
        };
    }

    public function formatFinalizedClose(BotPosition $position): string
    {
        $bot = $position->bot;
        if ($position->executionTarget) {
            $bot = $bot->forExecutionTarget($position->executionTarget);
        }

        $pnl = (float) $position->pnl;
        $reason = $this->closeReason($position);
        $title = match ($reason) {
            'Take Profit' => '🟢 TAKE PROFIT EXECUTED',
            'Stop Loss' => '🔴 STOP LOSS EXECUTED',
            'Manual close' => $pnl >= 0 ? '🟢 POSITION CLOSED MANUALLY' : '🔴 POSITION CLOSED MANUALLY',
            default => $pnl >= 0 ? '🟢 POSITION CLOSED' : '🔴 POSITION CLOSED',
        };

        $lines = [$title, ''];
        $lines = array_merge($lines, $this->botLines($bot));
        $lines[] = 'Position: ' . $this->positionSide($position);
        $lines[] = 'Entry: ' . $this->number((float) $position->price_entry);
        $lines[] = 'Exit: ' . $this->number((float) $position->price_exit);
        $lines[] = 'Size: ' . $this->size($position, $bot);

        if (!$this->isSpot($bot)) {
            $lines[] = 'Leverage: ' . max(1, (int) $bot->leverage) . '×';
        }

        $lines[] = 'PnL: ' . ($pnl >= 0 ? '+' : '') . $this->money($pnl) . ' USDT';
        $lines[] = 'Source: ' . $this->closeSource($position);
        $lines[] = 'Close reason: ' . $reason;
        $lines[] = 'Time: ' . $this->timestamp($position->close_synced_at ?? $position->updated_at, $bot->user);

        return $this->finish($lines);
    }

    public function formatTest(User $user): string
    {
        return $this->finish([
            '✅ TELEGRAM NOTIFICATIONS CONNECTED',
            '',
            'Tradeless can deliver queued bot activity notifications to this chat.',
            'Time: ' . $this->timestamp(now(), $user),
        ]);
    }

    private function formatOpenedPosition(BotHistory $activity, Bot $bot): ?string
    {
        $position = $activity->position;

        if (!$position) {
            return null;
        }

        $lines = ['🟢 POSITION OPENED', ''];
        $lines = array_merge($lines, $this->botLines($bot));
        $lines[] = 'Side: ' . $this->positionSide($position);
        $lines[] = 'Entry: ' . $this->number((float) $position->price_entry);
        $lines[] = 'Size: ' . $this->size($position, $bot);

        if (!$this->isSpot($bot)) {
            $lines[] = 'Leverage: ' . max(1, (int) $bot->leverage) . '×';
        }

        $lines[] = 'Source: ' . $this->activitySource($activity);
        $lines[] = 'Time: ' . $this->timestamp($activity->created_at, $bot->user);

        return $this->finish($lines);
    }

    private function formatScaledPosition(BotHistory $activity, Bot $bot): ?string
    {
        $position = $activity->position;

        if (!$position) {
            return null;
        }

        $lines = ['➕ POSITION SCALED IN', ''];
        $lines = array_merge($lines, $this->botLines($bot));
        $lines[] = 'Side: ' . $this->positionSide($position);

        if ($activity->amount !== null) {
            $lines[] = 'Added Margin: ' . $this->money((float) $activity->amount) . ' USDT';
        }

        if ($activity->margin_after !== null) {
            $lines[] = 'Total Margin: ' . $this->money((float) $activity->margin_after) . ' USDT';
        }

        $lines[] = 'Average Entry: ' . $this->number((float) $position->price_entry);
        $lines[] = 'New Size: ' . $this->size($position, $bot);
        $lines[] = 'Leverage: ' . max(1, (int) $bot->leverage) . '×';
        $lines[] = 'Source: ' . $this->activitySource($activity);
        $lines[] = 'Time: ' . $this->timestamp($activity->created_at, $bot->user);

        return $this->finish($lines);
    }

    private function copySkippedActivity(BotHistory $activity, Bot $bot): string
    {
        $name = (string) $activity->name;
        $extra = ['Action: ' . $this->failureAction($name)];
        if (str_contains($name, 'skipped_insufficient_balance')) {
            $extra[] = 'Reason: Insufficient available balance or margin.';
            $extra[] = 'Next step: Check funds before the next copied signal.';
            $extra[] = 'This skipped order will not replay automatically after a deposit.';
        } elseif (str_contains($name, 'skipped_missed_entry')) {
            $extra[] = 'Reason: The original copied entry was missed; a later Scale-In will not open a late position.';
        }

        return $this->simpleActivity('⚠️ COPY TRADING ACTION SKIPPED', $activity, $bot, $extra);
    }

    private function simpleActivity(string $title, BotHistory $activity, Bot $bot, array $extra = []): string
    {
        $lines = array_merge([$title, ''], $this->botLines($bot), $extra);
        $lines[] = 'Time: ' . $this->timestamp($activity->created_at, $bot->user);

        return $this->finish($lines);
    }

    private function tradingViewFailureActivity(BotHistory $activity, Bot $bot): string
    {
        $extra = ['Status: Rejected or failed'];
        $reason = data_get($this->activityDetails->detailsFor($activity), 'message');

        if (is_string($reason) && trim($reason) !== '') {
            $extra[] = 'Reason: ' . trim($reason);
        }

        return $this->simpleActivity('⚠️ TRADINGVIEW SIGNAL FAILED', $activity, $bot, $extra);
    }

    private function executionFailureActivity(BotHistory $activity, Bot $bot): string
    {
        $extra = ['Action: ' . $this->failureAction((string) $activity->name)];
        $reason = $this->activityDetails->redactedActivityDescription($activity);

        if ($reason !== null && $reason !== '') {
            $extra[] = 'Reason: ' . $reason;
        }

        return $this->simpleActivity('⚠️ BOT EXECUTION FAILED', $activity, $bot, $extra);
    }

    private function marginAddedActivity(BotHistory $activity, Bot $bot): string
    {
        $extra = [];

        if ($activity->amount !== null) {
            $extra[] = 'Amount: ' . $this->money((float) $activity->amount) . ' USDT';
        }

        if ($activity->margin_after !== null) {
            $extra[] = 'Total Margin: ' . $this->money((float) $activity->margin_after) . ' USDT';

            if ($activity->pnl !== null) {
                $pnl = (float) $activity->pnl;
                $extra[] = 'Current Profit: ' . ($pnl > 0 ? '+' : '') . $this->money($pnl) . ' USDT';
            }
        }

        return $this->simpleActivity('➕ MARGIN ADDED', $activity, $bot, $extra);
    }

    private function scheduledActivity(string $title, BotHistory $activity, Bot $bot): string
    {
        return $this->simpleActivity($title, $activity, $bot, [
            'Action: ' . (str_contains((string) $activity->name, 'scheduled_close_')
                ? 'Close position'
                : 'Open position'),
        ]);
    }

    private function configurationActivity(BotHistory $activity, Bot $bot): string
    {
        $labels = BotConfigurationHistoryService::safeLabelsForHistory($activity);
        $title = $activity->name === 'sl_tp_configuration_changed'
            ? 'SL/TP CONFIGURATION UPDATED'
            : 'BOT CONFIGURATION UPDATED';

        return $this->simpleActivity($title, $activity, $bot, [
            'Changed: ' . ($labels !== [] ? implode(', ', $labels) : 'Settings'),
        ]);
    }

    private function copyStatusActivity(BotHistory $activity, Bot $bot): string
    {
        $title = match ((string) $activity->name) {
            'copy_started' => 'COPY TRADING STARTED',
            'copy_paused', 'children_paused' => 'COPY TRADING PAUSED',
            'children_resumed' => 'COPY TRADING RESUMED',
            default => 'COPY TRADING UPDATED',
        };

        return $this->simpleActivity($title, $activity, $bot);
    }

    private function botLines(Bot $bot): array
    {
        $exchange = $bot->exchangeApiKey?->exchange;
        $exchangeLabel = $exchange?->displayLabel() ?: 'Exchange';

        return [
            'Bot: ' . $this->safe($bot->name),
            'Exchange: ' . $this->safe($exchangeLabel),
            'Market type: ' . ($this->isSpot($bot) ? 'Spot' : 'Futures'),
            'Symbol: ' . $this->safe(strtoupper((string) $bot->symbol)),
        ];
    }

    private function positionSide(BotPosition $position): string
    {
        $type = strtolower(trim((string) $position->type));

        if (in_array($type, ['long', 'short'], true)) {
            return strtoupper($type);
        }

        return strtolower((string) $position->side) === 'sell' ? 'SHORT' : 'LONG';
    }

    private function isSpot(Bot $bot): bool
    {
        $exchange = $bot->exchangeApiKey?->exchange;

        return $exchange ? $exchange->isSpotMarket() : false;
    }

    private function size(BotPosition $position, Bot $bot): string
    {
        return $this->number((float) $position->contracts) . ' ' . $this->baseAsset((string) $bot->symbol);
    }

    private function baseAsset(string $symbol): string
    {
        $symbol = strtoupper(trim($symbol));

        foreach (['USDT', 'USDC', 'BUSD', 'USD', 'BTC', 'ETH'] as $quote) {
            if (str_ends_with($symbol, $quote) && strlen($symbol) > strlen($quote)) {
                return substr($symbol, 0, -strlen($quote));
            }
        }

        return 'units';
    }

    private function closeReason(BotPosition $position): string
    {
        return match ((string) data_get($position->closing_data, 'close_reason')) {
            'take_profit' => 'Take Profit',
            'stop_loss' => 'Stop Loss',
            'scheduled_action' => 'Scheduled close',
            default => $position->is_manual_close || $position->close_source === BotPosition::CLOSE_SOURCE_MANUAL_UI
                ? 'Manual close'
                : 'Bot signal',
        };
    }

    private function closeSource(BotPosition $position): string
    {
        $semanticSource = (string) data_get($position->closing_data, 'semantic_source');

        if ($semanticSource !== '') {
            return match ($semanticSource) {
                BotHistory::SOURCE_MANUAL => 'Manual',
                BotHistory::SOURCE_TRADINGVIEW => 'TradingView',
                BotHistory::SOURCE_SCHEDULED_ACTION => 'Scheduled Action',
                BotHistory::SOURCE_COPY_TRADING => 'Copy Trading',
                default => 'Tradeless',
            };
        }

        if (in_array((string) data_get($position->closing_data, 'close_reason'), [
            'stop_loss',
            'take_profit',
        ], true)) {
            return 'Tradeless';
        }

        return match ((string) $position->close_source) {
            BotPosition::CLOSE_SOURCE_MANUAL_UI => 'Manual',
            BotPosition::CLOSE_SOURCE_BOT_SIGNAL => 'TradingView',
            BotPosition::CLOSE_SOURCE_COPY_TRADING => 'Copy Trading',
            BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
            BotPosition::CLOSE_SOURCE_EXCHANGE_LIQUIDATED => 'Exchange',
            BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION => 'Scheduled Action',
            default => 'Tradeless',
        };
    }

    private function activitySource(BotHistory $activity): string
    {
        if ($activity->bot_webhook_event_id) {
            return 'TradingView';
        }

        return match (BotHistory::sourceFromDescription($activity->description)) {
            BotHistory::SOURCE_MANUAL => 'Manual',
            BotHistory::SOURCE_TRADINGVIEW => 'TradingView',
            BotHistory::SOURCE_SCHEDULED_ACTION => 'Scheduled Action',
            BotHistory::SOURCE_COPY_TRADING => 'Copy Trading',
            default => 'Tradeless',
        };
    }

    private function failureAction(string $name): string
    {
        return match (true) {
            str_contains($name, 'add_margin') => 'Add margin',
            str_contains($name, 'scale_in') => 'Scale into position',
            str_contains($name, 'manual_close') => 'Manual close',
            str_contains($name, 'reverse') => 'Reverse position',
            str_contains($name, 'close') => 'Close position',
            str_contains($name, 'open') => 'Open position',
            default => 'Copy trading',
        };
    }

    private function timestamp(DateTimeInterface|string|null $value, ?User $user): string
    {
        $date = $value ? Carbon::parse($value) : now();

        return $date
            ->setTimezone($this->timezones->resolveForUser($user))
            ->format('Y-m-d H:i:s T');
    }

    private function safe(?string $value, int $width = 120): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return mb_strimwidth($value, 0, $width, '…', 'UTF-8');
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 8, '.', ','), '0'), '.');
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', ',');
    }

    private function finish(array $lines): string
    {
        $message = implode("\n", array_map(fn ($line) => $this->safe((string) $line,
            str_starts_with((string) $line, 'Reason: Binance Futures sizing:') ? 700 : 120), $lines));

        if (strlen($message) <= self::MAX_MESSAGE_BYTES) {
            return $message;
        }

        return rtrim(mb_strcut($message, 0, self::MAX_MESSAGE_BYTES - 3, 'UTF-8')) . '...';
    }
}
