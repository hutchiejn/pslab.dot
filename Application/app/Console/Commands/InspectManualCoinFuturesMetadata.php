<?php

namespace App\Console\Commands;

use App\Services\Exchanges\Support\ManualCoinFuturesMetadataAssessor;
use Illuminate\Console\Command;
use Throwable;

/** Pure offline market-metadata assessment. No adapter, DB, credentials or network. */
final class InspectManualCoinFuturesMetadata extends Command
{
    protected $signature = 'bots:inspect-manual-coin-futures-metadata
        {exchange : Binance, Bybit, Bitget, OKX or KuCoin}
        {symbol : Canonical USDT Futures symbol}
        {market_file : Operator-supplied normalized symbolInfo JSON file}';

    protected $description = 'Inspect five-exchange market metadata completeness offline (no trades or exchange calls).';

    public function handle(ManualCoinFuturesMetadataAssessor $assessor): int
    {
        $path = (string) $this->argument('market_file');
        if (!is_file($path) || !is_readable($path) || filesize($path) > 65536) {
            $this->error('Metadata file missing, unreadable or larger than 64 KiB.');
            return self::FAILURE;
        }
        try {
            $snapshot = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($snapshot) || array_is_list($snapshot)) {
                throw new \DomainException('Expected a JSON object from adapter symbolInfo().');
            }
            $report = $assessor->inspect(
                (string) $this->argument('exchange'),
                (string) $this->argument('symbol'),
                $snapshot
            );
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $this->warn('OFFLINE SNAPSHOT ONLY: completeness never authorizes LIVE/DEMO trading or proves API/account status.');
            return $report['metadata_fields_complete'] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Market metadata inspection blocked: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
