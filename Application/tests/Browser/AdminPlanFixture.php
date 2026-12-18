<?php

use App\Console\Commands\SitemapGenerate;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Database\Seeders\SettingsTableSeeder;
use App\Models\Settings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\Isolation\DatabaseGuard;
use Tests\Isolation\ExternalTransports;
use Tests\Isolation\PrivateResources;
use Tests\Isolation\QueueResources;

$local = getenv('PSLAB_ADMIN_FORMS_LOCAL') === '1';
$ci = !$local && getenv('PSLAB_ADMIN_FORMS_CI') === '1' && PHP_OS_FAMILY === 'Linux';
$marketplace = $local && getenv('PSLAB_ADMIN_FORMS_MARKETPLACE') === '1';
$publicBot = $local && getenv('PSLAB_ADMIN_FORMS_PUBLIC_BOT') === '1';
$history = $local && getenv('PSLAB_ADMIN_FORMS_HISTORY') === '1';
$access = $local && getenv('PSLAB_ADMIN_FORMS_ACCESS') === '1';
$blogSilo = $local && getenv('PSLAB_ADMIN_FORMS_BLOG_SILO') === '1';
$billingMode = $local ? (getenv('PSLAB_ADMIN_FORMS_BILLING') ?: '') : '';
$billing = in_array($billingMode, ['1', 'coupons'], true);
if (!$local) {
    require dirname(__DIR__).'/Isolation/preflight.php';
}

$directory = realpath(getenv('PSLAB_ADMIN_FORMS_DIR') ?: '');
$scratch = realpath($local || $ci ? sys_get_temp_dir() : 'C:\\pslab-test\\tmp');
$token = getenv('PSLAB_ADMIN_FORMS_TOKEN') ?: '';
$origin = getenv('PSLAB_ADMIN_FORMS_ORIGIN') ?: '';
$command = PHP_SAPI === 'cli' ? ($argv[1] ?? '') : null;
if (!$directory || !$scratch || dirname($directory) !== $scratch || !str_starts_with(basename($directory), 'admin-forms-')
    || !preg_match('/^[a-f0-9]{32}$/D', $token) || !preg_match('~^http://127\.0\.0\.1:\d+$~D', $origin)
    || ($local && (PHP_SAPI !== 'cli' || (!in_array($command, ['seed', 'subscription', 'request'], true)
        && !($history && $command === 'history') && !($billing && $command === 'billing') && !($blogSilo && $command === 'sitemap'))
        || file_get_contents($directory.'/run-token') !== $token || php_ini_loaded_file() !== false
        || ini_get('allow_url_fopen') || function_exists('curl_exec') || function_exists('stream_socket_client')
        || PDO::getAvailableDrivers() !== ['sqlite']))
    || (!$local && PHP_SAPI !== 'cli-server' && !in_array($command, ['seed', 'subscription'], true)
        && !($ci && in_array($command, ['homepage-marketplace', 'auth-account'], true)))) {
    throw new RuntimeException('Start this fixture using the Playwright admin plan test.');
}

$database = $directory.DIRECTORY_SEPARATOR.'admin-forms.sqlite';
// CI-only fixture setup for checking visibility on two real guest homepage requests.
// The preflight, exact scratch path and loopback-origin checks above still apply.
if ($ci && $command === 'homepage-marketplace') {
    if (realpath($database) !== $database || !is_file($database) || is_link($database)) {
        throw new RuntimeException('The disposable database is missing.');
    }
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($input) || array_keys($input) !== ['enabled'] || !is_bool($input['enabled'])) {
        throw new RuntimeException('Expected a boolean marketplace fixture flag.');
    }
    $pdo = new PDO('sqlite:'.$database);
    $pdo->beginTransaction();
    $actions = json_decode($pdo->query("SELECT value FROM settings WHERE key = 'actions'")->fetchColumn(), true, flags: JSON_THROW_ON_ERROR);
    $previous = (bool) ($actions['marketplace_status'] ?? true);
    $actions['marketplace_status'] = (int) $input['enabled'];
    $update = $pdo->prepare("UPDATE settings SET value = ? WHERE key = 'actions'");
    $update->execute([json_encode($actions, JSON_THROW_ON_ERROR)]);
    if ($update->rowCount() !== 1) {
        throw new RuntimeException('The synthetic actions setting is missing or ambiguous.');
    }
    $pdo->commit();
    echo json_encode(['previous' => $previous, 'enabled' => $input['enabled']], JSON_THROW_ON_ERROR);
    return;
}

