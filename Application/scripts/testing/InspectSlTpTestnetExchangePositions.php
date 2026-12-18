<?php

/**
 * Phase 13 operator diagnostic. READ-ONLY at exchange level (GET position only).
 * Does not dispatch work, mutate trading records, create/revoke runs, or issue orders.
 * Laravel and adapter bootstrapping may still touch incidental caches/logs.
 *
 * Scope-only:
 *   php scripts/testing/InspectSlTpTestnetExchangePositions.php
 *
 * Authenticated position GET, after separately confirming Bitget demo credentials:
 *   php scripts/testing/InspectSlTpTestnetExchangePositions.php --query-positions --bitget-demo-confirmed
 *
 * For operator review; never evidence by itself that all positions/orders are flat.
 */

declare(strict_types=1);

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Bitget\Adapters\BitgetFuturesAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\SlTpExecutionIsolation;
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 2);
if (!is_file($root . '/vendor/autoload.php') || !is_file($root . '/bootstrap/app.php')) {
    fwrite(STDERR, "Run this script from the extracted application directory with Composer dependencies installed.\n");
    exit(1);
}

require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$queryPositions = in_array('--query-positions', $argv, true);
$bitgetDemoConfirmed = in_array('--bitget-demo-confirmed', $argv, true);
$knownFlags = ['--query-positions', '--bitget-demo-confirmed'];
foreach (array_slice($argv, 1) as $flag) {
    if (!in_array($flag, $knownFlags, true)) {
        fwrite(STDERR, "Unsupported option. Only --query-positions and --bitget-demo-confirmed are allowed.\n");
        exit(1);
    }
}

$report = [
    'purpose' => 'phase13_read_only_testnet_exchange_position_snapshot',
    'bot_id' => SlTpExecutionIsolation::BOT_ID,
    'queried_exchange' => false,
    'position_query_only' => true,
    'all_positions_verified' => false,
    'open_regular_orders_verified' => false,
    'open_conditional_orders_verified' => false,
    'bitget_demo_credentials_verified_by_script' => false,
    'deployment_authorized' => false,
    'targets' => [],
];

