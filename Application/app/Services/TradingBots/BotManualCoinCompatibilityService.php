<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Services\Exchanges\ExchangeManager;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** One authenticated configuration snapshot per allocation. No trading or configuration writes. */
final class BotManualCoinCompatibilityService
{
    public function __construct(
        private ExchangeManager $exchanges,
        private BotSettingsService $settings,
        private BotManualCoinTargetService $targets,
    ) {}

    public static function supports(BotManualCoinTarget $allocation): bool
    {
        return $allocation->exchangeApiKey?->is_live === false
            && in_array($allocation->exchangeApiKey->exchange?->driverKey(), [
                'binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures',
            ], true);
    }

    public function review(Bot $bot, BotManualCoinTarget $allocation): array
    {
        abort_unless((int) $allocation->bot_id === (int) $bot->id, 404);
        $allocation->loadMissing('exchangeApiKey.exchange');
        $account = $allocation->exchangeApiKey;
        abort_unless($account && (int) $account->user_id === (int) $bot->user_id, 404);

        $snapshot = [
            'allocation_id' => (int) $allocation->id,
            'account_id' => (int) $account->id,
            'symbol' => (string) $allocation->symbol,
            'saved_leverage' => (int) $allocation->leverage,
        ];
        $unavailable = ['margin_mode' => null, 'position_mode' => null, 'leverage' => []];
        if (!self::supports($allocation)) {
            return $snapshot + $unavailable + ['status' => 'Unsupported', 'details' => ['Only supported USDT Futures DEMO accounts can be checked.']];
        }

        $policy = $this->settings->manualCoinDemoSettings();
        if (!$policy['demo_enabled'] || !in_array((int) $bot->user_id, $policy['operator_ids'], true)
            || !in_array((int) $account->id, $policy['account_ids'], true)) {
            return $snapshot + $unavailable + ['status' => 'Unverified', 'details' => ['Compatibility checks require an authorized DEMO operator and account.']];
        }

        $eligible = $this->targets->eligibleAccounts($bot)->firstWhere('id', (int) $account->id);
        if (DB::transactionLevel() !== 0 || !$eligible
            || !preg_match('/^[A-Z0-9]{2,20}USDT$/D', $snapshot['symbol'])
            || $snapshot['saved_leverage'] < 1 || $snapshot['saved_leverage'] > 125
            || !in_array($snapshot['symbol'], $this->targets->availableSymbolsForAccounts(collect([$eligible]))[$account->id] ?? [], true)) {
            return $snapshot + $unavailable + ['status' => 'Unverified', 'details' => ['An eligible bot account, allowed USDT symbol and valid saved leverage are required.']];
        }

        try {
            $client = $this->exchanges->manualCoinDemoForAccount($account);
        } catch (DomainException|InvalidArgumentException) {
            return $snapshot + $unavailable + ['status' => 'Unsupported', 'details' => ['This DEMO configuration reader is unavailable.']];
        }
        try {
            return $snapshot + $client->configurationCompatibility($account, $snapshot['symbol'], (string) $snapshot['saved_leverage']);
        } catch (DomainException $error) {
            // Dedicated readers and native identity guards produce sanitized messages.
            return $snapshot + $unavailable + ['status' => 'Unverified', 'details' => [$error->getMessage()]];
        }
    }

    /** Returns true only for a freshly checked DEMO OPEN. No persisted preview is trusted. */
    public function assertOpenCompatible(Bot $bot, BotManualCoinTarget $allocation): bool
    {
        abort_unless((int) $allocation->bot_id === (int) $bot->id, 404);
        $allocation->loadMissing('exchangeApiKey.exchange');
        if (!self::supports($allocation)) {
            return false;
        }

        if (BotManualCoinTradeIntent::query()->where('bot_id', $bot->id)
            ->whereIn('status', BotManualCoinTradeIntent::UNRESOLVED_STATUSES)->exists()) {
            throw ValidationException::withMessages([
                'action' => 'An unresolved manual coin intent already exists. No new intent was created.',
            ]);
        }

        $report = $this->review($bot, $allocation);
        if ($report['status'] !== 'Match') {
            $reported = [];
            foreach ($report['leverage'] as $scope => $value) {
                $reported[] = ucfirst($scope).' '.($value === null ? 'unverified' : $value.'x');
            }
            throw ValidationException::withMessages([
                'action' => sprintf('%s on DEMO account #%d. Saved leverage %dx. %s%s Review the allocation in Multi-Coin Manager. No trade intent was created.',
                    $report['symbol'], $report['account_id'], $report['saved_leverage'],
                    $reported ? 'Exchange leverage: '.implode(', ', $reported).'. ' : '', implode(' ', $report['details'])),
            ]);
        }

        return true;
    }
}
