# Baseline tests and performance

Run date **25 November 2026**. Test runner is PHPUnit **10.5.64** from the installed application dependencies. PHP 8.3.30 is the local CLI/web-pool baseline. Already installed PHP 8.4.21 is comparative evidence. The production runtime and PHP 8.5 were untested.

| Runtime and scope | Tests | Passed | Failed / errors | Skipped | Assertions | Time | Peak memory | Diagnostics |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| PHP 8.3.30, isolated unit subset | 113 | 113 | 0 / 0 | 0 | 311 | 0.333 s | 26 MB | No warnings/deprecations reported |
| PHP 8.4.21, same manifest | 113 | 113 | 0 / 0 | 0 | 311 | 0.173 s | 26 MB | One deprecation: `Laravel\Sanctum\HasApiTokens::createToken()`, implicitly nullable `$expiresAt` in vendor source line 46. Triggered by the test for browser timezone precedence. |
| Complete current suite | Unrun | — | — | — | — | — | — | Migration and external-effect isolation requirements are not satisfied for the entire checked-in suite. |

These are single, small suite runs. Timing differences do not establish an application performance improvement.

## Harness and isolation

- The existing `Application/phpunit.xml` discovers Unit and Feature suites. It sets testing env, array cache/session/mail, sync queue and disables Telescope. Database overrides are commented and no separate `.env.testing` was found. The ordinary local environment selects MySQL.
- `tests/CreatesApplication.php` guards against clearly unsafe DB configurations after application bootstrap. It accepts in-memory SQLite or a database name resembling a test database. This guard alone does not prove no production connectivity, migrations, scheduler effects, or direct SDK calls. Some test concerns build custom minimal schemas and some tests use migration/scheduler paths; the attached scope forbids running migrations in this phase.
- The executed manifest selected 19 direct-PHPUnit classes after reviewing their uses and service call paths. It used only the vendor autoloader, no Laravel test bootstrap, no application DB connection, no CLI commands from tests, no PHPUnit result cache, and no payment/exchange/mail operation. The process used testing environment with SQLite memory, array mail/cache/session and disabled common egress and subprocess functions, plus URL fopen and automatic prepend disabled. The manifest and sanitized result files were staged outside the repository.
- Current source exposes use of Laravel HTTP fakes, adapter and service mocks, queue/bus fakes, mail fakes, test schemas, transactional testing where configured, and local fixture tests. Faking one SDK or queue in a test does not automatically cover other SDKs or direct cURL. Future controlled testing should combine application fakes and network isolation.
- The repo also contains a Browser directory (including additional harness code) and Performance directory. They are outside the default two suites. No Xdebug or PCOV module appeared in the current CLI. Code coverage percentages and nonexecuted full-suite pass counts are unavailable.

### Reproducible selected run

Run from `Application/` with the listed files after reviewing them for drift. Build a temporary PHPUnit XML manifest with one `file` per class, bootstrap only `Application/vendor/autoload.php`, and set `cacheResult=false`. Use separate output under a temporary directory. For each approved local interpreter run:

```text
php -d allow_url_fopen=0 -d auto_prepend_file= -d disable_functions=curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,socket_connect,mail,exec,shell_exec,system,passthru,proc_open,popen,pcntl_exec,dl vendor/bin/phpunit --configuration ABSOLUTE_TEMP_MANIFEST --do-not-cache-result --display-deprecations --display-phpunit-deprecations --display-errors --display-warnings
```

The target-specific timezone warning is a real compatibility signal even though PHPUnit returned exit zero. Collect structured JUnit and diagnostic logs when rerunning. Leave PHPUnit result/session artifacts outside the source tree.

## Existing test evidence and gaps

- The local `Application/.phpunit.cache/phase13-broad-junit.xml` reports 879 tests, 5,048 assertions, 20 failures, 4 errors, 0 skips and 75.748775 seconds in a previous CLI run. Its PHP/runtime, exact source state and command scope were not established by that report. Treat its failures as historical context rather than the current baseline or as PHP upgrade regressions.
- Current checked-in tests cover payment/billing lifecycle and authorization, bot lifecycle and multi-exchange execution, scheduling and SL/TP, partial/grant access, P&L and imports, copiers/privacy, affiliate, Telegram, resources and theme contracts, monitoring, and more. The file-level inventory below shows the discovered test surfaces. Source assertions and unit fakes do not establish end-to-end reachability.
- Add or explicitly demonstrate gaps for cross-version queued payload compatibility, concurrency and unknown provider outcomes, fake-adapter integration across all five venues, active non-Stripe gateway returns, signed callbacks, browser OAuth/tool/session boundaries, full production-family DB locking, import rounding and cutoffs, scale-in protection and manual release gates, backup/restore, error and redaction baselines. See the [regression checklist](regression-testing-checklist.md).

