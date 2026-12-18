<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;

/**
 * Read-only projection of effective SL/TP settings for Bot Details positions.
 * Never equate saved settings with confirmed monitoring or exchange-side protection.
 */
class BotPositionProtectionViewService
{
    public function __construct(private BotSlTpService $slTpService)
    {
    }

    /** @param iterable<BotPosition> $positions
     *  @return array<int, array<string, mixed>>
     */
    public function forPositions(Bot $bot, iterable $positions): array
    {
        $result = [];
        foreach ($positions as $position) {
            $result[(int) $position->id] = $this->forPosition($bot, $position);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function forPosition(Bot $bot, BotPosition $position): array
    {
        $historical = $position->price_exit !== null || $position->close_source !== null;
        $hasSnapshot = $position->sl_tp_config !== null;
        $displaySnapshot = null;
        $calculationPosition = $position;

        if ($historical && !$hasSnapshot) {
            // Current bot settings cannot establish a closed trade's history.
            // Only a snapshot saved while THIS position was open is admissible.
            $displaySnapshot = data_get($position->opening_data,
                BotPositionSlTpDisplaySnapshotService::OPENING_DATA_KEY);
            if (!is_array($displaySnapshot)
                || ($displaySnapshot['source'] ?? null) !== 'bot') {
                return $this->emptyProjection('not_recorded', true);
            }

            // Read-only copy for using the exact runtime trigger formulas; do
            // not change the persisted operational sl_tp_config on the model.
            $calculationPosition = clone $position;
            $calculationPosition->sl_tp_config = $displaySnapshot;
        }

        // Child positions consume their parent's bot-level settings at runtime.
        $settingsBot = $bot->is_child_bot ? ($bot->parentBot ?? $bot) : $bot;

        // resolveEffectiveConfiguration contains the same fallback rules used by
        // the live SL/TP evaluator. No separate trigger-price formula is introduced.
        $effective = $this->slTpService->resolveEffectiveConfiguration($settingsBot, $calculationPosition);
        if ($effective === null) {
            return $this->emptyProjection($historical ? 'not_recorded' : 'not_configured', $historical);
        }

        $sl = $this->leg($effective['stop_loss_type'] ?? null, $effective['stop_loss_value'] ?? null);
        $tp = $this->leg($effective['take_profit_type'] ?? null, $effective['take_profit_value'] ?? null);
        if ($sl === null && $tp === null) {
            return $this->emptyProjection('not_configured', $historical);
        }

        if ($sl !== null) {
            $sl['trigger_price'] = $this->slTpService->calculateSlTriggerPrice($settingsBot, $calculationPosition);
        }
        if ($tp !== null) {
            $tp['trigger_price'] = $this->slTpService->calculateTpTriggerPrice($settingsBot, $calculationPosition);
        }

        $source = (string) ($effective['source'] ?? '');
        $historicalBotSource = $displaySnapshot !== null
            ? (!empty($displaySnapshot['disabled_at'])
                ? 'Bot settings previously configured (later disabled)'
                : 'Bot settings recorded while position was open')
            : null;
        return [
            'status' => 'configured',
            'historical' => $historical,
            'source' => $historicalBotSource ?? match ($source) {
                'scheduled_action' => 'Scheduled action',
                'bot' => $hasSnapshot ? 'Bot configuration snapshot' : 'Current bot settings',
                default => $hasSnapshot ? 'Saved position settings' : 'Current bot settings',
            },
            'stop_loss' => $sl,
            'take_profit' => $tp,
        ];
    }

    /** @return array<string, mixed> */
    private function emptyProjection(string $status, bool $historical): array
    {
        return [
            'status' => $status,
            'historical' => $historical,
            'source' => null,
            'stop_loss' => null,
            'take_profit' => null,
        ];
    }

    /** @return array{type: string, value: float, label: string, trigger_price: null}|null */
    private function leg(mixed $type, mixed $value): ?array
    {
        if (!in_array($type, ['percentage', 'roi_percentage', 'fixed_usdt', 'target_price'], true)
            || !is_numeric($value) || !is_finite((float) $value) || (float) $value <= 0) {
            return null;
        }

        $number = (float) $value;
        $formatted = rtrim(rtrim(number_format($number, 8, '.', ','), '0'), '.');
        return [
            'type' => $type,
            'value' => $number,
            'label' => match ($type) {
                'percentage' => $formatted . '% market price',
                'roi_percentage' => $formatted . '% ROI',
                'fixed_usdt' => $formatted . ' USDT',
                'target_price' => '@ ' . $formatted,
            },
            'trigger_price' => null,
        ];
    }
}