try {
    $bot = Bot::query()->findOrFail(SlTpExecutionIsolation::BOT_ID);
    if ($bot->is_live) {
        throw new RuntimeException('Bot is marked LIVE; exchange queries blocked.');
    }
    $symbol = strtoupper(trim((string) $bot->symbol));
    if (!preg_match('/^[A-Z0-9]{4,30}$/', $symbol)) {
        throw new RuntimeException('Bot symbol is not a valid single futures symbol.');
    }
    $report['symbol'] = $symbol;

    $scopes = app(SlTpExecutionIsolation::class)->approvedTargets();
    if (count($scopes) !== 2 || array_keys($scopes) !== [9, 10]) {
        throw new RuntimeException('The fixed Phase 13 target set no longer matches the expected scope.');
    }

    $validated = [];
    foreach ($scopes as $targetId => $expected) {
        $target = BotExecutionTarget::query()->find($targetId);
        if (!$target
            || (int) $target->bot_id !== (int) $bot->id
            || (int) $target->exchange_api_key_id !== (int) $expected['exchange_api_key_id']
        ) {
            throw new RuntimeException('A target does not belong to the approved bot/account scope.');
        }
        $account = ExchangeApiKey::query()->with('exchange')->find($expected['exchange_api_key_id']);
        if (!$account || $account->is_live || !$account->exchange instanceof Exchange) {
            throw new RuntimeException('The expected TESTNET account is missing or marked LIVE.');
        }
        if ($account->exchange->driverKey() !== $expected['driver']
            || $account->exchange->marketType() !== Exchange::MARKET_TYPE_FUTURES
            || ($expected['mode'] ?? null) !== 'testnet'
        ) {
            throw new RuntimeException('The saved account exchange driver or market is not approved.');
        }
        $adapter = app(ExchangeManager::class)->forAccount($account);
        $classIsExpected = match ($expected['driver']) {
            Exchange::DRIVER_BINANCE_FUTURES => $adapter instanceof BinanceFuturesAdapter,
            Exchange::DRIVER_BITGET_FUTURES => $adapter instanceof BitgetFuturesAdapter,
            default => false,
        };
        if (!$classIsExpected || !$adapter instanceof VerifiesTestnetEndpoint) {
            throw new RuntimeException('The resolved adapter is not an approved TESTNET Futures adapter.');
        }
        $adapter->assertTestnetEndpoint($account); // No HTTP request.
        $validated[] = [
            'id' => $targetId,
            'driver' => $expected['driver'],
            'enabled' => (bool) $target->enabled,
            'account' => $account,
            'adapter' => $adapter,
        ];
    }

    if ($queryPositions && !$bitgetDemoConfirmed) {
        throw new RuntimeException('Use --bitget-demo-confirmed only after independently verifying that account 6 has DEMO-only Bitget API credentials.');
    }

    foreach ($validated as $scope) {
        $out = [
            'target_id' => $scope['id'],
            'driver' => $scope['driver'],
            'target_enabled' => $scope['enabled'],
            'saved_account_testnet_flag' => true,
            'approved_adapter_and_endpoint' => true,
            'position_get' => $queryPositions ? 'pending' : 'not_requested',
            'reported_symbol_quantity_sample' => null,
        ];

        if ($queryPositions) {
            // The ONLY authenticated exchange operation in this script.
            // Both audited adapter implementations use HTTP GET for position().
            $response = $scope['adapter']->position($scope['account'], $symbol);
            $quantity = data_get($response, 'data.normalized_position.quantity');

            if ($scope['driver'] === Exchange::DRIVER_BINANCE_FUTURES) {
                // Diagnostic *metadata* only. Never print the raw response, signed
                // request, transport exception text, account fields, or API message.
                $raw = is_array($response['raw'] ?? null) ? $response['raw'] : [];
                $payload = $raw['data'] ?? null;
                $httpStatus = $raw['http_status'] ?? null;
                $errorCode = is_array($payload) ? ($payload['code'] ?? null) : null;
                $safeCode = null;
                if ((is_int($errorCode) || (is_string($errorCode) && preg_match('/^-?[0-9]{1,8}$/D', $errorCode) === 1))) {
                    $safeCode = (int) $errorCode;
                }
                $rows = is_array($payload) && array_is_list($payload) ? $payload : null;
                $matchingRows = $rows === null ? null : count(array_filter(
                    $rows,
                    static fn ($row): bool => is_array($row) && strtoupper((string) ($row['symbol'] ?? '')) === $symbol
                ));
                $responseOk = ($raw['ok'] ?? false) === true;
                $out['binance_diagnostic'] = [
                    'http_status' => is_int($httpStatus) && $httpStatus >= 100 && $httpStatus <= 599 ? $httpStatus : null,
                    'exchange_error_code' => $safeCode,
                    'returned_position_row_count' => $rows === null ? null : count($rows),
                    'matching_symbol_row_count' => $matchingRows,
                    'category' => !$responseOk
                        ? ((is_int($httpStatus) && $httpStatus >= 400) ? 'http_error' : 'request_or_transport_failure')
                        : ($matchingRows === 0 ? 'no_symbol_row_in_successful_response'
                            : (!is_numeric($quantity) ? 'normalized_position_missing' : 'position_sample_available')),
                ];
            }

            if (($response['ok'] ?? false) !== true || !is_numeric($quantity)) {
                $out['position_get'] = 'failed_or_incomplete';
                $report['targets'][] = $out;
                continue;
            }
            $out['position_get'] = 'ok';
            $out['reported_symbol_quantity_sample'] = (float) $quantity;
        }

        $report['targets'][] = $out;
    }
    $report['queried_exchange'] = $queryPositions;
    $report['note'] = 'Sampled position() data are NOT complete account-wide inventory. Verify every open/hedged position, normal order and conditional/algo order in both exchange DEMO/TESTNET interfaces.';
    $failed = array_filter($report['targets'], static fn (array $r): bool => $r['position_get'] === 'failed_or_incomplete');
    $report['status'] = $failed === [] ? 'completed_with_limitations' : 'needs_review';
} catch (Throwable) {
    // Do not print exception messages: SDK/HTTP errors can include sensitive data.
    $report['status'] = 'blocked';
    $report['reason'] = 'Scope, configuration or safety validation failed. Investigate locally without publishing credentials or raw HTTP responses.';
}

fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
exit($report['status'] === 'completed_with_limitations' ? 0 : 1);