## Performance baseline plan

| Surface | Capture on same isolated data/host profile before and after | Guardrail |
|---|---|---|
| Startup and public/user/admin APIs | Cold and warm p50/p95 latency, CPU, peak memory, query count, status/redirect and payload size from fixed recorded requests | Use synthetic read-only flows and same OPcache, cache mode, OS/profile and fixtures. |
| DB and reporting | Query count/time, representative MySQL-family EXPLAIN, rows scanned, index use and lock waits on dashboard history, access, and pending order selection | Separate first-hit cache setup. Avoid production writes or load. Check result identities. |
| Trading / spreadsheets | Runtime and peak memory for small and large exported files, identical closed/imported rows and metric hashes, precision and error rates | Offline fixtures including raw-vs-rounded percentage and boundary values. |
| Scheduler and worker | Selection latency, queue wait/job duration, p95 tick gap, memory after sustained fake jobs, pending/resolved/duplicate counts | Isolated queue/cache, fake time/external providers, one scheduler and explicit worker executable. |
| External clients | Fake provider latency variants, timeout/backoff behavior, retry counts and memory. Staging TLS handshake or sandbox correlation only after explicit approval. | No live payments, orders, webhooks or outbound email. |

Capture the fixture and release identifiers, SAPI, PHP and extension versions, DB engine and other effective limits beside measurements. Warm up each workload, run the same repeated sample count, label cold/warm separately, and compare correctness before assigning a latency budget. The only current timing and memory measurements are the two PHPUnit runs above.

## Executed test classes and suite census

### Selected classes

- `tests/Unit/ExampleTest.php`
- `tests/Unit/PlanYearlySavingsTest.php`
- `tests/Unit/Trading/ExcelFileParserServiceCsvTest.php`
- `tests/Unit/TradingBots/BotCloseFillProofTest.php`
- `tests/Unit/TradingBots/BotMarketTypeResolverTest.php`
- `tests/Unit/TradingBots/BotOrderSizingSnapshotServiceTest.php`
- `tests/Unit/TradingBots/BotScheduledActionTimezoneTest.php`
- `tests/Unit/TradingBots/BotSensitiveDataRedactorTest.php`
- `tests/Unit/TradingBots/ExchangeCapabilityServiceTest.php`
- `tests/Unit/TradingBots/ExchangeLabelServiceTest.php`
- `tests/Unit/TradingBots/ExchangeOrderRulesServiceTest.php`
- `tests/Unit/TradingBots/ExchangeRegistryTest.php`
- `tests/Unit/TradingBots/ManualCoinDispatchStateMachineTest.php`
- `tests/Unit/TradingBots/ManualCoinExactFillSetReviewTest.php`
- `tests/Unit/TradingBots/ManualCoinLinearAccountingMathTest.php`
- `tests/Unit/TradingBots/ManualCoinNativeOrderPayloadCompilerTest.php`
- `tests/Unit/TradingBots/ManualCoinOrderObservationClassifierTest.php`
- `tests/Unit/TradingBots/NormalizedExchangeDataTest.php`
- `tests/Unit/TradingBots/PublicBotPlanAccessTest.php`

### Test source census

| Suite or area | Test files named *Test.php |
|---|---:|
| `Browser` | 1 |
| `Feature` | 12 |
| `Feature/Admin` | 12 |
| `Feature/Api` | 1 |
| `Feature/Assets` | 75 |
| `Feature/Telegram` | 4 |
| `Feature/TradingBots` | 78 |
| `Feature/User` | 6 |
| `Performance` | 1 |
| `Unit` | 13 |
| `Unit/Controllers/Admin` | 1 |
| `Unit/Http/Middleware` | 1 |
| `Unit/Notifications` | 2 |
| `Unit/Seeders` | 1 |
| `Unit/Services` | 18 |
| `Unit/Services/Trading` | 2 |
| `Unit/System` | 6 |
| `Unit/Telegram` | 5 |
| `Unit/Trading` | 1 |
| `Unit/TradingBots` | 106 |

**Total discovered**: 346 named test files across default and auxiliary suites. This is a file count. PHPUnit discovers individual test methods and data-provider cases at execution time.

