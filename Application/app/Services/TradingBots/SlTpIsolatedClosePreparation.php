<?php

namespace App\Services\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Models\BotPosition;
use App\Models\SymbolPrice;
use DomainException;

/**
 * Converts a verified, isolated price signal into a durably bound CLOSE intent.
 * This service cannot submit or recover an exchange order: that boundary is
 * still enforced by BotOrderExecutionService for isolated requests.
 */
final class SlTpIsolatedClosePreparation
{
    public function __construct(
        private readonly SlTpExecutionIsolation $isolation,
        private readonly BotSlTpService $slTp,
        private readonly BotOrderExecutionService $orders
    ) {
    }

    /**
     * @param array{bot: \App\Models\Bot, target: \App\Models\BotExecutionTarget, position: BotPosition, market_identity: array} $market
     * @param array{run_id: string, queue: string, job_class: string, expected_position_ids: array, envelope: string} $metadata
     * @return array{status: string, close_reason?: string, execution_key?: string, client_order_id?: string}
     */
    public function prepare(array $market, SymbolPrice $price, array $metadata, string $reservedQueue): array
    {
        if (
            !isset($market['bot'], $market['target'], $market['position'], $market['market_identity'])
            || !is_array($market['market_identity'])
            || !isset($metadata['run_id'], $metadata['queue'], $metadata['job_class'], $metadata['expected_position_ids'], $metadata['envelope'])
            || !is_string($metadata['run_id'])
            || !is_string($metadata['queue'])
            || !is_string($metadata['envelope'])
            || $metadata['queue'] !== $reservedQueue
            || $metadata['job_class'] !== ProcessSymbolBotsJob::class
            || !is_array($metadata['expected_position_ids'])
            || !str_starts_with($reservedQueue, SlTpExecutionIsolation::QUEUE_PREFIX)
        ) {
            throw new DomainException('The isolated SL/TP close preparation lacks exact evaluation authority.');
        }

        $bot = $market['bot'];
        $target = $market['target'];
        $position = $market['position'];
        $account = $target->exchangeApiKey;
        $exchange = $account?->exchange;
        $targetId = (int) $target->getKey();
        $positionId = (int) $position->getKey();

        if (
            $account === null || $exchange === null
            || $metadata['expected_position_ids'] !== [$targetId => $positionId]
        ) {
            throw new DomainException('The isolated SL/TP close position or account has changed.');
        }

        $this->isolation->assertExecution(
            $metadata['envelope'],
            $reservedQueue,
            ProcessSymbolBotsJob::class,
            $bot,
            $target,
            $account,
            $exchange,
            $position,
            $market['market_identity']
        );
        // Re-read the cached price to reject an update/replacement after the
        // job originally loaded its snapshot. An old object is not evidence.
        $currentPrice = $price->fresh();
        if (!$currentPrice instanceof SymbolPrice) {
            throw new DomainException('The isolated SL/TP collected price no longer exists.');
        }
        $this->isolation->assertRecentlyCollectedMarketPrice(
            $metadata['run_id'],
            $targetId,
            $positionId,
            $market['market_identity'],
            $currentPrice
        );

        $reason = $this->slTp->resolveIsolatedCloseReasonForPrice(
            $bot, $position, (float) $currentPrice->current_price
        );
        if ($reason === null) {
            return ['status' => 'no_trigger'];
        }

        // BotOrderExecutionService independently re-loads and validates the
        // exact target, account, position, endpoint and encrypted envelope.
        // Its isolated branch persists only STATUS_PREPARED, then returns pending.
        $result = $this->orders->execute($bot, (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => $position->type,
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_reason' => $reason,
            'expected_position_id' => $positionId,
            'propagate_to_children' => false,
            'order_execution_reference' => 'system-sltp:position:' . $positionId . ':' . $reason,
            'sl_tp_execution_isolation' => [
                'envelope' => $metadata['envelope'],
                'queue' => $reservedQueue,
            ],
        ]);

        if (
            ($result['status'] ?? null) !== 'pending'
            || !is_string($result['execution_key'] ?? null)
            || !is_string($result['client_order_id'] ?? null)
        ) {
            throw new DomainException('An isolated SL/TP trigger did not produce an authorized durable prepared close.');
        }

        return [
            'status' => 'prepared',
            'close_reason' => $reason,
            'execution_key' => $result['execution_key'],
            'client_order_id' => $result['client_order_id'],
        ];
    }
}
