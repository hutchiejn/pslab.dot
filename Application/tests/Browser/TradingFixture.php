<?php

use App\Jobs\RefreshBotDashboardMetrics;
use App\Jobs\SyncClosedBotPosition;
use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\BotScheduledAction;
use App\Models\BotShare;
use App\Models\BotWebhookEvent;
use App\Models\SymbolPrice;
use App\Models\UserBotDashboardMetric;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotSlTpService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ProcessUtils;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\Concerns\UsesMinimalTradingBotSchema;

$local = getenv('PSLAB_TRADING_QA_LOCAL') === '1';
$ci = !$local && PHP_OS_FAMILY === 'Linux' && getenv('GITHUB_ACTIONS') === 'true';
$postman = $local && getenv('PSLAB_TRADING_QA_POSTMAN') === '1';
if (!$local) {
    require dirname(__DIR__).'/Isolation/preflight.php';
}

$root = str_replace('\\', '/', dirname(__DIR__, 2));
$directory = realpath(getenv('PSLAB_TRADING_QA_DIR') ?: '');
$base = getenv('PSLAB_TRADING_QA_URL') ?: '';
$token = getenv('PSLAB_TRADING_QA_TOKEN') ?: '';
if (!in_array(PHP_SAPI, ['cli', 'cli-server'], true)
    || !$directory || !str_starts_with(basename($directory), 'pslab-trading-')
    || !preg_match('~^http://127\.0\.0\.1:[0-9]+$~', $base)
    || !preg_match('/^[a-f0-9]{32}$/', $token)) {
    throw new RuntimeException('Start this isolated fixture with the trading QA runner.');
}

$mode = PHP_SAPI === 'cli' ? ($argv[1] ?? '') : null;
if ($mode !== null && !in_array($mode, ['seed', 'schedule', 'schedule:work', 'schedule:run', 'scheduled-command', 'sltp', 'tinker', 'process-copy', 'accounting-worker'], true)) {
    throw new RuntimeException('Unknown trading QA command.');
}
if ($mode === 'schedule:work') {
    // The worker's minute ticks must launch this isolated bootstrap as well.
    define('ARTISAN_BINARY', __FILE__);
}
$seed = $mode === 'seed';
$database = $directory . '/trading.sqlite';
$sqliteTarget = $seed ? ':memory:' : $directory . DIRECTORY_SEPARATOR . 'trading.sqlite';
$scratch = realpath($local || $ci ? sys_get_temp_dir() : 'C:\\pslab-test\\tmp');
if ($local) {
    if (!$scratch || dirname($directory) !== $scratch
        || !is_file($directory.'/run-token') || !hash_equals($token, (string) file_get_contents($directory.'/run-token'))
        || php_ini_loaded_file() !== false || ini_get('allow_url_fopen')
        || function_exists('curl_exec') || function_exists('stream_socket_client') || function_exists('proc_open')
        || PDO::getAvailableDrivers() !== ['sqlite']
        || !in_array($mode, [null, 'seed', 'schedule', 'sltp', 'tinker', 'process-copy', 'accounting-worker'], true)) {
        throw new RuntimeException('Trading QA requires the disposable local fixture configuration.');
    }
} elseif (!$scratch || ($ci ? dirname($directory) !== $scratch : !str_starts_with($directory, $scratch . DIRECTORY_SEPARATOR))) {
    throw new RuntimeException('Trading QA requires a scratch directory in the isolated runner.');
}
$path = $mode === null ? parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
if ($mode === null && (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || !hash_equals($token, $_SERVER['HTTP_X_PSLAB_TRADING_QA'] ?? ''))) {
    http_response_code(404);
    return;
}
if ($path === '/__envkit/live-reload/events') {
    http_response_code(204);
    return;
}
if ($path === '/favicon.ico') {
    $path = '/images/favicon.ico';
}
if (preg_match('~^/(assets|images)/~', $path)) {
    foreach ([$root . '/public', dirname($root)] as $assetRoot) {
        $file = realpath($assetRoot . $path);
        if (!$file || !str_starts_with(str_replace('\\', '/', $file), $assetRoot . '/') || !is_file($file)) {
            continue;
        }
        $type = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'css' => 'text/css', 'js', 'mjs' => 'text/javascript', 'svg' => 'image/svg+xml',
            'png' => 'image/png', 'webp' => 'image/webp', 'jpg', 'jpeg' => 'image/jpeg',
            'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'ico' => 'image/x-icon',
            default => null,
        };
        if ($type) {
            header('Content-Type: ' . $type);
            header('Cache-Control: private, max-age=300');
            readfile($file);
            return;
        }
    }
    http_response_code(404);
    return;
}