### Historical failure identities

The previous JUnit artifact contains these identities. Re-run them on the preserved baseline before classifying them as current failures.

| Result | Test |
|---|---|
| Error | `Tests\Unit\TradingBots\BotCreationServiceTest::test_update_for_user_allows_saving_existing_bot_when_legacy_duplicate_exists` |
| Failure | `Tests\Unit\TradingBots\BotOrderExecutionServiceTest::test_every_registered_exchange_retries_tracked_protection_cleanup_before_a_new_open with data set "KuCoin Spot"` |
| Failure | `Tests\Unit\TradingBots\BybitFuturesAdapterTest::test_signed_headers_match_bybit_hmac_payload_rules` |
| Failure | `Tests\Unit\TradingBots\BybitFuturesAdapterTest::test_close_order_details_combines_order_executions_and_closed_pnl` |
| Failure | `Tests\Unit\TradingBots\RegisteredExchangeScaleInMatrixTest::test_registered_spot_scale_in_buys_percentage_of_local_position_investment with data set "KuCoin Spot"` |
| Error | `Tests\Unit\TradingBots\RegisteredExchangeScaleInMatrixTest::test_registered_spot_scale_in_deducts_base_asset_fee_for_every_driver with data set "KuCoin Spot"` |
| Failure | `Tests\Unit\TradingBots\RegisteredExchangeScaleInMatrixTest::test_registered_spot_short_scale_in_is_rejected_without_margin_short_capability with data set "KuCoin Spot"` |
| Failure | `Tests\Unit\TradingBots\SymbolServiceTest::test_enabled_options_keeps_same_symbol_for_multiple_exchanges` |
| Failure | `Tests\Feature\TradingBots\AdminTradingBotManagementTest::test_admin_bot_list_groups_bots_per_user_on_all_bots_view` |
| Error | `Tests\Feature\TradingBots\FuturesParentSpotCopyCompatibilityTest::test_spot_child_opens_propagated_futures_long_when_account_has_an_untracked_base_balance` |
| Failure | `Tests\Feature\TradingBots\MarketplaceAvailabilityControlTest::test_marketplace_is_available_when_enabled_but_no_eligible_bot_exists` |
| Failure | `Tests\Feature\TradingBots\MarketplaceAvailabilityControlTest::test_marketplace_listing_filters_bots_by_the_visitors_plan` |
| Failure | `Tests\Feature\TradingBots\MarketplaceAvailabilityControlTest::test_navigation_markup_follows_authoritative_availability_result` |
| Failure | `Tests\Feature\TradingBots\PublicBotMetricsAuthenticationGateTest::test_marketplace_cards_and_detail_use_authenticated_metrics_gate` |
| Error | `Tests\Feature\TradingBots\ScheduledOpenPositionSpecificSlTpTest::test_order_execution_snapshots_override_on_the_actual_created_position` |
| Failure | `Tests\Feature\TradingBots\TradingViewBotWebhookControllerTest::test_oneway_bot_can_close_a_long_position_and_later_open_a_short_position` |
| Failure | `Tests\Feature\TradingBots\TradingViewBotWebhookControllerTest::test_oneway_bot_enforces_five_second_cooldown_before_reopen` |
| Failure | `Tests\Feature\TradingBots\TradingViewBotWebhookControllerTest::test_reversal_bot_close_signal_auto_reopens_opposite_position` |
| Failure | `Tests\Feature\TradingBots\TradingViewBotWebhookControllerTest::test_reversal_bot_close_only_signal_closes_and_stays_flat` |
| Failure | `Tests\Feature\TradingBots\UserBotLifecycleControllerTest::test_copy_invitation_rejects_an_exchange_account_that_does_not_allow_the_parent_symbol` |
| Failure | `Tests\Feature\TradingBots\UserBotLifecycleControllerTest::test_copy_sets_copier_status_to_paused_when_activation_fails` |
| Failure | `Tests\Feature\TradingBots\UserBotLifecycleControllerTest::test_user_show_exposes_hidden_top_level_performance_metrics_for_toggle_panel` |
| Failure | `Tests\Feature\TradingBots\UserBotLifecycleControllerTest::test_performance_breakdown_tables_center_empty_placeholders_and_sync_nested_tabs` |
| Failure | `Tests\Feature\TradingBots\UserBotLifecycleControllerTest::test_user_bot_index_uses_reusable_status_confirmation_modal` |
