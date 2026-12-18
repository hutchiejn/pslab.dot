# Test infrastructure inventory

## Scope and discovery

The static census covered 357 PHP files beneath `Application/tests/`, including 346 files named `*Test.php`. The installed Composer metadata identifies **PHPUnit 10.5.64** on the PHP 8.3.30 application profile. `Application/phpunit.xml:2–10` loads `vendor/autoload.php` and selects **156 Unit** and **188 Feature** files by suffix. The default manifest therefore accounts for 344 named files. The auxiliary directories have one PHP Browser and one PHP Performance test file, plus browser fixture code and JavaScript browser tests. These are source file counts. The number of individual runtime cases remains unverified.

| Lane | Entry point and evidence | Qualification |
|---|---|---|
| Default PHP | `phpunit.xml`, `php artisan test` conventions, and `vendor/bin/phpunit` documented under the application directory | No discovery or suite execution in Checkpoint 3. Some Unit-named classes extend Laravel's test case and use a DB. |
| Direct PHPUnit | Several unit classes extend PHPUnit directly, including local precision and exchange adapter mocks | No shared Laravel guard covers every direct PHPUnit class. The 113-test historical subset had a separate manifest and process restrictions. |
| Laravel traits and concerns | `tests/TestCase.php`, `tests/CreatesApplication.php`, eight `tests/Concerns/*.php` | Framework traits, bespoke schemas, per-test mocks and a post-boot DB name guard. [DB report](database-isolation-report.md) |
| Browser | `tests/Browser/AccessStatusCenterTest.php` uses DatabaseMigrations; `TradingFixture.php` and 12 `*.mjs` checks use browser/fixture paths | Explicit isolated browser target, filesystem and egress controls needed. Never point at the ordinary development server by default. |
| Performance | `tests/Performance/AccessStatusPerformanceTest.php` includes data-dependent measurements | Separate disposable profile and named fixtures. Outside the default XML. |
| Operational scripts | `scripts/testing/RunTradingRegressionGate.php`, `RunMultiExchangeTests.ps1`, `RunTradingDemoTradeAcceptance.php`, `RunAutomaticSlTpDemoAcceptance.php`, deployment checks and `tools/` | Wrapper includes environment and DB setup choices. Demo, testnet, production/deployment probes and cleanup checks remain separately authorized. Static inspection only. |
| CI and package config | `composer.json`, `phpunit.xml`, `Application/.styleci.yml`, browser scripts | No checked-in active test workflow or provisioned test Docker/Compose configuration identified. Sail is installed as a dev dependency. No separate `phpunit.xml.dist` or `.env.testing` found. |

## Bootstrap and side effects

1. PHPUnit processes XML and loads the app's Composer autoloader. `Application/composer.json:49–69` autoloads project helpers and dev classes. Composer hooks also contain `artisan package:discover`; dependency installation and package discovery are outside this checkpoint.
2. Laravel-based tests use `tests/TestCase.php` and `tests/CreatesApplication.php:15–26`. `bootstrap/app.php:15–17` accepts `$_ENV['APP_BASE_PATH']` or the checkout path, then the test bootstraps the Console Kernel before the guard. Framework `Foundation/Console/Kernel.php:97–103` orders env/config, provider registration and boot. Inherited paths and previously prepared caches can change source/config selection.
3. `Application/app/Providers/AppServiceProvider.php:54–84,233–265` checks the settings table when installation is complete (the ordinary local env has the completion flag set), can read settings/languages and mutate session/localization config. `RouteServiceProvider.php:44` loads routes with app helper/config references. The installer provider and TradingServiceProvider register routes or dependency bindings. Exchange adapters are registered as factories/singletons; resolving a client and sending an HTTP request are distinct steps. No unconditional live exchange send was identified in provider boot, and the DB/session boot paths already require pre-provider isolation.
4. `tests/CreatesApplication.php:23–43` checks the environment and configured DB name only **after** boot. Laravel's `InteractsWithTestCaseLifecycle.php:84,178` then sets up traits. Tests may run custom DDL, fixtures or connection changes after that point. Installed package manifests, events and route caches also affect which bindings are used. Package and service cache files were present; default config cache was absent at inspection.
5. `Application/app/Providers/EventServiceProvider.php:29–77` maps registration and operational events plus listeners that can dispatch jobs or record DB state. Subscription model hooks are in `Application/app/Models/Subscription.php:34–88`; Laravel-backed fixtures can activate them. Review per-test suppression to preserve the intended assertions. Full production-like seeders are distinct from minimal test fixtures.
6. `tests/Browser/TradingFixture.php:75–109` sets SQLite, array cache/mail and separate config/routes/view paths. It checks effective SQLite and enables Laravel HTTP stray prevention after bootstrap. Serve mode sets `APP_ENV=local`, with file sessions and database queue. Subsequent adapter fakes and its temp file do not cover pre-check behavior or a separate browser process. Some browser scripts accept an external base URL. Classify browser and performance manifests separately and require the isolated fixture for approved execution.

