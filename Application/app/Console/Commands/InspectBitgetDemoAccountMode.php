<?php

namespace App\Console\Commands;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead;
use Illuminate\Console\Command;
use Throwable;

/** Diagnostic only: two signed GET requests, no submission, no state changes. */
final class InspectBitgetDemoAccountMode extends Command
{
    protected $signature = 'bots:inspect-bitget-demo-account-mode
        {account_id : Existing non-LIVE Bitget API account ID}
        {--symbol=BTCUSDT : Existing USDT Futures instrument to inspect}
        {--query-remote : Explicitly authorize two signed, read-only DEMO account GETs}';

    protected $description = 'Read-only comparison of Bitget Classic posMode and UTA holdMode; never authorizes trading.';

    public function handle(ManualCoinAuthenticatedDemoRead $http): int
    {
        $id = filter_var($this->argument('account_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $symbol = strtoupper(trim((string) $this->option('symbol')));
        if (!$id || !preg_match('/^[A-Z0-9]{2,20}USDT$/D', $symbol)) {
            $this->error('An existing account ID and a canonical USDT Futures symbol are required.');
            return self::FAILURE;
        }

        $account = ExchangeApiKey::query()->with('exchange')->find($id);
        if (!$account || $account->is_live !== false || $account->exchange?->driverKey() !== 'bitget_futures') {
            $this->error('Explicit configured Bitget non-LIVE account required. No remote request was made.');
            return self::FAILURE;
        }

        $report = [
            'exchange_account_id' => (int) $account->id,
            'environment' => 'DEMO_CONFIGURED',
            'product_type' => 'USDT-FUTURES',
            'symbol' => $symbol,
            'classic_get' => 'NOT_REQUESTED',
            'classic_pos_mode' => 'UNKNOWN',
            'uta_get' => 'NOT_REQUESTED',
            'uta_account_mode' => 'UNKNOWN',
            'uta_hold_mode' => 'UNKNOWN',
            'assessment' => 'NO_REMOTE_EVIDENCE',
            'read_only' => true,
            'orders_submitted' => 0,
            'certifies_trading' => false,
        ];
        if (!$this->option('query-remote')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->warn('No remote request made. Add --query-remote to authorize the two signed GET diagnostics only.');
            return self::FAILURE;
        }

        try {
            $classic = $http->get($account, 'bitget_futures', '/api/v2/mix/account/account', [
                'symbol' => $symbol, 'productType' => 'USDT-FUTURES', 'marginCoin' => 'USDT',
            ]);
            $report['classic_get'] = 'SUCCESS';
            $report['classic_pos_mode'] = self::mode($classic['posMode'] ?? null);
        } catch (Throwable) {
            $report['classic_get'] = 'FAILED';
        }

        try {
            $uta = $http->get($account, 'bitget_futures', '/api/v3/account/settings');
            $report['uta_get'] = 'SUCCESS';
            $report['uta_account_mode'] = in_array($uta['accountMode'] ?? null,
                ['unified', 'hybrid', 'upgrading', 'switching'], true) ? $uta['accountMode'] : 'UNKNOWN';
            $report['uta_hold_mode'] = self::mode($uta['holdMode'] ?? null);
        } catch (Throwable) {
            $report['uta_get'] = 'FAILED';
        }

        $report['assessment'] = self::assess($report['classic_pos_mode'], $report['uta_hold_mode']);
        $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->warn('READ ONLY. Different account API families are not interchangeable. Do not retry, submit, or change the pending intent.');
        return self::FAILURE; // Deliberately never marks the trade as certified.
    }

    public static function mode(mixed $value): string
    {
        return in_array($value, ['one_way_mode', 'hedge_mode'], true) ? $value : 'UNKNOWN';
    }

    public static function assess(string $classic, string $uta): string
    {
        if ($classic === 'UNKNOWN') { return 'CLASSIC_MODE_UNVERIFIED'; }
        if ($classic === 'hedge_mode' && $uta === 'one_way_mode') { return 'CLASSIC_UTA_CONTEXT_DISAGREE'; }
        if ($classic === 'one_way_mode' && $uta === 'hedge_mode') { return 'CLASSIC_UTA_CONTEXT_DISAGREE'; }
        if ($classic === 'hedge_mode') { return 'CLASSIC_STILL_HEDGE'; }
        if ($uta === 'one_way_mode') { return 'BOTH_REPORT_ONE_WAY_UNCERTIFIED'; }
        if ($uta === 'hedge_mode') { return 'CLASSIC_ONE_WAY_UTA_HEDGE'; }
        return 'CLASSIC_ONE_WAY_UTA_UNVERIFIED';
    }
}
