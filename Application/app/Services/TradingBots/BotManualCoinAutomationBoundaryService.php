<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinTarget;
use App\Models\BotPosition;
use Illuminate\Validation\ValidationException;

/**
 * Explicit fail-closed boundary for future allocation-scoped SL/TP/schedules.
 * The old bot-level SL/TP worker MUST NOT be used for manual-coin positions.
 */
final class BotManualCoinAutomationBoundaryService
{
    public function __construct(private BotManualCoinPositionScopeService $scope) {}

    /** @return array<string, mixed> */
    public function inspect(BotManualCoinTarget $allocation, ?BotPosition $position): array
    {
        $errors = [];
        $scopeConfirmed = false;
        if ($position === null) {
            $errors[] = 'There is no exactly attributed open position for this allocation.';
        } else {
            try {
                $this->scope->assertOpenPositionBelongsTo($allocation, $position);
                $scopeConfirmed = true;
            } catch (ValidationException $exception) {
                $errors[] = 'Position ownership or open state was not verified.';
            }
        }
        $errors[] = 'A manual-coin-scoped SL/TP order lifecycle and cancellation authority have not been installed.';
        $errors[] = 'Scheduled CLOSE and recovery are still bot-level and cannot handle this allocation.';

        return [
            'allocation_id' => (int) $allocation->id,
            'account_id' => (int) $allocation->exchange_api_key_id,
            'symbol' => (string) $allocation->symbol,
            'position_id' => $position?->id,
            'position_scope_confirmed' => $scopeConfirmed,
            'sltp_enabled' => false,
            'scheduled_actions_enabled' => false,
            'exchange_orders_placed' => false,
            'blockers' => $errors,
        ];
    }
}
