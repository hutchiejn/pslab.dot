<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use Illuminate\Support\Collection;

/**
 * Pure, read-only projection of verified per-position exchange P&L.
 * Never sums a capped/partial inventory as though it were a bot-wide total.
 */
class BotDetailLivePnlMonitorService
{
    /** @param Collection<int, BotPosition> $positions
     *  @param array<int, array<string, mixed>> $results
     *  @return array<string, mixed>
     */
    public function project(Bot $bot, Collection $positions, array $results, int $totalOpen): array
    {
        $positions = $positions->filter(static fn ($position) =>
            $position->price_exit === null && $position->close_source === null
        )->values();
        $targets = $bot->executionTargets;
        // Old single-account records may predate execution targets. Keep that
        // account visible without pretending it is an attributed exchange target.
        $legacyAccount = $targets->isEmpty() ? $bot->exchangeApiKey : null;
        $visible = $positions->count();
        $limited = $visible < $totalOpen;
        $available = 0;
        $estimated = 0;
        $sum = 0.0;
        $margin = 0.0;
        $allMargins = true;
        $lastChecked = null;
        $targetRows = [];

        foreach ($targets as $target) {
            $targetPositions = $positions->filter(static fn ($p) =>
                (int) $p->bot_execution_target_id === (int) $target->id
            );
            $targetCount = $targetPositions->count();
            $account = $target->exchangeApiKey;
            $row = [
                'id' => (string) $target->id,
                'name' => $account?->exchange?->displayLabel() ?? $account?->exchange?->name ?? 'Exchange',
                'account' => $account?->name ?? 'Unavailable account',
                'position_count' => $targetCount,
                'quantity' => null,
                'entry' => null,
                'side' => null,
                'status' => 'flat',
                'pnl' => null,
                'roi' => null,
                'message' => $targetCount ? 'Exchange data unavailable' : 'No open position',
            ];
            // A capped snapshot does not prove targets outside the window are flat.
            if ($limited && $targetCount === 0) {
                $row['status'] = 'unavailable';
                $row['message'] = 'Open-position inventory incomplete';
            }
            if ($targetCount === 1) {
                $position = $targetPositions->first();
                $row['quantity'] = (float) $position->contracts;
                $row['entry'] = (float) $position->price_entry;
                $row['side'] = strtolower((string) $position->type);
                $data = $results[$position->id] ?? [];
                $status = $data['status'] ?? 'unavailable';
                $pnl = $data['pnl'] ?? null;
                if (in_array($status, ['live', 'estimated'], true) && is_numeric($pnl) && is_finite((float) $pnl)) {
                    $row['status'] = $status;
                    $row['pnl'] = (float) $pnl;
                    $row['message'] = (string) ($data['message'] ?? ($status === 'live' ? 'Exchange-reported P&L' : 'Estimated P&L'));
                    $sum += (float) $pnl;
                    $available++;
                    if ($status === 'estimated') $estimated++;
                    $positionMargin = $data['margin'] ?? null;
                    if (is_numeric($positionMargin) && is_finite((float) $positionMargin) && (float) $positionMargin > 0) {
                        $row['roi'] = round(((float) $pnl / (float) $positionMargin) * 100, 4);
                        $margin += (float) $positionMargin;
                    } else {
                        $allMargins = false;
                    }
                    if (!empty($data['calculated_at']) && is_string($data['calculated_at'])) {
                        $lastChecked = $data['calculated_at'];
                    }
                } else {
                    $row['status'] = 'unavailable';
                    $row['message'] = (string) ($data['message'] ?? 'Exchange data unavailable');
                    $allMargins = false;
                }
            } elseif ($targetCount > 1) {
                $row['status'] = 'unavailable';
                $row['message'] = 'Multiple open positions; reconcile first';
                $allMargins = false;
            }
            $targetRows[] = $row;
        }

        if ($legacyAccount && $targets->isEmpty()) {
            $legacyPositions = $positions->filter(static fn ($p) => $p->bot_execution_target_id === null);
            $legacyCount = $legacyPositions->count();
            $legacy = [
                'id' => 'legacy',
                'name' => $legacyAccount->exchange?->displayLabel() ?? $legacyAccount->exchange?->name ?? 'Legacy exchange',
                'account' => $legacyAccount->name ?? 'Legacy account',
                'position_count' => $legacyCount,
                'quantity' => $legacyCount === 1 ? (float) $legacyPositions->first()->contracts : null,
                'entry' => $legacyCount === 1 ? (float) $legacyPositions->first()->price_entry : null,
                'side' => $legacyCount === 1 ? strtolower((string) $legacyPositions->first()->type) : null,
                'status' => $legacyCount ? 'unavailable' : 'flat',
                'pnl' => null, 'roi' => null,
                'message' => $legacyCount ? 'Exchange data unavailable' : 'No open position',
            ];
            if ($legacyCount === 1) {
                $data = $results[$legacyPositions->first()->id] ?? [];
                $pnl = $data['pnl'] ?? null;
                $status = $data['status'] ?? 'unavailable';
                if (in_array($status, ['live', 'estimated'], true) && is_numeric($pnl) && is_finite((float) $pnl)) {
                    $legacy['pnl'] = (float) $pnl;
                    $legacy['status'] = $status;
                    $legacy['message'] = (string) ($data['message'] ?? 'Exchange P&L');
                    $sum += (float) $pnl;
                    $available++;
                    if ($status === 'estimated') $estimated++;
                    $verifiedMargin = $data['margin'] ?? null;
                    if (is_numeric($verifiedMargin) && is_finite((float) $verifiedMargin) && (float) $verifiedMargin > 0) {
                        $margin += (float) $verifiedMargin;
                        $legacy['roi'] = round((float) $pnl / (float) $verifiedMargin * 100, 4);
                    } else {
                        $allMargins = false;
                    }
                    if (!empty($data['calculated_at']) && is_string($data['calculated_at'])) {
                        $lastChecked = $data['calculated_at'];
                    }
                } else {
                    $legacy['message'] = (string) ($data['message'] ?? 'Exchange data unavailable');
                    $allMargins = false;
                }
            } elseif ($legacyCount > 1) {
                $legacy['message'] = 'Multiple open records; reconcile first';
                $allMargins = false;
            }
            $targetRows[] = $legacy;
        }

        // An unattributed/unlisted target must NEVER silently disappear from the total.
        $matched = array_sum(array_column($targetRows, 'position_count'));
        $unmatched = max(0, $visible - $matched);
        if ($unmatched > 0) {
            $allMargins = false;
            $targetRows[] = [
                'id' => 'unattributed', 'name' => 'Unattributed positions', 'account' => 'Review attribution',
                'position_count' => $unmatched, 'quantity' => null, 'entry' => null, 'side' => null,
                'status' => 'unavailable', 'pnl' => null,
                'roi' => null, 'message' => 'No matching execution target',
            ];
        }
        $complete = !$limited && $unmatched === 0 && $available === $totalOpen;
        $empty = $totalOpen === 0;
        $label = $empty ? 'No open positions' : ($limited ? 'Inventory limit reached' :
            ($complete ? ($estimated ? 'Includes estimated P&L' : 'All positions verified') : 'Partial P&L'));
        $description = $empty ? 'No current unrealized exposure' :
            ($limited ? 'Too many open positions for one snapshot; total is unavailable' :
                ($complete ? ($estimated ? 'Some values use exchange mark-price estimates' : 'All open positions have P&L data') :
                    "$available of $totalOpen positions available; total withheld"));
        $roiAvailable = $complete && $allMargins && $margin > 0;

        return [
            'total_open' => $totalOpen,
            'available_count' => $available,
            'complete' => $complete,
            'limited' => $limited,
            'estimated_count' => $estimated,
            'label' => $label,
            'description' => $description,
            'combined_pnl' => $complete ? round($sum, 8) : null,
            'combined_roi' => $roiAvailable ? round($sum / $margin * 100, 4) : null,
            'roi_description' => $roiAvailable ? 'Based on current exchange margin or spot cost basis' :
                'Unavailable until every open position has a verified basis',
            'checked_at' => $lastChecked,
            'targets' => $targetRows,
        ];
    }
}
