# Test environment isolation assessment

**25 November 2026 · CHECKPOINT 3 — REMEDIATION REQUIRED.** The current suite is not operationally isolated. Checkpoint 4 is held until approved controls pass the isolation verification checklist and Checkpoint 4 is explicitly approved. This assessment used static source/configuration and local process inspection. Laravel, PHPUnit discovery, tests, database connections, workers and external services were not invoked.

## Current effective evidence

PHPUnit declares testing mode and array cache/session/mail, sync queue and Telescope disabled. The database overrides are commented. `.env.testing` and the default config cache were absent. The normal `.env` uses a loopback MySQL connection with a non-test schema name, SMTP, database queue, file cache/session and a declared nonblank app key. Local environment also has nonblank Telegram configuration, redacted here. This is observed configuration. Actual runtime-effective values under any test launcher remain unverified. The default post-boot name guard would reject the ordinary schema, but provider code can open a connection first. [Bootstrap and precedence](test-infrastructure-inventory.md#configuration-precedence) · [Database report](database-isolation-report.md)

## Resource matrix

| Resource | Current test configuration | Isolation mechanism now | Verification evidence | Status | Required action |
|---|---|---|---|---|---|
| Environment and app key | APP_ENV=testing in XML; debug/key omitted | Laravel dotenv selection; no test env file | `phpunit.xml:12–19`, ordinary `.env`, installed bootloader | Fail | Clean environment, synthetic key, debug=false, safe paths and no inherited secrets. |
| Config, route and package cache | Default config cache absent; service/package manifests present | Laravel allows override paths | `bootstrap/cache/`, `LoadEnvironmentVariables.php:22` | Unverified | Fresh private writable sandbox and pre-provider assertion against cached config. |
| Database | Default MySQL elsewhere; DB XML commented | Post-boot guard and focused SQLite fixtures | `tests/CreatesApplication.php:15–43`, `config/database.php:18,36–93` | Fail | Exact allowlisted target before boot; isolated DB/socket and controlled resets. |
| Redis | Default/cache connections, shared optional URL, loopback local | No suite-wide denial or dedicated identity | `config/database.php:121–145` | Unverified | Disable for ordinary tests; isolated instance for Redis-specific tests only. |
| Cache and locks | Array default, database locks and other named stores | Test fakes and some explicit fixtures | `config/cache.php:34–92`, `Console/Kernel.php:20`, `TwoFactorRateLimitTest.php:26` | Fail | Bound every named backend; no flush on shared resources. |
| Queue and failed jobs | sync default; explicit database dispatch and DB-based failed jobs | Selected Queue/Bus fakes | `config/queue.php:32–91`, `BotWebhookService.php:202–204` | Fail | Disposable job/failed tables or explicit test doubles; clean worker profile. |
| Scheduler | Database mutex; inline and queued work | Focused scheduler tests/fixtures | `Console/Kernel.php:20–54` | Fail | Isolated mutex, clock, workers and fake side-effect collaborators. |
| Stripe | No global SDK isolation in XML | Per-case client or service mocks and signed fixtures | `StripeBillingService.php:73`, billing tests | Fail | No live keys/network; block unapproved real transport. |
| Legacy payment gateways | App SDK/gateway DB settings | No global transport fake found | `Http/Controllers/Gateways/`, bundled PayPal cURL | Fail | Synthetic gateway inputs and blocked SDK network/DB state. |
| Exchange APIs | Resolver can select real endpoints | Adapter mocks and scoped demo checks in selected lanes | `TradingServiceProvider.php`, exchange adapters, execution services | Fail | Inject fakes; no credentials and deny live/demo egress. |
| Other HTTP and subprocess egress | No suite-wide barrier verified | Scattered HTTP fakes and stray assertions | Guzzle, PHP streams/cURL, SDKs and browser inventory | Fail | Seal process tree and make wrong transports fail locally. |
| Email | Array in XML; no verified applied transport across all lanes | Some notification fakes | `config/mail.php`, XML and notification tests | Unverified | Verify array/fake at runtime and block SMTP/API delivery. |
| Notifications and Telegram | DB queue or direct client paths | Local HTTP, notification and queue fakes in selected cases | `TelegramBotApiClient.php`, `SendTelegramNotification.php:33–34` | Unverified | Synthetic configuration, fake channels and no external egress. |
| Broadcasting and logs | Config supports network drivers; local profile selects log broadcaster | No global test-specific selection | `config/broadcasting.php`, `config/logging.php` | Unverified | Null/log broadcaster and local-only test logs. |
| Local/public filesystem | Uses app/package paths and direct root disk | Some `Storage::fake()` and temp fixtures | `config/filesystems.php:34–45`, views/cache paths | Fail | Throwaway work copy or bounded read-only source and writable scratch, canonical paths. |
| Remote object storage | Named S3-compatible disks can be selected through DB | Selected disk fakes | `config/filesystems.php:50–121` and storage controllers | Unverified | No real provider credentials, deny external traffic, fake exact disks. |
| Authentication | web/admin session; Sanctum/token rows in app DB | Synthetic factory and actingAs paths | `config/auth.php`, `routes/api.php:17`, test factories | Unverified | Verify synthetic identities, isolated token/reset/permission tables and no external OAuth. |
| Sessions and cookie scope | Array in PHPUnit; browser uses file and app boot can alter scope | Some fixture-specific overrides | `config/session.php`, `AppServiceProvider.php:64–74`, browser fixture | Unverified | Assert selected store, synthetic domains, app key and exclusive cookie namespace. |
| Browser target | External/base URL capable; dedicated fixture exists | Per-script routing and sandbox fixture | `tests/Browser/` | Unverified | Explicit local fixture origin plus isolated browser networking and storage. |
| Seed and fixture origin | Synthetic helpers exist plus separate app seeders | Individual tests select fixture logic | `database/seeders/DatabaseSeeder.php`, `tests/Concerns/` | Unverified | Verify seed paths and source of fixtures, use only synthetic data by default. |

**Matrix totals:** 20 resources, 10 Fail, 10 Unverified, **0 operationally verified isolated**. Individual safeguards exist and have static evidence. None covers the entire resource for the default suite.

Read the [isolation risk register](test-isolation-risk-register.md), [remediation plan](test-isolation-remediation-plan.md) and [verification checklist](isolation-verification-checklist.md) for the approval gate. Existing Phase 1 performance and test results remain historical.

## Checkpoint 3B resource requalification

No application resource check passed operational qualification. The offline guest will support the authorized runner after the direct Artisan gate is addressed.

| Resource | Original status | Implemented control | Verification evidence | Final status | Remaining risk |
|---|---|---|---|---|---|
| Environment and app key | Fail | No app control | Blocked by B05 | Fail | Clean environment, synthetic key, debug=false, safe paths and no inherited secrets. |
| Config, route and package cache | Unverified | No app control | Blocked by B05 | Unverified | Fresh private writable sandbox and pre-provider assertion against cached config. |
| Database | Fail | No app control | Blocked by B05 | Fail | Exact allowlisted target before boot; isolated DB/socket and controlled resets. |
| Redis | Unverified | No app control | Blocked by B05 | Unverified | Disable for ordinary tests; isolated instance for Redis-specific tests only. |
| Cache and locks | Fail | No app control | Blocked by B05 | Fail | Bound every named backend; no flush on shared resources. |
| Queue and failed jobs | Fail | No app control | Blocked by B05 | Fail | Disposable job/failed tables or explicit test doubles; clean worker profile. |
| Scheduler | Fail | No app control | Blocked by B05 | Fail | Isolated mutex, clock, workers and fake side-effect collaborators. |
| Stripe | Fail | No app control | Blocked by B05 | Fail | No live keys/network; block unapproved real transport. |
| Legacy payment gateways | Fail | No app control | Blocked by B05 | Fail | Synthetic gateway inputs and blocked SDK network/DB state. |
| Exchange APIs | Fail | No app control | Blocked by B05 | Fail | Inject fakes; no credentials and deny live/demo egress. |
| Other HTTP and subprocess egress | Fail | Offline guest probe only | B02–B04 on guest; no app ingress/egress run | Fail | Seal process tree and make wrong transports fail locally. |
| Email | Unverified | No app control | Blocked by B05 | Unverified | Verify array/fake at runtime and block SMTP/API delivery. |
| Notifications and Telegram | Unverified | No app control | Blocked by B05 | Unverified | Synthetic configuration, fake channels and no external egress. |
| Broadcasting and logs | Unverified | No app control | Blocked by B05 | Unverified | Null/log broadcaster and local-only test logs. |
| Local/public filesystem | Fail | No app control | Blocked by B05 | Fail | Throwaway work copy or bounded read-only source and writable scratch, canonical paths. |
| Remote object storage | Unverified | No app control | Blocked by B05 | Unverified | No real provider credentials, deny external traffic, fake exact disks. |
| Authentication | Unverified | No app control | Blocked by B05 | Unverified | Verify synthetic identities, isolated token/reset/permission tables and no external OAuth. |
| Sessions and cookie scope | Unverified | No app control | Blocked by B05 | Unverified | Assert selected store, synthetic domains, app key and exclusive cookie namespace. |
| Browser target | Unverified | No app control | Blocked by B05 | Unverified | Explicit local fixture origin plus isolated browser networking and storage. |
| Seed and fixture origin | Unverified | No app control | Blocked by B05 | Unverified | Verify seed paths and source of fixtures, use only synthetic data by default. |

## Current controlled execution resource evidence

| Resource | Original | Verified synthetic boundary | Remaining evidence |
|---|---|---|---|
| Environment and app key | Fail | Clean child environment, pinned synthetic key, credential checks | Honor the same profile for any future baseline selection |
| Config, route and package cache | Unverified | No host cache payload, unsafe config cache rejected, private package cache | Application cache workload parity |
| Database | Fail | Explicit pre-provider validation, guest SQLite and MariaDB with restricted schema | Application migration and production engine parity |
| Redis | Unverified | Disabled ordinarily, guest-only authenticated instance for named probes | Production profile parity |
| Cache and locks | Fail | Array, named database and isolated Redis behavior and flush verified | Business-specific lock timing |
| Queue and failed jobs | Fail | Real sync, SQL and Redis jobs, failed storage, retry, batch and chain probes | Existing application worker workloads |
| Scheduler | Fail | Database and Redis mutexes, queue worker child and fixed synthetic scope | Actual scheduler job workflows |
| Stripe | Fail | Default rejected, SDK decoded deterministic fixture, live credentials absent | Application billing regression |
| Legacy payment gateways | Fail | Ordinary gateway state absent and independent network transport blocked by guest | Provider-specific response and callback coverage |
| Exchange APIs | Fail | Exact futures transport fixtures for five venues and external egress denied | Existing business scenarios and separately authorized DEMO paths |
| Other HTTP and subprocess egress | Fail | cURL, Guzzle, streams, queued child, Chromium and Web Worker checks passed | Unlisted optional launchers remain unsupported |
| Email | Unverified | Array delivery only, named SMTP refusal, synthetic recipient verified | Business templates and notification lifecycle |
| Notifications and Telegram | Unverified | Laravel HTTP case fake and local notification fake, no real tokens | Existing provider-specific workflow cases |
| Broadcasting and logs | Unverified | Null broadcaster and restricted local log channels | Remote broadcasters remain disabled in the guest |
| Local/public filesystem | Fail | Disposable copy, read-only host snapshot, local/public/direct write and delete checks | Business-generated exports and uploads during baseline |
| Remote object storage | Unverified | Actual named driver rejected and explicit local S3 double passed | Remote provider behavior outside synthetic scope |
| Authentication | Unverified | Synthetic web identity, private application DB, no external OAuth transport | Reset, token and permission regressions |
| Sessions and cookie scope | Unverified | Array sessions, synthetic cookie name, null domain and private Chromium profile | Guest application browser session flows |
| Browser target | Unverified | Guest Chromium and dedicated worker use loopback under enforced offline mode | Business browser files and host-target scripts require a separately qualified selection |
| Seed and fixture origin | Unverified | Source manifest, excluded SQL exports/uploads, sanitized gateway and admin seeds, fixed synthetic fixtures | Existing application seed and business fixture behavior during authorized baseline |

All 20 resources have synthetic boundary evidence. Business and parity evidence in the final column remains unverified. Optional interactive browser, external DEMO, standalone operations and live provider workflows are outside the approved runner, with their inclusion requirements documented separately. The default PHPUnit configuration remains unchanged in selection. [Execution path inventory](controlled-test-execution-boundary.md) · [Verification](synthetic-safety-check-results.md#receipt-handoff-remediation)
