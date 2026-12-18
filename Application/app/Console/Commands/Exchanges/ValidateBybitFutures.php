<?php

namespace App\Console\Commands\Exchanges;

use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bybit\BybitFuturesValidationService;
use Illuminate\Console\Command;

class ValidateBybitFutures extends Command
{
    protected $signature = 'exchanges:validate-bybit-futures
        {account : Exchange API key ID to validate}
        {--symbol=BTCUSDT : Bybit Futures symbol to validate}
        {--allow-live-read-only : Permit read-only validation against a live account}';

    protected $description = 'Run read-only Bybit Futures validation checks before enabling the exchange.';

    public function __construct(private BybitFuturesValidationService $validationService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $account = ExchangeApiKey::query()
            ->with('exchange')
            ->find($this->argument('account'));

        if (!$account) {
            $this->error('Exchange API key was not found.');

            return self::FAILURE;
        }

        if (!$account->exchange || $account->exchange->driverKey() !== Exchange::DRIVER_BYBIT_FUTURES) {
            $this->error('The selected API key is not a Bybit Futures account.');

            return self::FAILURE;
        }

        if ($account->is_live && !$this->option('allow-live-read-only')) {
            $this->error('Refusing live Bybit validation by default. Use --allow-live-read-only only for deliberate read-only checks.');

            return self::FAILURE;
        }

        $symbol = strtoupper(trim((string) $this->option('symbol')));
        $result = $this->validationService->validate($account, $symbol);
        $checks = $result['checks'] ?? [];

        $this->table(
            ['Check', 'Status', 'Message'],
            array_map(fn (array $check): array => [
                $check['label'] ?? $check['key'],
                strtoupper((string) ($check['status'] ?? 'unknown')),
                $check['message'] ?? '',
            ], $checks)
        );

        if (($result['ok'] ?? false) !== true) {
            $this->error('Bybit Futures validation did not pass.');

            return self::FAILURE;
        }

        $this->info('Bybit Futures read-only validation passed. Manual order validation is still required before live enablement.');

        return self::SUCCESS;
    }
}