// Read only the one synthetic account created by the browser auth acceptance check.
if ($ci && $command === 'auth-account') {
    if (realpath($database) !== $database || !is_file($database) || is_link($database)) {
        throw new RuntimeException('The disposable database is missing.');
    }
    $pdo = new PDO('sqlite:'.$database);
    $pdo->exec('PRAGMA query_only = ON');
    $rows = $pdo->query("SELECT id, password FROM users WHERE email = 'auth-redesign@example.invalid'")->fetchAll(PDO::FETCH_ASSOC);
    $logs = (int) $pdo->query("SELECT COUNT(*) FROM user_logs INNER JOIN users ON users.id = user_logs.user_id WHERE users.email = 'auth-redesign@example.invalid'")->fetchColumn();
    echo json_encode([
        'count' => count($rows),
        'passwordMatches' => count($rows) === 1 && password_verify($token, $rows[0]['password']),
        'loginLogs' => $logs,
    ], JSON_THROW_ON_ERROR);
    return;
}

if (in_array($command, ['subscription', 'history', 'billing'], true)) {
    if (realpath($database) !== $database) {
        throw new RuntimeException('The disposable database is missing.');
    }
    $pdo = new PDO('sqlite:'.$database);
    $pdo->exec('PRAGMA query_only = ON');
    $snapshot = match ($command) {
        'subscription' => $pdo->query('SELECT * FROM subscriptions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        'history' => [
            'imported' => $pdo->query('SELECT * FROM bot_imported_trades ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'positions' => $pdo->query('SELECT * FROM bot_positions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        ],
        'billing' => [
            'subscriptions' => $pdo->query('SELECT id, status, stripe_status, stripe_trial_start_at, stripe_trial_end_at,
                current_period_end_at, grace_ends_at, expired_at, cancel_at_period_end FROM subscriptions')->fetchAll(PDO::FETCH_ASSOC),
            'transactions' => $pdo->query('SELECT status, total, trial_days, stripe_invoice_id FROM transactions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'claims' => (int) $pdo->query('SELECT COUNT(*) FROM stripe_trial_claims')->fetchColumn(),
        ],
    };
    echo json_encode($snapshot, JSON_THROW_ON_ERROR);
    return;
}

if ($command === null && (($ci && ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1')
    || !hash_equals($token, $_SERVER['HTTP_X_PSLAB_ADMIN_FORMS'] ?? ''))) {
    http_response_code(404);
    return;
}

$root = dirname(__DIR__, 2);
$incoming = $command === 'request' ? json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) : null;
$path = parse_url($incoming['path'] ?? $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$send = static function (int $status, array $headers, string $body) use ($local): void {
    if ($local) {
        echo json_encode(['status' => $status, 'headers' => (object) $headers, 'body' => base64_encode($body)], JSON_THROW_ON_ERROR);
        return;
    }
    http_response_code($status);
    foreach ($headers as $name => $value) {
        header($name.': '.$value);
    }
    echo $body;
};
if (($command === null || $command === 'request') && preg_match('~^/(?:assets|images)/~', $path)) {
    foreach ([$root.'/public', dirname($root)] as $assetRoot) {
        $canonicalRoot = realpath($assetRoot);
        $file = realpath($assetRoot.$path);
        if (!$file || !$canonicalRoot || !str_starts_with($file, $canonicalRoot.DIRECTORY_SEPARATOR) || !is_file($file)) {
            continue;
        }
        $type = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'css' => 'text/css', 'js', 'mjs' => 'text/javascript', 'svg' => 'image/svg+xml',
            'png' => 'image/png', 'webp' => 'image/webp', 'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
            'ttf' => 'font/ttf', 'ico' => 'image/x-icon', default => null,
        };
        if ($type !== null) {
            $send(200, ['content-type' => $type], file_get_contents($file));
            return;
        }
    }
    $send(404, [], '');
    return;
}

if ($billing && $path === '/__qa/stripe-checkout' && $incoming['method'] === 'GET') {
    $send(200, ['content-type' => 'text/html; charset=utf-8'],
        '<link rel="icon" href="/images/icon-logo.svg"><h1>Simulated Stripe Checkout</h1>');
    return;
}

$target = $command === 'seed' ? ':memory:' : $database;
foreach ([
    // Keep CSRF middleware active for real browser submissions.
    'APP_ENV' => $command === 'seed' ? 'testing' : 'browser-fixture',
    'APP_URL' => $origin,
    'DB_DATABASE' => $target,
    'QUEUE_CONNECTION' => 'database',
    'SESSION_DRIVER' => 'file',
    'VR_COMPLETE' => 'true',
] as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
}

require $root.'/vendor/autoload.php';
if ($billing) {
    require __DIR__.'/StripeBillingFixture.php';
}
$app = require $root.'/bootstrap/app.php';
$app->useEnvironmentPath($directory);
if ($local) {
    $app->addAbsoluteCachePathPrefix($directory.DIRECTORY_SEPARATOR);
    if ($marketplace && !chdir($directory)) {
        throw new RuntimeException('General settings must write generated CSS in the temporary directory.');
    }
}
DatabaseGuard::sqliteBeforeProviders($app, $target, $directory);
QueueResources::configureBeforeProviders($app, true);
PrivateResources::configureBeforeProviders($app);
ExternalTransports::restrictBeforeProviderBoot($app);
if ($local) {
    $app->useStoragePath($directory.'/storage');
    $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($directory): void {
        $app['config']->set('filesystems.disks.direct.root', $directory);
    });
}

if ($command === 'sitemap') {
    $app->make(ConsoleKernel::class)->bootstrap();
    $sitemapBase = $directory.'/sitemap-application';
    if (!is_dir($sitemapBase)) {
        mkdir($sitemapBase);
    }
    $app->setBasePath($sitemapBase);
    $generator = $app->make(SitemapGenerate::class);
    $generator->setLaravel($app);
    if (realpath(base_path().'/..') !== $directory || $generator->run(new ArrayInput([]), new BufferedOutput()) !== 0) {
        throw new RuntimeException('Failed to generate the fixture sitemap.');
    }
    echo json_encode(file_get_contents($directory.'/sitemap_1.xml'), JSON_THROW_ON_ERROR);
    return;
}

if ($command === 'seed') {
    $app->make(ConsoleKernel::class)->bootstrap();
    $fixture = new class {
        use UsesMinimalTradingBotSchema;

        public function seed(string $token, bool $marketplace, bool $publicBot, bool $history, bool $access, bool $blogSilo, string $billingMode, string $directory): array
        {
            $this->bootMinimalTradingBotSchema();
            foreach ([
                '2021_12_01_100425_create_admin_notifications_table.php' => CreateAdminNotificationsTable::class,
                '2021_11_01_162229_create_user_logs_table.php' => CreateUserLogsTable::class,
                '2022_01_06_180145_create_blog_comments_table.php' => CreateBlogCommentsTable::class,
                '2022_01_08_213840_create_payment_gateways_table.php' => CreatePaymentGatewaysTable::class,
                '2022_06_05_002924_create_coupons_table.php' => CreateCouponsTable::class,
                '2023_02_07_162343_create_transactions_table.php' => null,
                '2023_02_17_213506_create_generated_images_table.php' => null,
                '2024_03_13_000001_create_contacts_table.php' => CreateContactsTable::class,
                '2024_11_01_172458_create_captcha_providers_table.php' => null,
                '2026_02_03_100000_add_is_enabled_to_scripts_table.php' => null,
                '2026_02_05_100000_add_max_tradingview_usernames_to_plans_table.php' => null,
                '2026_03_26_120100_create_sales_notification_settings_table.php' => null,
                '2026_11_06_000004_add_subscription_trial_days.php' => null,
            ] as $migration => $class) {
                $instance = require database_path('migrations/'.$migration);
                ($class === null ? $instance : new $class())->up();
            }
            Schema::table('users', fn (Blueprint $table) => $table->boolean('is_viewed')->default(true));
            Schema::table('scripts', function (Blueprint $table) {
                $table->string('name')->nullable();
                $table->string('slug')->nullable();
            });
            DB::table('sales_notification_settings')->update(['is_enabled' => false]);
            $admin = $this->createAdmin(['email' => 'admin@example.invalid', 'password' => bcrypt($token)]);
            $subscriber = $this->createSubscribedUser($access || $billingMode !== '' ? [
                'firstname' => 'Eligible', 'lastname' => 'Browser',
                'email' => 'eligible@example.invalid', 'password' => bcrypt($token), 'email_verified_at' => now(),
            ] : []);
            $script = DB::table('scripts')->insertGetId(['name' => 'Fixture strategy', 'slug' => 'fixture-strategy']);
            $plan = $subscriber->subscription->plan;
            $plan->update([
                'name' => 'Browser visibility plan',
                'stripe_price_id' => 'price_fixture',
                'scripts' => [$script],
            ]);
            $control = $plan->replicate()->fill(['name' => 'Browser control plan']);
            $control->save();

            if ($billingMode === '1') {
                return StripeBillingFixture::seed($subscriber, $plan, $token);
            }

            $data = [
                'email' => $admin->email,
                'login' => route('admin.login', absolute: false),
                'index' => route('admin.plans.index', absolute: false),
                'create' => route('admin.plans.create', absolute: false),
                'edit' => route('admin.plans.edit', $plan, false),
                'update' => route('admin.plans.update', $plan, false),
                'publicPages' => [route('home', absolute: false), route('pricing', absolute: false)],
                'plan' => $plan->name,
                'control' => $control->name,
            ];
            if (!$blogSilo && getenv('PSLAB_ADMIN_FORMS_CI') === '1') {
                Settings::updateSettings('actions', ['registration_status' => 1, 'email_verification_status' => 0], true);
                Settings::updateSettings('general', ['terms_of_service_link' => route('terms'), 'site_url' => config('app.url')], true);
                (require database_path('migrations/2024_11_01_181001_create_oauth_providers_table.php'))->up();
                require_once database_path('migrations/2021_11_03_225531_create_countries_table.php');
                (new CreateCountriesTable())->up();
                DB::table('oauth_providers')->insert([
                    'name' => 'Google', 'alias' => 'google', 'logo' => 'images/logo-dark.png',
                    'credentials' => '{}', 'status' => 1,
                ]);
                // Real catalog rows, with synthetic HTTPS image destinations. No external image is fetched by CI.
                (new \Database\Seeders\ExchangesSeeder())->run();
                foreach (['binance', 'bitget', 'kucoin', 'okx'] as $vendor) {
                    DB::table('exchanges')->where('vendor', $vendor)->update([
                        'logo_url' => 'https://logos.example.invalid/exchanges/'.$vendor,
                    ]);
                }
                // Simulate the legacy Bybit seeder URL; the model must resolve the corrected mark.
                DB::table('exchanges')->where('vendor', 'bybit')->update([
                    'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/524.png',
                ]);
                $binanceId = DB::table('exchanges')->where('driver', 'binance_futures')->value('id');
                $bybitId = DB::table('exchanges')->where('driver', 'bybit_futures')->value('id');
                foreach (['BTC', 'ETH', 'SOL', 'XRP'] as $ticker) {
                    DB::table('symbols')->insert([
                        'exchange_id' => $binanceId, 'name' => $ticker.'USDT', 'symbol' => $ticker.'USDT',
                        'is_enabled' => true, 'ranking' => 1,
                        'logo_url' => $ticker === 'XRP' ? 'http://logos.example.invalid/coins/xrp' : 'https://logos.example.invalid/coins/'.strtolower($ticker),
                    ]);
                }
                // Even a valid HTTPS URL must not be emitted from a disabled symbol record.
                DB::table('symbols')->insert([
                    'exchange_id' => $bybitId, 'name' => 'XRPUSDT', 'symbol' => 'XRPUSDT',
                    'is_enabled' => false, 'ranking' => 1,
                    'logo_url' => 'https://logos.example.invalid/coins/private-xrp',
                ]);
                foreach ([
                    'Copy Trading' => 'copy-trading',
                    'Tools' => 'tools',
                    'Learn' => 'learn.index',
                    'Pricing' => 'pricing',
                    'About Us' => 'about',
                ] as $label => $route) {
                    DB::table('navbar_menu')->insert([
                        'lang' => 'en', 'name' => $label, 'link' => route($route, absolute: false),
                    ]);
                }
                // Minimal synthetic editorial projection for the public homepage.
                Schema::create('blog_articles', function (Blueprint $table) {
                    $table->id();
                    $table->string('title');
                    $table->string('silo_path');
                    $table->string('image')->nullable();
                    $table->string('short_description');
                    $table->boolean('is_published');
                    $table->unsignedBigInteger('parent_article_id')->nullable();
                    $table->timestamps();
                });
                foreach ([
                    ['Published homepage guide one', '/cryptocurrencies/bitcoin', true, null],
                    ['Published homepage guide two', '/tradingview-automation/how-it-works', true, null],
                    ['Hidden homepage parent', '/cryptocurrencies/ethereum', false, null],
                    ['Hidden homepage child', '/cryptocurrencies/ethereum/wallets', true, 3],
                    ['Unrelated homepage article', '/unrelated/article', true, null],
                ] as [$title, $path, $published, $parent]) {
                    DB::table('blog_articles')->insert([
                        'title' => $title, 'silo_path' => $path, 'is_published' => $published,
                        'parent_article_id' => $parent, 'short_description' => 'Synthetic editorial guide.',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            if ($blogSilo) {
                Schema::table('languages', fn (Blueprint $table) => $table->unique('code'));
                foreach ([
                    '2021_10_04_213420_create_pages_table.php' => CreatePagesTable::class,
                    '2021_10_06_201713_create_blog_categories_table.php' => CreateBlogCategoriesTable::class,
                    '2021_10_06_201752_create_blog_articles_table.php' => CreateBlogArticlesTable::class,
                    '2026_12_11_000000_add_silo_workflow_to_blog_articles.php' => null,
                    '2026_12_14_000001_create_blog_guide_paths_table.php' => null,
                ] as $migration => $class) {
                    $instance = require database_path('migrations/'.$migration);
                    ($class === null ? $instance : new $class())->up();
                }
                Settings::updateSettings('actions', ['blog_status' => true], true);
                $data['blog'] = [
                    'create' => route('articles.create', absolute: false),
                    'store' => route('articles.store', absolute: false),
                    'category' => DB::table('blog_categories')->insertGetId([
                        'lang' => 'en', 'name' => 'Fixture exchange articles', 'slug' => 'fixture-exchange-articles',
                    ]),
                ];
            }
            if ($billingMode === 'coupons') {
                $data['coupons'] = [
                    'index' => route('admin.coupons.index', absolute: false),
                    'create' => route('admin.coupons.create', absolute: false),
                ];
                $data['buyer'] = StripeBillingFixture::seed($subscriber, $plan, $token);
            }
            if ($marketplace) {
                (new SettingsTableSeeder())->run();
                Settings::updateSettings('general', [
                    'site_url' => config('app.url'),
                    'contact_email' => 'contact@example.invalid',
                ]);
                Settings::updateSettings('actions', ['marketplace_status' => 1, 'gdpr_cookie_status' => 0], true);
                $more = DB::table('navbar_menu')->insertGetId(['lang' => 'en', 'name' => 'More', 'link' => '/']);
                DB::table('navbar_menu')->insert([
                    ['lang' => 'en', 'parent_id' => $more, 'name' => 'About Us', 'link' => route('about', absolute: false), 'order' => 1],
                    ['lang' => 'en', 'parent_id' => $more, 'name' => 'Terms', 'link' => route('terms', absolute: false), 'order' => 2],
                ]);
            }
            if ($marketplace || $publicBot || $history || $access) {
                $account = $this->createExchangeApiKey($subscriber, $this->createExchange());
                $bot = $this->createBot($subscriber, $account, [
                    'is_public' => !$publicBot,
                    'public_title' => 'Browser Marketplace Fixture',
                    'public_slug' => 'browser-marketplace-fixture',
                    'public_features' => ['Fixture listing feature'],
                ]);
                $data['marketplace'] = [
                    'edit' => route('admin.settings.general', absolute: false),
                    'update' => route('admin.settings.general.update', absolute: false),
                    'home' => route('home', absolute: false),
                    'index' => route('public-bots.index', absolute: false),
                    'detail' => route('public-bots.show', $bot->public_slug, false),
                    'title' => $bot->public_title,
                ];
                if ($publicBot || $access) {
                    $data['publicBot'] = [
                        'edit' => route('admin.trading-bots.public.edit', $bot, false),
                        'update' => route('admin.trading-bots.public.update', $bot, false),
                        'adminIndex' => route('admin.trading-bots.public', absolute: false),
                        'unlist' => route('admin.trading-bots.public.unlist', $bot, false),
                    ];
                }
                if ($access) {
                    (require database_path('migrations/2024_11_01_181001_create_oauth_providers_table.php'))->up();
                    (require database_path('migrations/2026_08_21_121900_add_public_metrics_require_auth_to_bots_table.php'))->up();
                    $other = $this->createSubscribedUser([
                        'firstname' => 'Other', 'lastname' => 'Browser',
                        'email' => 'other@example.invalid', 'password' => bcrypt($token), 'email_verified_at' => now(),
                    ]);
                    $data['access'] = [
                        'login' => route('login', absolute: false),
                        'logout' => route('logout', absolute: false),
                        'metrics' => route('admin.trading-bots.public.metrics-visibility', $bot, false),
                        'planId' => $plan->id,
                        'eligible' => ['email' => $subscriber->email, 'name' => $subscriber->name],
                        'other' => ['email' => $other->email, 'name' => $other->name],
                    ];
                }
                if ($history) {
                    DB::table('bot_positions')->insert([
                        'bot_id' => $bot->id, 'side' => 'buy', 'type' => 'long',
                        'price_entry' => 67000, 'price_exit' => 67500, 'contracts' => 0.001,
                        'pnl' => 5, 'gross_pnl' => 5, 'closed_pnl' => 5,
                        'opening_data' => '{"status":"open"}', 'closing_data' => '{"status":"closed"}',
                        'is_manual_close' => false, 'close_source' => 'bot_signal', 'close_status' => 'synced',
                        'created_at' => '2026-01-04 09:00:00', 'close_requested_at' => '2026-01-05 10:00:00',
                        'close_synced_at' => '2026-01-05 10:01:00', 'updated_at' => '2026-01-05 10:01:00',
                    ]);
                    $this->writeHistoryWorkbook($directory.'/initial.xlsx', 'BINANCE:BTCUSDT.P', 1, 50.25);
                    $this->writeHistoryWorkbook($directory.'/replacement.xlsx', 'BINANCE:BTCUSDT.P', 7, 100);
                    $this->writeHistoryWorkbook($directory.'/wrong-symbol.xlsx', 'BINANCE:ETHUSDT.P', 12, 200);
                    $data['history'] = [
                        'edit' => route('admin.trading-bots.public.edit', $bot, false),
                        'update' => route('admin.trading-bots.public.tradingview-history.import', $bot, false),
                        'clear' => route('admin.trading-bots.public.tradingview-history.clear', $bot, false),
                        'detail' => $data['marketplace']['detail'],
                    ];
                }
            }
            return $data;
        }

        private function writeHistoryWorkbook(string $path, string $symbol, int $tradeNumber, float $rawPnl): void
        {
            $spreadsheet = new Spreadsheet();
            $trades = $spreadsheet->getActiveSheet();
            $trades->setTitle('List of trades');
            $roundedReturn = round($rawPnl / 50, 2);
            $trades->fromArray([
                ['Trade #', 'Type', 'Date and time', 'Signal', 'Price USDT', 'Size (qty)', 'Size (value)', 'Net PnL USDT', 'Return %'],
                [$tradeNumber, 'Exit long', '2026-01-02 10:00:00', 'Long Exit', 65500, 0.1, 5000, $rawPnl, $roundedReturn],
                [$tradeNumber, 'Entry long', '2026-01-01 10:00:00', 'Long', 65000, 0.1, 5000, $rawPnl, $roundedReturn],
                [$tradeNumber + 1, 'Exit long', '2026-01-04 09:00:00', 'Long Exit', 66500, 0.1, 5000, 50, 1],
                [$tradeNumber + 1, 'Entry long', '2026-01-03 10:00:00', 'Long', 66000, 0.1, 5000, 50, 1],
            ]);
            $properties = $spreadsheet->createSheet();
            $properties->setTitle('Properties');
            $properties->fromArray([['name', 'value'], ['Symbol', $symbol], ['Timeframe', '1 hour'], ['Currency', 'USDT']]);
            (new Xlsx($spreadsheet))->save($path);
            $spreadsheet->disconnectWorksheets();
        }
    };
    $data = $fixture->seed($token, $marketplace, $publicBot, $history, $access, $blogSilo, $billingMode, $directory);
    $pdo = DB::connection()->getPdo();
    $pdo->exec('VACUUM INTO '.$pdo->quote($database));
    echo json_encode($data, JSON_THROW_ON_ERROR);
    return;
}

$request = Request::capture();
if ($local) {
    $server = ['REMOTE_ADDR' => '127.0.0.1', 'SCRIPT_NAME' => '/index.php'];
    foreach ($incoming['headers'] as $name => $value) {
        $key = strtoupper(str_replace('-', '_', $name));
        $server[in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $key : 'HTTP_'.$key] = $value;
    }
    parse_str($incoming['body'] ?? '', $form);
    $cookies = [];
    foreach (explode('; ', $incoming['headers']['cookie'] ?? '') as $cookie) {
        [$name, $value] = array_pad(explode('=', $cookie, 2), 2, '');
        if ($name !== '') {
            $cookies[$name] = rawurldecode($value);
        }
    }
    $files = [];
    if (isset($incoming['workbook'])) {
        $workbook = $incoming['workbook'];
        $bytes = base64_decode($workbook['bytes'], true);
        if (!$history || !preg_match('~^/admin/trading-bots/public/[A-Za-z0-9]+/tradingview-history$~D', $path)
            || $incoming['method'] !== 'POST' || !in_array($workbook['name'], ['initial.xlsx', 'replacement.xlsx', 'wrong-symbol.xlsx'], true)
            || $bytes === false || $bytes === '' || strlen($bytes) > 1024 * 1024) {
            throw new RuntimeException('Unexpected browser test upload.');
        }
        $upload = tempnam($directory, 'upload-');
        if (!$upload || dirname($upload) !== $directory || file_put_contents($upload, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Failed to stage the captured browser upload.');
        }
        $files['tradingview_history'] = new UploadedFile(
            $upload, $workbook['name'], 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', UPLOAD_ERR_OK, true
        );
    }
    $request = Request::create($origin.$incoming['path'], $incoming['method'], $form, $cookies, $files, $server, $incoming['body']);
}
$kernel = $app->make(HttpKernel::class);
$app->booted(static function () use ($billing, $directory): void {
    // The public layout reads the cached IP lookup when rendering its country setting.
    Cache::forever('127.0.0.1', (object) ['country' => 'Other', 'countryCode' => 'Other']);
    if ($billing) {
        (new StripeBillingFixture($directory))->boot();
    }
});
$response = $kernel->handle($request);
if ($local) {
    $send($response->getStatusCode(), $response->headers->all(), $response->getContent());
} else {
    $response->send();
}
$kernel->terminate($request, $response);
