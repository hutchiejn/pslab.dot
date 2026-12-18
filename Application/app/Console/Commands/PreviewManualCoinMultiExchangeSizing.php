<?php

namespace App\Console\Commands;

use App\Services\TradingBots\BotManualCoinMultiExchangeSizingService;
use Illuminate\Console\Command;
use Throwable;

/** Pure offline metadata worksheet; never resolves an exchange account/adapter. */
final class PreviewManualCoinMultiExchangeSizing extends Command
{
    protected $signature = 'bots:preview-manual-coin-multi-exchange
        {exchange : binance, bybit, bitget, okx, kucoin}
        {symbol : Canonical USDT Futures symbol}
        {market_file : Operator-supplied adapter symbolInfo JSON snapshot}
        {--action=open_long : open_long/open_short/scale_in/close/reverse}
        {--direction=long : long/short}
        {--margin= : Synthetic margin in USDT}
        {--leverage=1 : Synthetic leverage}
        {--reference-price= : Synthetic price}
        {--local-position-quantity= : Local base-asset position quantity for CLOSE}
        {--exchange-position-quantity= : Signed base-asset exposure, unverified}';

    protected $description = 'Offline five-exchange Futures market-sizing preview (NO network, DB, or orders).';

    public function handle(BotManualCoinMultiExchangeSizingService $service): int
    {
        $path = (string) $this->argument('market_file');
        if (!is_file($path) || !is_readable($path) || filesize($path) > 65536) {
            $this->error('Missing, unreadable or oversized market metadata file.');
            return self::FAILURE;
        }
        try {
            $metadata = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($metadata) || array_is_list($metadata)) {
                throw new \DomainException('Market metadata must be a JSON object.');
            }
            $leverage = filter_var((string) $this->option('leverage'), FILTER_VALIDATE_INT);
            if ($leverage === false) { throw new \DomainException('Invalid leverage.'); }
            $result = $service->preview(
                (string) $this->argument('exchange'),
                (string) $this->argument('symbol'),
                (string) $this->option('action'),
                (string) $this->option('direction'),
                (string) $this->option('margin'),
                $leverage,
                (string) $this->option('reference-price'),
                $metadata,
                ($this->option('local-position-quantity') === null ? null : (string) $this->option('local-position-quantity')),
                ($this->option('exchange-position-quantity') === null ? null : (string) $this->option('exchange-position-quantity'))
            );
            $this->line((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $this->warn('OFFLINE ONLY: supplied market data and position quantities are NOT authenticated; no submission permission.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('Offline cross-exchange sizing blocked: ' . $exception->getMessage());
            return self::FAILURE;
        }
    }
}
