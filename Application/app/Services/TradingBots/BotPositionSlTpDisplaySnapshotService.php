<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;

/**
 * Preserves display-only evidence of bot-level SL/TP settings for each position
 * and immutable entry leverage for ROI trigger calculations in opening_data.
 * Neither is executable sl_tp_config: changing bot-level SL/TP settings
 * must continue to affect inheriting open positions.
 */
class BotPositionSlTpDisplaySnapshotService
{
    public const OPENING_DATA_KEY = 'pslab_bot_sl_tp_display';
    public const ENTRY_LEVERAGE_KEY = 'pslab_entry_leverage';

    /** @return array<string, mixed>|null */
    public function snapshotForBot(Bot $bot): ?array
    {
        $owner = $bot->is_child_bot ? $bot->parentBot : $bot;
        if (!$owner || !(bool) $owner->sl_tp_active) {
            return null;
        }

        $sl = $this->leg($owner->stop_loss_type, $owner->stop_loss_value);
        $tp = $this->leg($owner->take_profit_type, $owner->take_profit_value);
        if ($sl === null && $tp === null) {
            return null;
        }

        return [
            'source' => 'bot',
            'stop_loss' => $sl,
            'take_profit' => $tp,
            'recorded_at' => now()->toIso8601String(),
            'disabled_at' => null,
        ];
    }

    /** @param array<string, mixed> $openingData
     *  @param array<string, mixed>|null $explicitSlTp
     *  @return array<string, mixed>
     */
    public function forNewPosition(
        Bot $bot,
        array $openingData,
        ?array $explicitSlTp,
        ?int $executionTargetId = null
    ): array {
        // The durable order-finalization path reloads a generic locked bot.
        // Resolve its actual exchange target before recording entry leverage.
        $target = $executionTargetId !== null
            ? \App\Models\BotExecutionTarget::with('exchangeApiKey.exchange')->find($executionTargetId)
            : $bot->currentExecutionTarget();
        $account = $target?->exchangeApiKey ?? $bot->exchangeApiKey;
        $leverage = $target?->leverage ?? $bot->leverage;
        $openingData[self::ENTRY_LEVERAGE_KEY] = BotMarketTypeResolver::isSpotAccount($account)
            ? 1 : max(1, (int) $leverage);

        // Scheduled-action settings are already an immutable position snapshot.
        if ($explicitSlTp !== null) {
            return $openingData;
        }

        $snapshot = $this->snapshotForBot($bot);
        if ($snapshot !== null) {
            $openingData[self::OPENING_DATA_KEY] = $snapshot;
        }

        return $openingData;
    }

    /**
     * Capture saved configuration for all inheriting open positions, including
     * child bot positions. No exchange calls and no writes to sl_tp_config.
     * Already-closed and scheduled-action positions are deliberately excluded.
     */
    public function recordBotSettingsChange(Bot $bot): void
    {
        $owner = $bot->is_child_bot ? $bot->parentBot : $bot;
        if (!$owner || !$owner->exists) {
            return;
        }

        $snapshot = $this->snapshotForBot($owner);
        $botIds = Bot::query()->whereKey($owner->getKey())
            ->orWhere('parent_bot_id', $owner->getKey())->pluck('id');

        BotPosition::query()->whereIn('bot_id', $botIds)
            ->whereNull('sl_tp_config')
            ->whereNull('price_exit')
            ->whereNull('close_source')
            ->chunkById(100, function ($positions) use ($snapshot): void {
                foreach ($positions as $position) {
                    $data = is_array($position->opening_data) ? $position->opening_data : [];
                    $previous = $data[self::OPENING_DATA_KEY] ?? null;

                    if ($snapshot !== null) {
                        if (is_array($previous) && empty($previous['disabled_at'])
                            && ($previous['stop_loss'] ?? null) == $snapshot['stop_loss']
                            && ($previous['take_profit'] ?? null) == $snapshot['take_profit']) {
                            continue; // Same effective settings; avoid needless writes.
                        }
                        $data[self::OPENING_DATA_KEY] = $snapshot;
                    } elseif (is_array($previous) && empty($previous['disabled_at'])) {
                        // Retain evidence that settings WERE configured, but
                        // explicitly mark that they were disabled while open.
                        $previous['disabled_at'] = now()->toIso8601String();
                        $data[self::OPENING_DATA_KEY] = $previous;
                    } else {
                        continue;
                    }

                    // Re-check openness for concurrent close flows. This is
                    // display metadata only; no operational state is changed.
                    \Illuminate\Support\Facades\DB::table('bot_positions')
                        ->where('id', $position->getKey())
                        ->whereNull('price_exit')->whereNull('close_source')
                        ->whereNull('sl_tp_config')
                        ->update(['opening_data' => json_encode($data, JSON_UNESCAPED_SLASHES)]);
                }
            });
    }

    /** @return array{type: string, value: float}|null */
    private function leg(mixed $type, mixed $value): ?array
    {
        if (!in_array($type, ['percentage', 'roi_percentage', 'fixed_usdt', 'target_price'], true)
            || !is_numeric($value) || !is_finite((float) $value) || (float) $value <= 0) {
            return null;
        }

        return ['type' => $type, 'value' => (float) $value];
    }
}
