<?php

namespace App\Jobs;

use App\Jobs\Concerns\RejectsUnverifiedIsolationQueue;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\SymbolPrice;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use App\Services\TradingBots\SlTpExecutionIsolation;
use App\Services\TradingBots\SlTpIsolatedMarketScope;
use App\Services\TradingBots\SlTpIsolatedClosePreparation;
use DomainException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessSymbolBotsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, RejectsUnverifiedIsolationQueue;

    public int $tries = 3;
    public int $timeout = 300;

    public function __construct(
        public string $exchange,
        public string $symbol,
        public array $botIds,
        public array $executionTargetIds = [],
        public ?array $slTpIsolation = null,
    ) {
    }

    public function handle(
        BotSlTpService $slTpService,
        BotMarketPriceService $priceService,
        BotOrderExecutionService $orderExecutionService
    ): void
    {
        // Only a verified isolated job may reach the preparation-only path.
        // No ordinary reconciliation, protection, copier or CLOSE submission.
        if ($this->slTpIsolation !== null) {
            $verified = $this->verifyIsolatedEvaluation();
            app(SlTpIsolatedClosePreparation::class)->prepare(
                $verified['market'],
                $verified['price'],
                $this->slTpIsolation,
                $verified['reserved_queue']
            );

            return;
        }

        $this->rejectUnverifiedIsolationQueue();

        if ($this->executionTargetIds !== []) {
            $bots = BotExecutionTarget::with(['bot.parentBot', 'exchangeApiKey.exchange', 'activePosition'])
                ->whereIn('id', $this->executionTargetIds)
                ->where('enabled', true)
                ->get()
                ->filter(fn (BotExecutionTarget $target) => $target->bot?->status && !$target->bot->is_child_bot)
                ->map(fn (BotExecutionTarget $target) => $target->bot->forExecutionTarget($target));
        } else {
            $bots = Bot::with(['activePosition', 'parentBot', 'exchangeApiKey.exchange'])
                ->whereIn('id', $this->botIds)
                ->where('status', true)
                ->where('is_child_bot', false)
                ->whereHas('activePosition')
                ->get();
        }

        $triggeredParentBotIds = [];

        foreach ($bots as $bot) {
            $position = $bot->activePosition;

            if (!$position) {
                continue;
            }

            // Exchange position state is authoritative and must be reconciled
            // every minute even when this bot currently has no SL/TP rules.
            $positionState = $orderExecutionService
                ->reconcileAuthoritativeOpenPosition($bot, (int) $position->id);

            if (($positionState['status'] ?? null) !== 'open') {
                continue;
            }

            if (!$slTpService->hasEffectiveConfiguration($bot, $position)) {
                continue;
            }

            $currentPrice = $priceService->cachedPriceForBot($bot);

            if (!$currentPrice) {
                continue;
            }

            $triggered = $slTpService->evaluateSlTpWithPrice($bot, $currentPrice);

            if ($triggered) {
                $triggeredParentBotIds[(int) $bot->id] = true;
            }
        }

        foreach (array_keys($triggeredParentBotIds) as $parentBotId) {
            $childBots = Bot::with('activePosition')
                ->where('parent_bot_id', $parentBotId)
                ->where('status', true)
                ->get();

            foreach ($childBots as $child) {
                $targets = $child->enabledExecutionTargets()->whereHas('activePosition')->get();

                foreach ($targets as $target) {
                    EvaluateChildBotSlTp::dispatch($child->id, $target->id)
                        ->onConnection('database')
                        ->onQueue('bot-copy');
                }

                if ($targets->isEmpty()) {
                    EvaluateChildBotSlTp::dispatch($child->id)
                        ->onConnection('database')
                        ->onQueue('bot-copy');
                }
            }
        }
    }
    /**
     * Fail closed before any exchange read, reconciliation or trading mutation.
     * This pass checks that Laravel reserved precisely the authorized job and
     * that the price/position snapshot still matches. The returned market is
     * accepted only by the preparation-only isolated close service.
     */
    private function verifyIsolatedEvaluation(): array
    {
        $metadata = $this->slTpIsolation;
        $reservedQueue = $this->job?->getQueue();
        $reservedConnection = $this->job?->getConnectionName();
        $declaredQueue = $this->queue;

        if (
            !is_array($metadata)
            || array_keys($metadata) !== ['run_id', 'queue', 'job_class', 'expected_position_ids', 'envelope']
            || !is_string($metadata['run_id'])
            || !is_string($metadata['queue'])
            || !is_string($metadata['envelope'])
            || $metadata['job_class'] !== self::class
            || !is_array($metadata['expected_position_ids'])
            || count($metadata['expected_position_ids']) !== 1
            || !is_string($reservedQueue)
            || $reservedConnection !== 'database'
            || $reservedQueue !== $declaredQueue
            || $reservedQueue !== $metadata['queue']
            || !str_starts_with($reservedQueue, SlTpExecutionIsolation::QUEUE_PREFIX)
            || $this->connection !== 'database'
            || $this->botIds !== [SlTpExecutionIsolation::BOT_ID]
            || count($this->executionTargetIds) !== 1
        ) {
            throw new DomainException('The isolated SL/TP evaluation job lacks verified queue and payload authority.');
        }

        $isolation = app(SlTpExecutionIsolation::class);
        $payload = $isolation->openEnvelope($metadata['envelope'], $reservedQueue);
        $targetId = (int) array_key_first($metadata['expected_position_ids']);

        if (
            $payload['run_id'] !== $metadata['run_id']
            || $payload['job_class'] !== self::class
            || $payload['expected_position_ids'] !== $metadata['expected_position_ids']
            || $this->executionTargetIds !== [$targetId]
            || !array_key_exists($targetId, $payload['market_identities'])
        ) {
            throw new DomainException('An isolated evaluation job does not match its sealed market and position snapshot.');
        }

        // openMarkets reloads both fixed targets, verifies current TESTNET modes
        // and their effective adapters before touching market or position data.
        $markets = app(SlTpIsolatedMarketScope::class)->openMarkets($metadata['run_id']);
        $market = $markets[$targetId] ?? null;
        if ($market === null || $this->exchange !== $market['market_identity']['exchange']
            || $this->symbol !== $market['market_identity']['symbol']
        ) {
            throw new DomainException('The isolated SL/TP evaluation market is missing or has changed.');
        }

        $isolation->assertExecution(
            $metadata['envelope'],
            $reservedQueue,
            self::class,
            $market['bot'],
            $market['target'],
            $market['target']->exchangeApiKey,
            $market['target']->exchangeApiKey->exchange,
            $market['position'],
            $market['market_identity']
        );

        $price = SymbolPrice::query()->where($market['market_identity'])->first();
        if (!$price instanceof SymbolPrice) {
            throw new DomainException('The isolated SL/TP evaluation has no current cached market price.');
        }
        $isolation->assertRecentlyCollectedMarketPrice(
            $metadata['run_id'],
            $targetId,
            (int) $market['position']->getKey(),
            $market['market_identity'],
            $price
        );

        return [
            'market' => $market,
            'price' => $price,
            'reserved_queue' => $reservedQueue,
        ];
    }

}