foreach ([
    'APP_ENV' => $seed ? 'testing' : ($local ? 'browser-fixture' : 'local'),
    'APP_URL' => $base,
    'APP_KEY' => 'base64:' . base64_encode(hash('sha256', $token, true)),
    'APP_CONFIG_CACHE' => $directory . '/config.php',
    'APP_ROUTES_CACHE' => $directory . '/routes.php',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $sqliteTarget,
    'DATABASE_URL' => '',
    'CACHE_DRIVER' => 'array',
    'SESSION_DRIVER' => 'file',
    'QUEUE_CONNECTION' => 'database',
    'MAIL_MAILER' => 'array',
    'TELESCOPE_ENABLED' => 'false',
    'DEBUGBAR_ENABLED' => 'false',
    'BOT_SHOW_ONLY_EMAIL' => '',
    'VIEW_COMPILED_PATH' => $directory . '/views',
    'LOG_CHANNEL' => 'stderr',
    'APP_DEBUG' => 'false',
    'VR_COMPLETE' => 'true',
] as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
}
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
if ($local) {
    $app->useEnvironmentPath($directory);
    $app->useStoragePath($directory.'/storage');
    $app->addAbsoluteCachePathPrefix($directory.DIRECTORY_SEPARATOR);
    foreach (['APP_PACKAGES_CACHE' => 'packages.php', 'APP_SERVICES_CACHE' => 'services.php', 'APP_EVENTS_CACHE' => 'events.php'] as $key => $file) {
        $_ENV[$key] = $_SERVER[$key] = $directory.DIRECTORY_SEPARATOR.$file;
    }
}
Tests\Isolation\DatabaseGuard::sqliteBeforeProviders($app, $sqliteTarget, ($local || $ci) ? $directory : null);
Tests\Isolation\QueueResources::configureBeforeProviders($app, true);
Tests\Isolation\PrivateResources::configureBeforeProviders($app);
Tests\Isolation\ExternalTransports::restrictBeforeProviderBoot($app);
if ($local) {
    $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($directory): void {
        $app['config']->set('filesystems.disks.direct.root', $directory);
    });
}
$app->make(ConsoleKernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== $sqliteTarget) {
    throw new RuntimeException('Trading QA requires its disposable SQLite database.');
}
config(['session.files' => $directory . '/sessions', 'session.domain' => null, 'session.secure' => false]);
\Illuminate\Support\Facades\Http::preventStrayRequests();
if ($local && $mode === null) {
    Cache::forever('127.0.0.1', (object) ['country' => 'Other', 'countryCode' => 'Other']);
    Notification::fake();
}

