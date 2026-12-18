<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinTradeIntent;
use App\Services\TradingBots\BotManualCoinOrderRehearsalService;
use App\Services\TradingBots\BotManualCoinAutomationBoundaryService;
use App\Services\TradingBots\BotManualCoinCopyRoutePreviewService;
use Illuminate\Console\Command;

/** Operator-only, fully offline diagnostic. Not a market or execution endpoint. */
final class RehearseManualCoinTradeIntent extends Command
{
    protected $signature = 'bots:rehearse-manual-coin-intent
        {intent_id : An existing, persisted manual coin intent}
        {--reference-price= : Synthetic price for base-quantity sizing rehearsal}
        {--step-size=0.001 : Synthetic base-quantity step size}
        {--min-qty=0.001 : Synthetic minimum base quantity}
        {--min-notional=5 : Synthetic minimum USDT notional}';

    protected $description = 'Offline manual-coin OPEN/Scale-In/CLOSE/REVERSE and SLTP/copier boundary preview; no order, exchange call, or DB write.';

    public function handle(
        BotManualCoinOrderRehearsalService $rehearsal,
        BotManualCoinAutomationBoundaryService $automation,
        BotManualCoinCopyRoutePreviewService $copy
    ): int {
        $id = filter_var($this->argument('intent_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $intent = $id ? BotManualCoinTradeIntent::query()->with(['allocation.exchangeApiKey.exchange', 'position'])->find($id) : null;
        if (!$intent || !$intent->allocation) {
            $this->error('Intent or allocation not found; no changes made.');
            return self::FAILURE;
        }
        $price = $this->option('reference-price');
        $market = $price === null ? [] : [
            'price' => $price,
            'symbol_info' => [
                'symbol' => (string) $intent->symbol,
                'filters' => [
                    ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => $this->option('step-size'), 'minQty' => $this->option('min-qty')],
                    ['filterType' => 'MIN_NOTIONAL', 'minNotional' => $this->option('min-notional')],
                ],
            ],
        ];
        $output = [
            'order_rehearsal' => $rehearsal->rehearse($intent, $market),
            'automation_boundary' => $automation->inspect($intent->allocation, $intent->position),
            'copy_routing_preview' => $copy->inspect($intent->allocation),
        ];
        $this->line((string) json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        $this->warn('OFFLINE ONLY — No exchange query, order submission, SL/TP action, copier job, or database modification.');
        return self::SUCCESS;
    }
}