## Configuration precedence

PHPUnit 10's installed `TextUI/Configuration/PhpHandler.php:91–120` writes XML `<server>` values into `$_SERVER` unconditionally. XML `<env>` respects an existing OS environment value unless `force` is set. Laravel 10's immutable dotenv repository lists server, environment and optional putenv adapters (`Illuminate/Support/Env.php:55–62`, `Dotenv/Repository/RepositoryBuilder.php:25–28`). XML server values can guide Laravel configuration and coexist with different values read directly through `getenv()`.

Installed `LoadEnvironmentVariables.php:22–57` skips dotenv on a cached config and selects a suffixed file only if it exists. With testing selected and no `.env.testing`, omitted variables can come from ordinary `.env` or inherited process values. `APP_CONFIG_CACHE` can point at a different cache. The probed shell had none of the selected sensitive/override variable names set; subprocess, deployment and per-test environments remain unverified. Effective values must be measured under an approved harness before claiming isolation. [Laravel testing](https://laravel.com/docs/10.x/testing#environment)

## Static coverage record

The scan counted files containing markers. Counts overlap and include comments/assertion text, so they do not prove an actual mock or side effect. Direct PHPUnit cases, test concerns, migrations/factories/seeders, provider code, local config, auxiliary scripts and vendor bootstrap mechanics were inspected for the corresponding gates.

| Marker | PHP files | Example |
|---|---:|---|
| RefreshDatabase | 18 | `tests/CreatesApplication.php:23` |
| DatabaseMigrations | 2 | `tests/Browser/AccessStatusCenterTest.php:9` |
| DatabaseTransactions | 4 | `tests/Feature/User/TradingviewUsernameAccessTest.php:16` |
| DatabaseTruncation | 0 | No match |
| LazilyRefreshDatabase | 0 | No match |
| Custom schema / DDL | 51 | `tests/Concerns/UsesMinimalAffiliateSchema.php:32` |
| Migration or seeder invocation | 5 | `tests/Concerns/UsesMinimalAffiliateSchema.php:164` |
| DB connection / reconfigure | 15 | `tests/Browser/TradingFixture.php:87` |
| Raw SQL | 4 | `tests/Browser/TradingFixture.php:320` |
| Destructive / flush candidates | 49 | `tests/Concerns/UsesMinimalAffiliateSchema.php:32` |
| HTTP fake | 9 | `tests/Feature/Admin/ManualMultiCoinAdminAuthorizationTest.php:23` |
| HTTP stray assertion | 17 | `tests/Browser/TradingFixture.php:109` |
| Guzzle/SDK/Mockery | 101 | `tests/Browser/TradingFixture.php:201` |
| Mail fake | 0 | No match |
| Notification fake | 7 | `tests/Feature/EmailVerificationRateLimitTest.php:31` |
| Queue fake | 13 | `tests/Feature/Admin/SyncTopSymbolsMarketCapRankingTest.php:435` |
| Bus fake | 2 | `tests/Unit/TradingBots/BotChildSlTpAuthoritativeReconciliationTest.php:34` |
| Event fake | 1 | `tests/Feature/EmailVerificationRateLimitTest.php:32` |
| Storage fake | 3 | `tests/Feature/Admin/AdminScriptAnalysisSecurityTest.php:49` |
| Direct external/process candidates | 1 | `tests/Browser/TradingFixture.php:183` |
| Queue/scheduling invocation | 23 | `tests/Browser/TradingFixture.php:38` |
| App/env/test lifecycle | 181 | `tests/Concerns/UsesMinimalSalesNotificationSchema.php:17` |

### Database mutation and connection candidates

These unique files matched schema/DDL, connection reconfiguration, raw SQL or migration and seed markers. Paths are relative to Application/. A match does not show that a side effect executed.

| File | First matched line per category |
|---|---|
| `tests/Browser/TradingFixture.php` | DB connection / reconfigure 87, Raw SQL 320 |
| `tests/Concerns/UsesMinimalAffiliateSchema.php` | Custom schema / DDL 32, Migration or seeder invocation 164, DB connection / reconfigure 15, Raw SQL 20 |
| `tests/Concerns/UsesMinimalBillingSchema.php` | Custom schema / DDL 22, DB connection / reconfigure 14, Raw SQL 19 |
| `tests/Concerns/UsesMinimalPlanScriptSchema.php` | Custom schema / DDL 16 |
| `tests/Concerns/UsesMinimalSalesNotificationSchema.php` | Custom schema / DDL 27 |
| `tests/Concerns/UsesMinimalTelegramSchema.php` | Custom schema / DDL 31, DB connection / reconfigure 15, Raw SQL 28 |
| `tests/Concerns/UsesMinimalTradingBotSchema.php` | Custom schema / DDL 63 |
| `tests/Concerns/UsesScheduledActionReleaseSchema.php` | Custom schema / DDL 32, DB connection / reconfigure 22 |
| `tests/Concerns/UsesTelegramNotificationSchema.php` | Custom schema / DDL 26 |
| `tests/CreatesApplication.php` | DB connection / reconfigure 37 |
| `tests/Feature/Admin/AdminScriptAnalysisSecurityTest.php` | Custom schema / DDL 515 |
| `tests/Feature/Admin/GeneralSettingsControllerTest.php` | Migration or seeder invocation 31 |
| `tests/Feature/Admin/ImpersonationRouteSecurityTest.php` | Custom schema / DDL 125 |
| `tests/Feature/Admin/ManualMultiCoinAdminAuthorizationTest.php` | DB connection / reconfigure 143 |
| `tests/Feature/Admin/PlanVisibilityTest.php` | Custom schema / DDL 32, DB connection / reconfigure 136 |
| `tests/Feature/Admin/TelegramSettingsControllerTest.php` | Migration or seeder invocation 28 |
| `tests/Feature/Admin/TradingviewExpiredPageCleanupTest.php` | Migration or seeder invocation 27 |
| `tests/Feature/AffiliateMaterialsTest.php` | Custom schema / DDL 152 |
| `tests/Feature/Assets/BlogPageSeoTitleTest.php` | Custom schema / DDL 20 |
| `tests/Feature/LegacyHomepageBrandingTest.php` | Custom schema / DDL 46 |
| `tests/Feature/Telegram/TelegramPairingTest.php` | Custom schema / DDL 42 |
| `tests/Feature/TradingBots/BotDetailTargetOverviewTest.php` | Custom schema / DDL 23 |
| `tests/Feature/TradingBots/ManualMultiCoinAuthenticatedDemoLifecycleTest.php` | Custom schema / DDL 80 |
| `tests/Feature/TradingBots/ManualMultiCoinConfigurationTest.php` | Custom schema / DDL 20 |
| `tests/Feature/TradingBots/ManualMultiCoinCrossExchangeReconciliationTest.php` | Custom schema / DDL 29 |
| `tests/Feature/TradingBots/ManualMultiCoinDemoAttemptReservationTest.php` | Custom schema / DDL 29 |
| `tests/Feature/TradingBots/ManualMultiCoinDemoExchangeProbeTest.php` | Custom schema / DDL 28 |
| `tests/Feature/TradingBots/ManualMultiCoinDemoMarketAccountInspectionTest.php` | Custom schema / DDL 27 |
| `tests/Feature/TradingBots/ManualMultiCoinDemoOrderPlanTest.php` | Custom schema / DDL 29 |
| `tests/Feature/TradingBots/ManualMultiCoinDemoReconciliationTest.php` | Custom schema / DDL 29 |
| `tests/Feature/TradingBots/ManualMultiCoinDispatchFenceTest.php` | Custom schema / DDL 31 |
| `tests/Feature/TradingBots/ManualMultiCoinDispatchRecoveryTest.php` | Custom schema / DDL 33 |
| `tests/Feature/TradingBots/ManualMultiCoinExecutionEnvelopeTest.php` | Custom schema / DDL 26 |
| `tests/Feature/TradingBots/ManualMultiCoinLifecycleRehearsalTest.php` | Custom schema / DDL 24 |
| `tests/Feature/TradingBots/ManualMultiCoinNativeOrderDraftTest.php` | Custom schema / DDL 30 |
| `tests/Feature/TradingBots/ManualMultiCoinOneShotMockDispatchFlowTest.php` | Custom schema / DDL 42 |
| `tests/Feature/TradingBots/ManualMultiCoinPhase3SafetyReviewTest.php` | Custom schema / DDL 26 |
| `tests/Feature/TradingBots/ManualMultiCoinPhase4CopyIsolationReviewTest.php` | Custom schema / DDL 34 |
| `tests/Feature/TradingBots/ManualMultiCoinPositionIsolationFoundationTest.php` | Custom schema / DDL 21 |
| `tests/Feature/TradingBots/ManualMultiCoinReversalStagingTest.php` | Custom schema / DDL 28 |
| `tests/Feature/TradingBots/ManualMultiCoinSettlementReviewTest.php` | Custom schema / DDL 36 |
| `tests/Feature/TradingBots/ManualMultiCoinTradePreparationTest.php` | Custom schema / DDL 26 |
| `tests/Feature/TradingBots/Phase13MultiExchangeExecutionTest.php` | Custom schema / DDL 237 |
| `tests/Feature/TradingBots/SlTpDispatchWorkerPipelineTest.php` | DB connection / reconfigure 44 |
| `tests/Feature/TradingBots/SlTpDurableCloseBindingTest.php` | DB connection / reconfigure 57 |
| `tests/Feature/TradingBots/SlTpIsolatedWorkerHandlerExecutionTest.php` | DB connection / reconfigure 54 |
| `tests/Feature/TradingBots/SlTpIsolationDeploymentInventoryTest.php` | DB connection / reconfigure 23 |
| `tests/Feature/TradingBots/SlTpIsolationRunTest.php` | DB connection / reconfigure 49 |
| `tests/Feature/TradingBots/UserBotLifecycleControllerTest.php` | Custom schema / DDL 3326 |
| `tests/Feature/User/CheckoutSuccessRedirectTest.php` | Custom schema / DDL 34, DB connection / reconfigure 60 |
| `tests/Feature/User/SubscribeStripeResubscribeTest.php` | Custom schema / DDL 647, DB connection / reconfigure 223 |
| `tests/Unit/Notifications/BotPlanNotificationTemplateTest.php` | Custom schema / DDL 112 |
| `tests/Unit/Notifications/SubscriptionNotificationTimezoneTest.php` | Custom schema / DDL 128 |
| `tests/Unit/PlanExchangeDisplayTest.php` | Custom schema / DDL 22 |
| `tests/Unit/Seeders/PricingPlanSeedersTest.php` | Custom schema / DDL 24 |
| `tests/Unit/Services/StripeBillingLifecycleSyncTest.php` | Custom schema / DDL 645 |
| `tests/Unit/Services/SubscriptionBillingRecoveryReminderServiceTest.php` | Custom schema / DDL 210 |
| `tests/Unit/Services/SubscriptionLifecycleReminderServiceTest.php` | Custom schema / DDL 174 |
| `tests/Unit/System/SystemOperationsMonitorServiceTest.php` | Custom schema / DDL 28 |
| `tests/Unit/System/UserOperationsMonitorTest.php` | Custom schema / DDL 24 |
| `tests/Unit/TradingBots/BotPlanAccessServiceTest.php` | Custom schema / DDL 422 |
| `tests/Unit/TradingBots/ExchangesSeederTest.php` | Migration or seeder invocation 23 |
| `tests/Unit/TradingBots/UserBotDashboardMetricServiceTest.php` | Custom schema / DDL 23 |
