<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use DateTimeInterface;
use DomainException;

/**
 * Read-only assessment of an existing, durably bound isolated close.
 *
 * This service issues no recovery authorization and never queries an exchange,
 * finalizes a position, submits orders, or dispatches follow-up jobs. Its
 * suggested next action is diagnostic only, not permission to execute it.
 */
final class SlTpIsolatedCloseRecoveryAssessment
{
    public function __construct(
        private readonly SlTpExecutionIsolation $isolation,
        private readonly BotMarketPriceService $prices,
        private readonly ExchangeManager $exchanges
    ) {
    }

    /** @return array<string, int|string|bool> */
    public function inspect(string $runId, int $executionId, ?DateTimeInterface $now = null): array
    {
        if ($executionId <= 0) {
            throw new DomainException('A positive durable close execution ID is required.');
        }

        $execution = BotOrderExecution::query()->with('position')->find($executionId);
        if (!$execution instanceof BotOrderExecution || !$execution->position instanceof BotPosition) {
            throw new DomainException('The exact durable close execution or position is missing.');
        }

        $run = $this->isolation->recoveryRunContext(
            $runId,
            $this->isolation->queueName($runId),
            $execution,
            $now
        );
        if (!in_array($run['state'], [
            SlTpExecutionIsolation::STATE_ACTIVE,
            SlTpExecutionIsolation::STATE_DRAINING,
            SlTpExecutionIsolation::STATE_RECOVERY_REQUIRED,
        ], true)) {
            throw new DomainException('The isolated run cannot be inspected for close recovery.');
        }

        $target = BotExecutionTarget::query()
            ->with(['bot', 'exchangeApiKey.exchange'])
            ->find((int) $execution->bot_execution_target_id);
        $bot = $target?->bot;
        $account = $target?->exchangeApiKey;
        $exchange = $account?->exchange;

        if (
            !$target instanceof BotExecutionTarget
            || !$bot instanceof Bot
            || !$account instanceof ExchangeApiKey
            || !$exchange instanceof Exchange
            || (int) $execution->bot_id !== (int) $bot->getKey()
        ) {
            throw new DomainException('The durable close target or exchange assignment has changed.');
        }

        $this->isolation->assertBot($bot);
        $contextBot = $bot->forExecutionTarget($target);
        $identity = $this->prices->identityForBot($contextBot);
        $request = $execution->request_payload;
        $encryptedBinding = is_array($request)
            ? ($request['sl_tp_execution_isolation_binding'] ?? null)
            : null;

        if (
            !is_string($encryptedBinding)
            || $encryptedBinding === ''
            || !is_array($request)
            || !in_array($request['close_reason'] ?? null, ['stop_loss', 'take_profit'], true)
            || ($request['propagate_to_children'] ?? null) !== false
            || $execution->source !== BotPosition::CLOSE_SOURCE_BOT_SIGNAL
        ) {
            throw new DomainException('The durable execution lacks an authentic isolated SL/TP close request.');
        }

        $this->isolation->verifyDurableCloseBinding(
            $encryptedBinding,
            $runId,
            $run['queue'],
            $execution,
            $contextBot,
            $target,
            $account,
            $exchange,
            $execution->position,
            $identity
        );

        // Validate the effective endpoint even for a diagnostic assessment.
        // No HTTP request is made. Actual recovery must repeat this guard.
        $adapter = $this->exchanges->forAccount($account);
        if (!$adapter instanceof VerifiesTestnetEndpoint) {
            throw new DomainException('The isolated recovery adapter cannot verify its TESTNET endpoint.');
        }
        $adapter->assertTestnetEndpoint($account);

        $position = $execution->position;
        if (
            ($position->close_client_order_id !== null
                && (string) $position->close_client_order_id !== (string) $execution->client_order_id)
            || ($position->close_exchange_order_id !== null
                && $execution->exchange_order_id !== null
                && (string) $position->close_exchange_order_id !== (string) $execution->exchange_order_id)
        ) {
            throw new DomainException('The position close identifiers conflict with the durable execution.');
        }

        $status = (string) $execution->status;
        $nextAction = match ($status) {
            BotOrderExecution::STATUS_PREPARED => 'review_prepared_intent_no_submission',
            BotOrderExecution::STATUS_SUBMITTED,
            BotOrderExecution::STATUS_UNKNOWN => 'query_original_client_order_id_only',
            BotOrderExecution::STATUS_EXCHANGE_FULFILLED => 'review_local_finalization_without_new_order',
            BotOrderExecution::STATUS_COMPLETED => $this->completedCloseNextAction($execution, $position),
            BotOrderExecution::STATUS_FAILED => 'manual_failure_review_no_order',
            default => throw new DomainException('The isolated durable close has an unknown execution state.'),
        };

        return [
            'run_id' => $runId,
            'queue' => $run['queue'],
            'run_state' => $run['state'],
            'recovery_source' => $run['recovery_source'],
            'execution_id' => (int) $execution->getKey(),
            'execution_status' => $status,
            'target_id' => (int) $target->getKey(),
            'position_id' => (int) $position->getKey(),
            'exchange_api_key_id' => (int) $account->getKey(),
            'exchange_driver' => $identity['exchange'],
            'symbol' => $identity['symbol'],
            'market_type' => $identity['market_type'],
            'mode' => $identity['mode'],
            'execution_key' => (string) $execution->execution_key,
            'client_order_id' => (string) $execution->client_order_id,
            'next_action_for_review' => $nextAction,
            'automatic_recovery_authorized' => false,
            'exchange_request_performed' => false,
        ];
    }

    private function completedCloseNextAction(BotOrderExecution $execution, BotPosition $position): string
    {
        if (
            $position->close_source !== BotPosition::CLOSE_SOURCE_BOT_SIGNAL
            || (string) $position->close_client_order_id !== (string) $execution->client_order_id
        ) {
            throw new DomainException('The completed close lacks matching position close evidence.');
        }

        if ($position->close_status !== BotPosition::CLOSE_STATUS_SYNCED) {
            return 'review_pending_or_failed_close_synchronization';
        }

        if ($position->native_protection !== null || $execution->protection_processed_at === null) {
            return 'review_native_protection_cleanup';
        }

        return 'review_terminal_evidence_completion_still_disabled';
    }
}
