<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinTradeIntent;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bitget\BitgetManualCoinPermissionLeverageGuard as Guard;
use App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead as Read;
use Illuminate\Console\Command;
use Throwable;

/** Read-only comparison of saved intent leverage with Bitget DEMO Classic GET evidence. */
final class InspectBitgetDemoPermissionLeverage extends Command
{
    protected $signature = 'bots:inspect-bitget-demo-permission-leverage
        {intent_id : ID of an existing prepared Bitget DEMO trade intent}
        {--query-remote : Explicitly request two signed read-only account GETs}';

    protected $description = 'Inspect Bitget DEMO futures permission and both isolated leverages without trading.';

    public function handle(Read $http): int
    {
        $id = filter_var($this->argument('intent_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            $this->error('A valid prepared trade-intent ID is required.');
            return self::FAILURE;
        }
        $intent = BotManualCoinTradeIntent::query()->find($id);
        $account = $intent ? ExchangeApiKey::query()->with('exchange')->find($intent->exchange_api_key_id) : null;
        if (!$intent || $intent->status !== BotManualCoinTradeIntent::STATUS_PREPARED
            || !$account || $account->is_live !== false || $account->exchange?->driverKey() !== 'bitget_futures'
            || !preg_match('/^[A-Z0-9]{2,20}USDT$/D', (string) $intent->symbol)) {
            $this->error('Existing prepared Bitget non-LIVE USDT Futures intent required. No remote request made.');
            return self::FAILURE;
        }
        $report = [
            'trade_intent_id' => (int) $intent->id,
            'exchange_account_id' => (int) $account->id,
            'symbol' => $intent->symbol,
            'permission_get' => 'NOT_REQUESTED',
            'account_get' => 'NOT_REQUESTED',
            'futures_order_permission' => 'UNVERIFIED',
            'isolated_long_leverage' => 'UNVERIFIED',
            'isolated_short_leverage' => 'UNVERIFIED',
            'read_only' => true,
            'orders_submitted' => 0,
            'certifies_trading' => false,
        ];
        if (!$this->option('query-remote')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->warn('No remote requests made. Add --query-remote for two signed DEMO account GETs only.');
            return self::FAILURE;
        }

        $permissions = null;
        $configuration = null;
        try {
            $permissions = $http->get($account, 'bitget_futures', '/api/v2/spot/account/info');
            $report['permission_get'] = 'SUCCESS';
        } catch (Throwable) {
            $report['permission_get'] = 'FAILED';
        }
        try {
            $configuration = $http->get($account, 'bitget_futures', '/api/v2/mix/account/account', [
                'productType' => 'USDT-FUTURES', 'symbol' => $intent->symbol, 'marginCoin' => 'USDT',
            ]);
            $report['account_get'] = 'SUCCESS';
        } catch (Throwable) {
            $report['account_get'] = 'FAILED';
        }
        if ($permissions !== null && $configuration !== null) {
            $states = Guard::diagnose($permissions, $configuration, (string) $intent->leverage);
            $report['futures_order_permission'] = $states['futures_order_permission'];
            $report['isolated_long_leverage'] = $states['isolated_long_leverage'];
            $report['isolated_short_leverage'] = $states['isolated_short_leverage'];
        }
        $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->warn('READ ONLY. This never certifies trading. Do not submit, cancel, reconcile, or retry the prepared intent.');
        return self::FAILURE;
    }
}
