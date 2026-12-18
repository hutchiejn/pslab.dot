<?php

namespace App\Console\Commands;

use App\Models\BotPosition;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotPositionCloseSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UpdateBotPositionsPnl extends Command
{
    protected $signature = 'bots:update-pnl';
    protected $description = 'Update PNL for active bot positions';

    public function handle(BotMarketPriceService $priceService, BotPositionCloseSyncService $closeSyncService)
    {
        $closeSyncResults = [];
        BotPosition::with('bot.exchangeApiKey', 'bot.symbolRecord.exchange')
            ->where(function ($query) {
                $query->where('close_status', BotPosition::CLOSE_STATUS_SYNC_FAILED)
                    ->orWhere(function ($query) {
                        $query->where('close_status', BotPosition::CLOSE_STATUS_SYNCED)
                            ->whereNull('price_exit')
                            ->where('pnl', 0)
                            ->whereNotNull('closing_data->local_close_estimate->price_exit');
                    });
            })
            ->each(function (BotPosition $position) use ($closeSyncService, &$closeSyncResults) {
                $result = $closeSyncService->sync($position, true);
                $closeSyncResults[$result] = ($closeSyncResults[$result] ?? 0) + 1;
            });

        $this->info('Close synchronization: ' . ($closeSyncResults
            ? json_encode($closeSyncResults)
            : 'no positions selected.'));

        // Get all active positions
        $positions = BotPosition::with([
            'bot.exchangeApiKey.exchange',
            'bot.executionTargets',
            'executionTarget.exchangeApiKey.exchange',
            'executionExchangeApiKey.exchange',
        ])
            ->whereNull('price_exit')
            ->where(function ($query) {
                $query->whereNull('close_source')
                    ->orWhere(function ($query) {
                        $query->where('close_source', BotPosition::CLOSE_SOURCE_MANUAL_UI)
                            ->whereNull('close_status');
                    });
            })
            ->get();

        foreach ($positions as $position) {
            if ($position->isManualCoinPosition()) {
                continue;
            }
            $bot = $position->bot ? $position->marketContext($position->bot) : null;

            $entryPrice = (float) $position->price_entry;
            $quantity = (float) $position->contracts;
            $side = strtolower((string) $position->side);
            if (!$bot || $entryPrice <= 0 || $quantity <= 0 || !in_array($side, ['buy', 'sell'], true)) {
                continue;
            }

            try {
                // Reuse the centralized market-price cache populated by prices:collect.
                // ponytail: the cache is minute-level; use a dedicated streaming price source if sub-minute P&L history becomes required.
                $quote = $priceService->freshCachedQuoteForBot($bot, BotMarketPriceService::PNL_MAX_AGE_SECONDS);

                if ($quote) {
                    $price = (float) $quote->current_price;
                    $pnl = ($side === 'buy' ? $price - $entryPrice : $entryPrice - $price) * $quantity;

                    DB::transaction(function () use ($position, $pnl, $quote) {
                        $updated = BotPosition::query()->whereKey($position->id)
                            ->whereNull('price_exit')
                            ->where('close_source', $position->close_source)
                            ->whereNull('close_status')
                            ->where('price_entry', $position->price_entry)
                            ->where('contracts', $position->contracts)
                            ->update(['pnl' => $pnl]);

                        if ($updated) {
                            $point = $position->pnls()->make(['bot_id' => $position->bot_id, 'amount' => $pnl]);
                            $point->created_at = $quote->current_price_updated_at;
                            $point->save();
                        }
                    });
                }
            } catch (\Exception $e) {
                $this->error("Failed to update PNL for position {$position->id}: " . $e->getMessage());
            }
        }

        $this->info('Bot positions PNL updated.');
    }
}