if ($seed) {
    $fixture = new class {
        use UsesMinimalTradingBotSchema;

        public function create(string $root, bool $local, bool $postman): array
        {
            $this->bootMinimalTradingBotSchema();
            foreach ([
                '2026_03_26_120100_create_sales_notification_settings_table.php',
                '2026_07_21_130000_create_symbol_prices_table.php',
                '2026_08_17_000002_add_market_identity_to_symbol_prices.php',
                '2026_10_08_154445_create_cache_table.php',
                '2026_10_20_190000_add_multi_target_scheduled_action_scope.php',
                ...($local ? [
                    '2023_02_17_213506_create_generated_images_table.php',
                    '2026_08_19_000001_create_user_bot_dashboard_metrics_table.php',
                    '2026_08_19_000002_add_chart_data_to_user_bot_dashboard_metrics_table.php',
                ] : []),
            ] as $migration) {
                (require $root . '/database/migrations/' . $migration)->up();
            }
            DB::table('sales_notification_settings')->update(['is_enabled' => false]);
            DB::table('settings')->where('key', 'media')->update(['value' => json_encode([
                'dark_logo' => 'images/dark-logo.png', 'light_logo' => 'images/light-logo.png',
                'social_image' => 'images/dark-logo.png', 'favicon' => 'images/icon-logo.svg',
            ], JSON_THROW_ON_ERROR)]);

            $owner = $this->createSubscribedUser(['timezone' => 'Asia/Singapore', 'email_verified_at' => now()]);
            $owner->subscription->plan->update(['allow_bot_sharing' => true, 'multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 3]);
            $exchange = $this->createExchange();
            $primary = $this->createExchangeApiKey($owner, $exchange, ['name' => 'Primary QA Futures']);
            $secondary = $this->createExchangeApiKey($owner, $exchange, ['name' => 'Secondary QA Futures']);
            $bots = [];
            foreach (['manual' => 'BTCUSDT', 'scheduled' => 'ETHUSDT', 'clock' => 'LTCUSDT', 'target' => 'SOLUSDT',
                'rise' => 'XRPUSDT', 'fall' => 'ADAUSDT', 'take_profit' => 'BNBUSDT',
                'stop_loss' => 'DOGEUSDT', 'partial' => 'LINKUSDT',
                ...($local ? ['reconciliation' => 'AVAXUSDT'] : [])] as $name => $symbol) {
                $this->createSymbol($exchange, $symbol);
                $bot = $this->createBot($owner, $primary, ['name' => "Trading QA $name", 'symbol' => $symbol]);
                $bots[$name] = $bot->id;
                if ($name === 'partial') {
                    foreach ([$primary, $secondary] as $account) {
                        $bot->executionTargets()->create([
                            'exchange_api_key_id' => $account->id, 'investment_type' => 'Fixed',
                            'order_size' => 1000, 'leverage' => 10, 'enabled' => true,
                            'position_sync_state' => Bot::POSITION_SYNC_READY,
                        ]);
                    }
                }
            }

            $coinAccount = $this->createExchangeApiKey($owner, $exchange, ['name' => 'Coin Preferences QA']);
            $parent = $this->createBot($owner, $coinAccount, [
                'name' => 'Trading QA Coin Parent', 'trade_symbol_allowlist' => ['BTCUSDT', 'SOLUSDT'],
                'scale_in_enabled' => false, 'allow_copier_multi_exchange' => true,
            ]);
            $parent->executionTargets()->create([
                'exchange_api_key_id' => $coinAccount->id, 'investment_type' => 'Fixed',
                'order_size' => 1000, 'leverage' => 10, 'enabled' => true,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
            ]);
            $copier = $this->createSubscribedUser(['email_verified_at' => now()]);
            $copier->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
            $bybit = $this->createExchange(['name' => 'Bybit Futures', 'driver' => 'bybit_futures',
                'vendor' => 'bybit', 'market_type' => 'futures']);
            $this->createSymbol($bybit, 'BTCUSDT');
            $binanceTimestampAccount = null;
            $bybitTimestampAccount = null;
            if ($local) {
                $binanceTimestampAccount = $this->createExchangeApiKey($owner, $exchange, ['name' => 'Binance Timestamp QA']);
                $bots['binance_timestamp'] = $this->createBot($owner, $binanceTimestampAccount, [
                    'name' => 'Trading QA Binance Timestamp', 'symbol' => 'ETHUSDT',
                ])->id;
                $this->createSymbol($bybit, 'ETHUSDT');
                $bybitTimestampAccount = $this->createExchangeApiKey($owner, $bybit, ['name' => 'Bybit Timestamp QA']);
                $bots['bybit_timestamp'] = $this->createBot($owner, $bybitTimestampAccount, [
                    'name' => 'Trading QA Bybit Timestamp', 'symbol' => 'ETHUSDT',
                ])->id;
            }
            $copierAccount = $this->createExchangeApiKey($copier, $exchange, ['name' => 'Copier Binance Futures']);
            $this->createExchangeApiKey($copier, $bybit, ['name' => 'Copier Bybit Futures']);
            BotShare::query()->create([
                'parent_bot_id' => $parent->id, 'owner_user_id' => $owner->id,
                'share_code' => 'qa-coin-preferences', 'source' => 'manual', 'status' => 'active',
            ]);
            $bots['coin_parent'] = $parent->id;

            if ($postman) {
                $spot = $this->createExchange(['name' => 'Binance Spot']);
                $spotAccount = $this->createExchangeApiKey($owner, $spot);
                foreach ([
                    'adaptive' => ['ARBUSDT', 'oneway', $primary, $exchange],
                    'adaptive_short' => ['ATOMUSDT', 'oneway', $primary, $exchange],
                    'adaptive_copy' => ['FILUSDT', 'oneway', $primary, $exchange],
                    'adaptive_reverse' => ['SUIUSDT', 'reversal', $primary, $exchange],
                    'native' => ['UNIUSDT', 'oneway', $primary, $exchange],
                    'native_short' => ['AAVEUSDT', 'oneway', $primary, $exchange],
                    'native_copy' => ['OPUSDT', 'oneway', $primary, $exchange],
                    'native_reverse' => ['TRXUSDT', 'reversal', $primary, $exchange],
                    'strategy' => ['NEARUSDT', 'oneway', $primary, $exchange],
                    'spot' => ['DOTUSDT', 'oneway', $spotAccount, $spot],
                    'spot_native' => ['MATICUSDT', 'oneway', $spotAccount, $spot],
                ] as $name => [$symbol, $type, $account, $market]) {
                    $this->createSymbol($market, $symbol);
                    $bots[$name] = $this->createBot($owner, $account, [
                        'name' => "Postman QA {$name}",
                        'symbol' => $symbol,
                        'bot_type' => $type,
                        'leverage' => $market === $spot ? 1 : 10,
                        'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_PENDING,
                        'webhook_verified_at' => null,
                        'scale_in_enabled' => in_array($name, ['adaptive', 'native'], true),
                        'scale_in_mode' => 'fixed',
                        'scale_in_value' => 100,
                    ])->id;
                }
                foreach (['adaptive_copy' => 'FILUSDT', 'native_copy' => 'OPUSDT'] as $name => $symbol) {
                    $share = BotShare::query()->create([
                        'parent_bot_id' => $bots[$name], 'owner_user_id' => $owner->id,
                        'share_code' => 'qa-' . $name, 'source' => 'manual', 'status' => 'active',
                    ]);
                    $child = $this->createBot($copier, $copierAccount, [
                        'symbol' => $symbol, 'parent_bot_id' => $bots[$name], 'is_child_bot' => true, 'share_id' => $share->id,
                    ]);
                    BotCopier::query()->create([
                        'parent_bot_id' => $bots[$name], 'child_bot_id' => $child->id, 'share_id' => $share->id,
                        'copier_user_id' => $copier->id, 'status' => 'active', 'initial_margin' => 100, 'started_at' => now(),
                    ]);
                }
            }

            return ['owner' => $owner->id, 'copier' => $copier->id, 'bots' => $bots,
                'rejected_account' => $secondary->id, 'bybit_timestamp_account' => $bybitTimestampAccount?->id,
                'binance_timestamp_account' => $binanceTimestampAccount?->id];
        }
    };
    $ids = $fixture->create($root, $local, $postman);
    DB::connection()->getPdo()->exec('VACUUM INTO ' . DB::connection()->getPdo()->quote($database));
    file_put_contents($directory . '/fixtures.json', json_encode($ids, JSON_THROW_ON_ERROR));
    return;
}

if ($mode === 'schedule:work') {
    $input = new ArrayInput(['command' => 'schedule:work']);
    $input->setInteractive(false);
    exit($app->make(ConsoleKernel::class)->handle($input, new ConsoleOutput()));
}

$ids = json_decode(file_get_contents($directory . '/fixtures.json'), true, flags: JSON_THROW_ON_ERROR);
$app->make('auth')->guard()->onceUsingId(
    ($_SERVER['HTTP_X_PSLAB_TRADING_QA_ROLE'] ?? '') === 'copier' ? $ids['copier'] : $ids['owner']
);

$ledger = $directory . '/orders.jsonl';
$orders = fn () => is_file($ledger) ? array_map(fn ($row) => json_decode($row, true, flags: JSON_THROW_ON_ERROR), file($ledger, FILE_IGNORE_NEW_LINES)) : [];
$phaseFile = $directory.'/reconciliation-phase';
$phase = $local && is_file($phaseFile) ? file_get_contents($phaseFile) : null;
$isReconciliationClose = fn (array $row) => $local && $row['symbol'] === 'AVAXUSDT' && $row['reduce_only'];
$filledQuantity = fn (array $row) => $isReconciliationClose($row) && $phase === 'partial'
    ? $row['quantity'] / 2 : $row['quantity'];
$adapter = Mockery::mock(ExchangeAdapter::class);
$adapter->allows('position')->andReturnUsing(function ($account, $symbol) use ($orders, $filledQuantity, $ids) {
    $quantity = 0;
    foreach ($orders() as $row) {
        if ($row['account'] === $account->id && $row['symbol'] === $symbol && $row['status'] === 'FILLED') {
            $quantity += ($row['side'] === 'BUY' ? 1 : -1) * $filledQuantity($row);
        }
    }
    $quantity = round($quantity, 8);
    if ($quantity != 0 && $account->id === $ids['binance_timestamp_account']) {
        $serverTime = (int) (microtime(true) * 1000) + 8000;
        $responses = new MockHandler([
            new Response(400, [], '{"code":-1021,"msg":"Timestamp for this request is outside of the recvWindow."}'),
            function ($request) use ($serverTime) {
                if ($request->getUri()->getPath() !== '/fapi/v1/time' || $request->hasHeader('X-MBX-APIKEY')) {
                    throw new RuntimeException('Binance clock recovery must use the unsigned Futures time endpoint.');
                }

                return new Response(200, [], json_encode(['serverTime' => $serverTime], JSON_THROW_ON_ERROR));
            },
            function ($request) use ($symbol, $quantity, $serverTime) {
                parse_str($request->getUri()->getQuery(), $query);
                if ($request->getUri()->getPath() !== '/fapi/v3/positionRisk'
                    || (int) ($query['timestamp'] ?? 0) < $serverTime || ($query['recvWindow'] ?? '') !== '5000') {
                    throw new RuntimeException('The Binance position retry did not use the corrected timestamp and original window.');
                }

                return new Response(200, [], json_encode([[
                    'symbol' => $symbol, 'positionAmt' => (string) $quantity,
                    'entryPrice' => '50000', 'markPrice' => '50000',
                ]], JSON_THROW_ON_ERROR));
            },
        ]);
        $binance = new class(app(ExchangeSettingsService::class), new Client([
            'handler' => HandlerStack::create($responses),
            'http_errors' => false,
        ])) extends BinanceFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }
        };

        return $binance->position($account, $symbol);
    }

    if ($account->id === $ids['bybit_timestamp_account']) {
        $serverTime = (int) (microtime(true) * 1000) + 7697;
        $responses = new MockHandler([
            new Response(200, [], json_encode([
                'retCode' => 10002, 'retMsg' => 'request time exceeds window', 'time' => $serverTime,
            ], JSON_THROW_ON_ERROR)),
            function ($request) use ($symbol, $quantity, $serverTime) {
                $timestamp = (int) $request->getHeaderLine('X-BAPI-TIMESTAMP');
                if ($timestamp < $serverTime || $timestamp >= $serverTime + 1000
                    || $request->getHeaderLine('X-BAPI-RECV-WINDOW') !== '5000') {
                    throw new RuntimeException('The Bybit position retry did not use the corrected timestamp and original window.');
                }

                return new Response(200, [], json_encode(['retCode' => 0, 'result' => [
                    'list' => $quantity == 0 ? [] : [[
                        'symbol' => $symbol, 'size' => (string) abs($quantity), 'side' => $quantity > 0 ? 'Buy' : 'Sell',
                        'avgPrice' => '50000', 'markPrice' => '50000',
                    ]],
                ]], JSON_THROW_ON_ERROR));
            },
        ]);
        $bybit = new class(app(ExchangeSettingsService::class), new Client([
            'handler' => HandlerStack::create($responses),
        ])) extends BybitFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }
        };

        return $bybit->position($account, $symbol);
    }

    $row = ['symbol' => $symbol, 'positionSide' => 'BOTH', 'positionAmt' => (string) $quantity,
        'entryPrice' => '50000', 'markPrice' => '50000', 'unRealizedProfit' => '0'];
    return ['ok' => true, 'data' => $row, 'raw' => ['ok' => true, 'data' => $quantity == 0 ? [] : [$row]]];
});
$adapter->allows('symbolInfo')->andReturn(['filters' => [
    ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
    ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
]]);
$adapter->allows('latestPrice')->andReturn('50000');
$adapter->allows('changeLeverage')->andReturn(['ok' => true]);
$adapter->allows('supportsNativeProtectionOrders')->andReturn(false);
$adapter->allows('cancelOpenOrders')->andReturn(['ok' => true]);
$adapter->allows('closeOrderDetails')->andReturnUsing(function ($account, $symbol, $clientId, $exchangeId) use ($orders, $phase, $isReconciliationClose) {
    foreach ($orders() as $row) {
        if ($account->exchange->market_type === 'spot' && $row['account'] === $account->id && $row['symbol'] === $symbol
            && $row['client_order_id'] === $clientId && $row['exchange_order_id'] === $exchangeId && $row['status'] === 'FILLED') {
            $quote = $row['quantity'] * 50000;
            return ['ok' => true, 'status' => 'success', 'data' => [
                'client_order_id' => $clientId, 'exchange_order_id' => $exchangeId,
                'order_status' => 'FILLED', 'executed_qty' => $row['quantity'], 'price_exit' => 50000,
                'quote_qty' => $quote, 'fee_total' => $quote * 0.001, 'fee_asset' => 'USDT',
                'trades' => [['qty' => $row['quantity'], 'price' => 50000, 'quoteQty' => $quote,
                    'commission' => $quote * 0.001, 'commissionAsset' => 'USDT']],
            ]];
        }
        if (!$isReconciliationClose($row) || $row['account'] !== $account->id || $row['symbol'] !== $symbol
            || $row['client_order_id'] !== $clientId || $row['exchange_order_id'] !== $exchangeId) {
            continue;
        }
        if ($phase !== 'accounting') {
            return ['ok' => false, 'status' => 'pending', 'message' => 'Simulated close accounting is still pending.'];
        }
        $position = BotPosition::query()->where('close_client_order_id', $clientId)->sole();
        $openedAtMs = $position->created_at->getTimestamp() * 1000;

        return ['ok' => true, 'status' => 'success', 'data' => [
            'client_order_id' => $clientId, 'exchange_order_id' => $exchangeId,
            'order_status' => 'FILLED', 'executed_qty' => $row['quantity'], 'price_exit' => 51000,
            'closing_pnl' => 20.0, 'fee_total' => 0.6, 'fee_asset' => 'USDT',
            'funding_fee_total' => 4.6, 'net_pnl' => 24.0,
            'funding_fee_rows' => [
                ['time' => $openedAtMs - 1000, 'income' => 5.0],
                ['time' => $openedAtMs, 'income' => -0.4],
            ],
        ]];
    }
    return ['ok' => false, 'status' => 'unknown', 'message' => 'QA fill accounting is unavailable.'];
});
$orderResponse = fn (array $row) => ['ok' => true, 'data' => [
    'status' => $isReconciliationClose($row) && $phase === 'partial' ? 'PARTIALLY_FILLED' : 'FILLED',
    'executedQty' => (string) $filledQuantity($row), 'avgPrice' => $isReconciliationClose($row) ? '51000' : '50000',
    'orderId' => $row['exchange_order_id'], 'clientOrderId' => $row['client_order_id'],
]];
$adapter->allows('queryOrder')->andReturnUsing(function ($account, $symbol, $clientId) use ($orders, $orderResponse) {
    foreach ($orders() as $row) {
        if ($row['account'] === $account->id && $row['symbol'] === $symbol && $row['client_order_id'] === $clientId && $row['status'] === 'FILLED') {
            return $orderResponse($row);
        }
    }
    return ['ok' => false, 'status' => 'unknown', 'message' => 'No matching QA order.'];
});
$adapter->allows('placeMarketOrder')->andReturnUsing(function ($account, $order) use ($ids, $ledger, $orderResponse, $isReconciliationClose) {
    $rejected = $account->id === $ids['rejected_account'] && empty($order['reduce_only']);
    $row = [
        'account' => $account->id, 'symbol' => $order['symbol'], 'side' => strtoupper($order['side']),
        'quantity' => (float) $order['quantity'], 'reduce_only' => (bool) ($order['reduce_only'] ?? false),
        'client_order_id' => $order['client_order_id'], 'exchange_order_id' => $rejected ? null : 'sim-' . bin2hex(random_bytes(8)),
        'status' => $rejected ? 'REJECTED' : 'FILLED',
    ];
    file_put_contents($ledger, json_encode($row, JSON_THROW_ON_ERROR) . PHP_EOL, FILE_APPEND | LOCK_EX);
    if ($isReconciliationClose($row)) {
        throw new RuntimeException('Simulated timeout after the exchange accepted the close order.');
    }
    return $rejected ? ['ok' => false, 'http_status' => 400, 'status' => 'failed', 'message' => 'Insufficient balance.'] : $orderResponse($row);
});
$manager = Mockery::mock(ExchangeManager::class);
$manager->allows('forAccount')->withArgs(fn ($account) => !$account->is_live)->andReturn($adapter);
$app->instance(ExchangeManager::class, $manager);

