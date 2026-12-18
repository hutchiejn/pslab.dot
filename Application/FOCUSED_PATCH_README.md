# PScriptLab focused trading regression patch — 16 October 2026

Source baseline: `pscriptlab - for gpt(20261016-071033).zip`.

## Scope

- Keep Marketplace globally accessible when enabled even if no bots are visible to a visitor; retain plan/published/private bot filters on listing and detail endpoints.
- Adopt Bybit's 5000ms default signed receive window consistently in HMAC headers.
- Treat Bybit Closed P&L as an authoritative net figure already including trading/funding fees; preserve separately collected rows only as metadata. Mark the net P&L source so downstream close reconciliation does not apply fee/funding deltas to the authoritative net value. Other exchange reconciliation behavior is unchanged.
- Preserve one logical BTCUSDT option with multiple `exchange_ids`; update the outdated assertion.
- Preserve the Spot 1x leverage safety rule; update its wording assertion and the OPEN/CLOSE price-mock call count without changing trading execution logic.
- Retain explicit newest/oldest/performance global sorts on the admin Bots page, add owner-filter links, and update the older grouped-order assertion to match global sorting.
- Align the Marketplace login-gate copy with the existing asserted wording; keep guest metrics hidden.
- Add Bybit funding and close-reconciliation regression cases.

## How to apply

**Focused ZIP**: contains only modified files relative to the Laravel `Application` directory, plus this README, a patch diff, and file hashes. Extract into your project directory `C:\ProgramData\envkit\projects\pscriptlab\Application` with overwrite after creating a Git commit / backup. Do not overwrite a newer, diverged working tree without comparing it first.

**Full-source ZIP**: contains an `Application/` folder. Use it as a replacement *source snapshot*, not as a database or complete production-deployment backup. It excludes the uploaded `.env`, logs, sessions, caches, user-uploaded content, binary database dumps, and secret keys. Keep your own local `.env` private and configure it separately.

## Verification status

- Completed: static inspection, PHP parser syntax checks (`php -l`) on eight changed conventional PHP files (Blade templates were not compiled), archive integrity and path/secret-name checks.
- **Not completed**: Laravel/PHPUnit tests (Composer vendor/autoload.php was not included in the uploaded source), database-driven authorization tests, Blade rendering, live/development exchange execution.
- New tests require your existing Composer dependencies and a separately isolated PHPUnit database / mocked adapters.

### Suggested Windows PowerShell tests (one at a time)

```powershell
cd C:\ProgramData\envkit\projects\pscriptlab\Application
php artisan test --filter=BybitFuturesAdapterTest
php artisan test --filter=SymbolServiceTest
php artisan test --filter=AdminTradingBotManagementTest
php artisan test --filter=FuturesParentSpotCopyCompatibilityTest
php artisan test --filter=MarketplaceAvailabilityControlTest
php artisan test --filter=PublicBotMetricsAuthenticationGateTest
php artisan test --filter=BotPositionCloseSyncHistoryTest
```

**Before running**, independently verify your PHPUnit database is isolated from all active/demo/live operational databases and that exchange adapters are mocked. Do not run trading schedulers/workers, do not place real DEMO or LIVE orders, and do not bypass SL/TP execution guards. Passing tests will not by itself certify production readiness.
