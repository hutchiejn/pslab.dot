<?php

namespace App\Console\Commands;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotScheduledAction;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\SlTpIsolatedMarketScope;
use App\Services\TradingBots\SlTpExecutionIsolation;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CollectSymbolPrices extends Command
{
    protected $signature = 'prices:collect {--isolation-run= : Explicit authorized TESTNET monitoring run ID}';
    protected $description = 'Collect and cache current market prices for active positions and pending price-scheduled actions';

    public function handle(BotMarketPriceService $priceService): int
    {
        // Never let an invalid scoped invocation fall through to global markets.
        if ($this->option('isolation-run') !== null) {
            $runId = $this->option('isolation-run');
            if (!is_string($runId) || trim($runId) === '') {
                throw new DomainException('An isolated SL/TP run ID is required.');
            }

            $isolation = app(SlTpExecutionIsolation::class);
            $scope = app(SlTpIsolatedMarketScope::class);
            $markets = $scope->openMarkets($runId);
            $updated = 0;

            foreach ($markets as $targetId => $market) {
                $bot = $market['bot'];
                $positionId = (int) $market['position']->getKey();
                $identity = $market['market_identity'];

                // Do not swallow an isolation failure and claim a complete cycle.
                $price = $priceService->refreshCache($bot);
                $scope->assertMarketStillCurrent($runId, (int) $targetId, $positionId, $identity);
                $isolation->recordCollectedMarketPrice($runId, (int) $targetId, $positionId, $identity, $price);
                $updated++;
            }

            $this->info("Collected {$updated} isolated TESTNET market prices.");

            return self::SUCCESS;
        }

        $scheduledBots = Bot::with(['exchangeApiKey.exchange'])
            ->whereNotNull('exchange_api_key_id')
            ->whereHas('scheduledActions', function ($scheduled) {
                $scheduled->where('status', BotScheduledAction::STATUS_PENDING)
                    ->whereIn('trigger_type', BotScheduledAction::PRICE_TRIGGER_TYPES);
            })
            ->get();

        $legacyBots = Bot::with(['exchangeApiKey.exchange'])
            ->whereDoesntHave('executionTargets')
            ->whereHas('activePosition')
            ->get();

        $targetBots = BotExecutionTarget::with(['bot', 'exchangeApiKey.exchange'])
            ->where('enabled', true)
            ->whereHas('activePosition')
            ->get()
            ->map(fn (BotExecutionTarget $target) => $target->bot->forExecutionTarget($target));

        $eligibleBots = $scheduledBots->concat($legacyBots)->concat($targetBots);

        $uniqueMarkets = $eligibleBots->groupBy(function (Bot $bot) use ($priceService) {
            try {
                return $priceService->identityKey($bot);
            } catch (\Throwable $e) {
                return 'invalid|' . $bot->id;
            }
        });

        $updated = 0;
        $failed = 0;

        foreach ($uniqueMarkets as $key => $group) {
            /** @var Bot $bot */
            $bot = $group->first();

            try {
                $priceService->refreshCache($bot);
                $updated++;
            } catch (\Throwable $e) {
                $failed++;
                Log::error('prices:collect failed for bot market identity.', [
                    'bot_id' => $bot->id,
                    'symbol' => $bot->symbol,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Collected prices: {$updated} updated, {$failed} failed, from " . $uniqueMarkets->count() . ' unique markets.');

        return self::SUCCESS;
    }
}