if ($postman && preg_match('~^/__qa/postman/(templates|settle)/([a-z_]+)$~', $path, $match)) {
    $bot = Bot::findOrFail($ids['bots'][$match[2]] ?? null);
    header('Content-Type: application/json');
    if ($match[1] === 'templates') {
        $html = view('partials.trading-bots.webhook-setup', ['bot' => $bot])->render();
        $templates = [];
        foreach (['adaptive' => 'adaptiveTradingTemplate', 'native' => 'nativeTradingTemplate', 'strategy' => 'tradingTemplate'] as $name => $field) {
            if (!preg_match('~<textarea id="' . $field . $bot->id . '"[^>]*>(.*?)</textarea>~s', $html, $textarea)) {
                throw new RuntimeException("Missing rendered {$name} template.");
            }
            $templates[$name] = json_decode(htmlspecialchars_decode($textarea[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
        }
        echo json_encode([
            'webhook_path' => route('tradingview-bots.webhook', $bot->webhook_url, false),
            'symbol' => $bot->symbol . ($bot->exchangeApiKey->exchange->market_type === 'spot' ? '' : '.P'),
            'templates' => $templates,
        ], JSON_THROW_ON_ERROR);
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        return;
    }
    $exitCode = Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'bot-webhooks,bot-copy',
        '--stop-when-empty' => true, '--sleep' => 0, '--tries' => 1]);
    if ($exitCode !== 0) {
        throw new RuntimeException(Artisan::output());
    }
    $eventId = unhashid((string) ($_GET['event'] ?? ''))[0] ?? null;
    $event = $eventId ? BotWebhookEvent::query()->where('bot_id', $bot->id)->findOrFail($eventId) : null;
    echo json_encode([
        'event' => $event?->only(['status', 'status_message', 'action', 'position_type']),
        'orders' => array_values(array_filter($orders(), fn ($order) => $order['symbol'] === $bot->symbol)),
        'active_positions' => $bot->positions()->whereNull('price_exit')->whereNull('close_source')
            ->orderBy('id')->get(['id', 'type', 'contracts']),
        'copier_positions' => BotPosition::query()
            ->whereIn('bot_id', BotCopier::query()->where('parent_bot_id', $bot->id)->select('child_bot_id'))
            ->whereNull('price_exit')->whereNull('close_source')->orderBy('id')->pluck('type'),
        'scale_ins' => BotScaleInExecution::query()->where('bot_id', $bot->id)->where('status', 'filled')->count(),
        'verified' => $bot->fresh()->webhook_connection_status === Bot::WEBHOOK_CONNECTION_VERIFIED,
        'failed_jobs' => DB::table('failed_jobs')->count(),
    ], JSON_THROW_ON_ERROR);
    return;
}

if ($mode === 'scheduled-command') {
    if (isset($argv[2])) {
        Carbon::setTestNow(Carbon::createFromTimestampUTC((int) $argv[2]));
    }
    $exitCode = Artisan::call('bots:queue-scheduled-actions');
    echo Artisan::output();
    exit($exitCode);
}

if ($path === '/__qa/pages') {
    $parent = Bot::findOrFail($ids['bots']['coin_parent']);
    header('Content-Type: application/json');
    echo json_encode(array_map(fn ($id) => route('user.bots.show', Bot::findOrFail($id)), $ids['bots']) + [
        'coin_create' => route('user.bots.create'),
        'coin_edit' => route('user.bots.edit', $parent),
        'coin_invite' => route('copy-trade.show', ['shareCode' => 'qa-coin-preferences']),
        'coin_webhook' => route('tradingview-bots.webhook', $parent->webhook_url),
        'coin_webhook_id' => $parent->webhook_id,
        'dashboard' => route('user.dashboard.index'),
    ]);
    return;
}
if ($mode === 'process-copy') {
    exit(Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'bot-webhooks,bot-copy',
        '--stop-when-empty' => true, '--sleep' => 0, '--tries' => 1]));
}
if ($local && $mode === 'accounting-worker') {
    if ($phase === 'accounting') {
        // Move the test worker past the first job release without sleeping.
        Carbon::setTestNow(now()->addSeconds(15));
        if (($argv[2] ?? '') === 'replay') {
            $positionId = BotPosition::query()->where('bot_id', $ids['bots']['reconciliation'])->sole()->id;
            SyncClosedBotPosition::dispatch($positionId)->onConnection('database');
        }
    }
    RefreshBotDashboardMetrics::dispatch();
    $exitCode = Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default',
        '--stop-when-empty' => true, '--sleep' => 0]);
    echo json_encode([
        'queued' => DB::table('jobs')->where('queue', 'default')->orderBy('id')->pluck('attempts'),
        'failed' => DB::table('failed_jobs')->count(),
    ], JSON_THROW_ON_ERROR);
    exit($exitCode);
}
if (in_array($mode, ['schedule', 'schedule:run'], true)) {
    $scheduler = $app->make(Schedule::class);
    $clockArgument = '';
    if ($mode === 'schedule') {
        $bot = Bot::findOrFail($ids['bots'][$argv[2]] ?? null);
        $price = (float) ($argv[3] ?? 50000);
        $schedule = BotScheduledAction::where('bot_id', $bot->id)->latest('id')->firstOrFail();
        if (($argv[4] ?? '') === 'due' && $schedule->scheduled_at) {
            Carbon::setTestNow($schedule->scheduled_at->copy()->addMinute());
        }
        SymbolPrice::updateOrCreate(app(BotMarketPriceService::class)->identityForBot($bot), [
            'current_price' => $price, 'current_price_updated_at' => now(),
        ]);
        // Each fixture invocation is a separate simulated tick, including same-minute retries.
        $scheduler->useCache('array');
        $clockArgument = ' ' . now()->timestamp;
    }
    if ($local) {
        exit(Artisan::call('bots:queue-scheduled-actions'));
    }
    $event = collect($scheduler->events())->sole(fn ($task) => str_ends_with($task->command ?? '', ' bots:queue-scheduled-actions'));
    foreach ($scheduler->events() as $task) {
        if ($task !== $event) {
            $task->skip(fn () => true);
        }
    }
    $event->createMutexNameUsing($event->mutexName());
    // Route the child through the same guarded simulator bootstrap.
    // Symfony inherits the bootstrapped fixture environment on Linux. Reset
    // only its known overrides so the child must pass the original preflight.
    $event->command = ($ci ? 'env -u APP_CONFIG_CACHE -u DATABASE_URL APP_ENV=testing DB_DATABASE=:memory: ' : '')
        . ProcessUtils::escapeArgument(PHP_BINARY)
        . ' tests/Browser/TradingFixture.php scheduled-command' . $clockArgument;
    $event->appendOutputTo($directory . '/scheduled-command.log');
    $exitCode = Artisan::call('schedule:run');
    echo Artisan::output();
    if ($exitCode !== 0 || $event->exitCode !== 0) {
        throw new RuntimeException('The registered scheduled-actions command did not run successfully. '
            . (is_file($event->output) ? file_get_contents($event->output) : ''));
    }
    return;
}

if ($mode !== null) {
    $bot = $argv[2] === 'coin_copier'
        ? Bot::query()->where('user_id', $ids['copier'])->where('parent_bot_id', $ids['bots']['coin_parent'])->sole()
        : Bot::findOrFail($ids['bots'][$argv[2]] ?? null);
    if ($mode === 'sltp') {
        $price = (float) ($argv[3] ?? 50000);
        app(BotSlTpService::class)->evaluateSlTpWithPrice($bot, $price);
    }
    DB::statement('PRAGMA query_only = ON');
    $snapshot = fn () => [
        'positions' => $bot->positions()->orderBy('id')->get(['id', 'type', 'contracts', 'close_source', 'close_status', 'closing_data', 'sl_tp_config'])
            ->map(fn (BotPosition $position) => $position->only(['id', 'type', 'contracts', 'close_source', 'close_status', 'sl_tp_config'])
                + ['close_reason' => data_get($position->closing_data, 'close_reason')]),
        'executions' => BotOrderExecution::where('bot_id', $bot->id)->orderBy('id')
            ->get(['source', 'status', 'client_order_id', 'exchange_order_id']),
        'scale_ins' => BotScaleInExecution::where('bot_id', $bot->id)->orderBy('id')
            ->get(['bot_position_id', 'status', 'filled_quantity', 'client_order_id', 'exchange_order_id']),
        'schedules' => BotScheduledAction::where('bot_id', $bot->id)->orderBy('id')
            ->get(['id', 'action', 'trigger_type', 'user_timezone', 'status', 'failure_message', 'bot_position_id',
                'sl_tp_config', 'scheduled_at', 'executed_at']),
        'orders' => array_values(array_filter($orders(), fn ($order) => $order['symbol'] === $bot->symbol)),
    ] + ($local && $argv[2] === 'reconciliation' ? [
        'accounting' => $bot->positions()->firstOrFail()->only([
            'price_exit', 'pnl', 'gross_pnl', 'close_fee_amount', 'close_fee_asset', 'close_client_order_id',
            'close_exchange_order_id', 'close_sync_error', 'closing_data',
        ]),
        'close_history' => BotHistory::query()->where('bot_id', $bot->id)->where('name', 'manual_close_success')->pluck('pnl'),
        'totals' => $bot->only(['cumulative_pnl', 'total_trades', 'total_wins']),
        'dashboard' => UserBotDashboardMetric::query()->where('user_id', $bot->user_id)->first()?->only([
            'cumulative_pnl', 'total_trades', 'total_wins',
        ]),
    ] : []);
    if ($local) {
        echo json_encode($snapshot(), JSON_THROW_ON_ERROR);
        return;
    }
    $app->instance('trading.qa.snapshot', $snapshot);
    $exitCode = Artisan::call('tinker', ['--execute' => 'echo json_encode(app("trading.qa.snapshot")(), JSON_THROW_ON_ERROR);']);
    echo Artisan::output();
    exit($exitCode);
}
$kernel = $app->make(HttpKernel::class);
$request = Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
