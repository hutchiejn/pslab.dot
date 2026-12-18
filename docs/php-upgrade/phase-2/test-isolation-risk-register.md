# Test isolation risk register

All findings are based on read-only inspection. *Open* means the control has not been implemented and verified. *Unverified* means there is no proof for the effective environment. Exposure depends on the process/profile and existing deployment access.

| ID | Component | Finding | Evidence | Potential side effect | Severity | Required control | Status |
|---|---|---|---|---|---|---|---|
| I-01 | Environment and keys | Testing can fall through to ordinary env for omitted values | `phpunit.xml:12–19`, no `.env.testing`, dotenv loader, ordinary key/SMTP/Telegram fields present | App secrets and real endpoints can enter test state | Critical | Sealed environment with synthetic keys and explicit exclusions/allowlist | Open |
| I-02 | Bootstrap | DB guard is after provider bootstrap | `tests/CreatesApplication.php:15–26`, `app/Providers/AppServiceProvider.php:54,233` | DB access before refusal; booted environment may select real settings | Critical | Pre-autoload process preflight plus effective config check before registration/boot | Open |
| I-03 | DB identity and DDL | Name convention can pass with unintended driver/URL/host; tests run schema operations | `CreatesApplication.php:31–56`, `config/database.php:36–93`, `DatabaseManager.php:186–200`, tests/concerns | Data read, reset, migration or deletion on unintended DB | Critical | Exact driver/DSN/instance allowlist, least privileges, disposable fixture and boundary | Open |
| I-04 | DB behavior | SQLite cannot prove MariaDB engine parity | Canonical migrations, JSON/engine SQL scan, row lock and decimal code | False pass on locking, schema or accounting behavior | High | Two separate verified database profiles and compatible case selection | Open |
| I-05 | Trading | Default adapter resolution can instantiate live-capable clients | Five driver families and direct Guzzle adapters, webhook/SLTP/child callers | Real orders, account changes, credentials used or position state altered | Critical | No network or real credentials, explicit fakes and fail-closed clients | Open |
| I-06 | Billing | SDK/gateway paths can bypass HTTP fake | `StripeBillingService.php:73`, legacy gateway controllers, PayPal direct cURL | Payments, subscriptions, invoices and customer changes | Critical | Sealed runner, SDK doubles, synthetic gateway/event records and failure proof | Open |
| I-07 | HTTP boundary | Per-case Laravel fakes do not cover independent clients or subprocesses | Guzzle/streams/cURL, select test fakes, browser scripts | Network access, retries and flaky or misleading tests | High | OS/process-tree egress deny plus full transport fakes | Open |
| I-08 | Queue and scheduler | Named DB queue, failed jobs and scheduler lock ignore some defaults | `BotWebhookService.php:202–204`, `config/queue.php:39–43,89–91`, `Console/Kernel.php:20–54` | Worker or scheduler touches real queue, DB, market, trading or billing operations | Critical | Disposable tables/store, controlled worker profile, injected transports | Open |
| I-09 | Cache and Redis | Unverified stores and database-wide flush behavior | Redis definitions; `TwoFactorRateLimitTest.php:26`; `RedisStore.php:246–249` | Shared data, lock/rate limits and session disruption | Critical | Array by default, no real other stores, private Redis when required | Open |
| I-10 | Messaging | Array mail configured but independent notifications/DB settings remain | `phpunit.xml:16`, Telegram HTTP/job and SMTP configuration | Real recipients or third-party messaging service contacted | High | Synthetic contacts, verified fake transport/channel and deny SMTP/API egress | Open |
| I-11 | Filesystems | Direct local paths and named remote disks escape ordinary fakes | `config/filesystems.php:34–121`, LocalController and asset files outside storage root | Overwrite/delete user data, disclose files or mutate served artifacts | Critical | Scratch application copy or restricted mounts, exact fake disks and egress deny | Open |
| I-12 | Auth and session | Cookie scope and persistent data can inherit ordinary state | `config/auth.php`, `config/session.php`, `AppServiceProvider.php:64–74` | Real accounts, token rows or browser session touched | High | Synthetic identity/key/cookies, private stores, fake OAuth and controlled browser | Unverified |
| I-13 | Browser/operations lane | Auxiliary runners accept distinct targets or DEMO access | `tests/Browser/TradingFixture.php:75–109`, Browser scripts, `scripts/testing/RunTradingDemoTradeAcceptance.php` | Hit ordinary server or remote provider, create or read shared fixtures | High | Separate manifests, require exclusive local fixture origin, no external opt-in in default run | Open |
| I-14 | Broadcast and logging | Remote drivers possible without explicit test choice | `config/broadcasting.php:18–61`, `config/logging.php:58–76` | Outbound notifications, logs or test details sent outside isolation | High | Null/log sink for broadcasting, stderr/local scratch logs, synthetic data | Unverified |
| I-15 | Fixtures and CI | Production-like seeders and no qualified runner found | `database/seeders/DatabaseSeeder.php:24–76`, test concerns, CI inventory | Imported live records, production entitlements, or uncontained run | High | Review synthetic fixture provenance and qualify runner before CI/default suite | Unverified |
| I-16 | Cached state and child profiles | Overrides and cache paths can drift across launches | `APP_BASE_PATH` in bootstrap, inherited cache overrides, browser env set separately | Inconsistent test config or false safety gate | Medium | Pin executable and profiles, private cache paths and child effective config checks | Open |
| I-17 | Discovery and test census | Discovery can load test/boot code; number/layout differs by lane | `phpunit.xml`, browser and performance source census | Accidental early initialization and misreported coverage | Medium | Static census until allowed discovery in sealed runner | Open |
| I-18 | Evidence output | Test result and scratch locations are mixed in worktree today | `.phpunit.cache` and older JUnit; browser fixture outputs | Confused baseline comparisons and leftover test artifacts | Low | Per-run scratch logs, remove exact disposable artifacts via runner | Open |

**Totals:** 8 Critical, 7 High, 2 Medium, 1 Low. Operational resource status is tracked separately in the [20-resource matrix](test-environment-isolation.md#resource-matrix). These findings extend Phase 1 R-10, R-11, R-13, R-14, R-16, R-18 and R-19.

## Checkpoint 3B remediation tracking

No application or test files changed. File-level evidence and original severity are preserved above. B-series checks are in the [verification results](synthetic-safety-check-results.md).

| ID | Original severity | Corrective action / control implemented | Modified implementation files | Verification | Residual risk | Resolution |
|---|---|---|---|---|---|---|
| I-01 | Critical | Deferred after B05 | None | B06–B07 | Sealed environment with synthetic keys and explicit exclusions/allowlist | BLOCKED |
| I-02 | Critical | Direct Artisan pre-bootstrap ordering verified; no guard added | None | B05 | Pre-autoload process preflight plus effective config check before registration/boot | BLOCKED |
| I-03 | Critical | Deferred after B05 | None | B08–B12 | Exact driver/DSN/instance allowlist, least privileges, disposable fixture and boundary | BLOCKED |
| I-04 | High | Deferred after B05 | None | B11–B12 | Two separate verified database profiles and compatible case selection | BLOCKED |
| I-05 | Critical | Deferred after B05 | None | B15, B18 | No network or real credentials, explicit fakes and fail-closed clients | BLOCKED |
| I-06 | Critical | Deferred after B05 | None | B16, B18 | Sealed runner, SDK doubles, synthetic gateway/event records and failure proof | BLOCKED |
| I-07 | High | Repository-free offline guest verified; app runner deferred | None | B02–B04, B18–B19, B22 | OS/process-tree egress deny plus full transport fakes | PARTIALLY RESOLVED |
| I-08 | Critical | Deferred after B05 | None | B13–B14 | Disposable tables/store, controlled worker profile, injected transports | BLOCKED |
| I-09 | Critical | Deferred after B05 | None | B14 | Array by default, no real other stores, private Redis when required | BLOCKED |
| I-10 | High | Deferred after B05 | None | B21 | Synthetic contacts, verified fake transport/channel and deny SMTP/API egress | BLOCKED |
| I-11 | Critical | Deferred after B05 | None | B20 | Scratch application copy or restricted mounts, exact fake disks and egress deny | BLOCKED |
| I-12 | High | Deferred after B05 | None | B07, B20 | Synthetic identity/key/cookies, private stores, fake OAuth and controlled browser | UNVERIFIED |
| I-13 | High | Deferred after B05 | None | B05, B19 | Separate manifests, require exclusive local fixture origin, no external opt-in in default run | BLOCKED |
| I-14 | High | Deferred after B05 | None | B21 | Null/log sink for broadcasting, stderr/local scratch logs, synthetic data | UNVERIFIED |
| I-15 | High | Deferred after B05 | None | B11–B12 | Review synthetic fixture provenance and qualify runner before CI/default suite | UNVERIFIED |
| I-16 | Medium | Deferred after B05 | None | B05–B09 | Pin executable and profiles, private cache paths and child effective config checks | BLOCKED |
| I-17 | Medium | Deferred after B05 | None | B05, B10 | Static census until allowed discovery in sealed runner | BLOCKED |
| I-18 | Low | Deferred after B05 | None | B06, B20 | Per-run scratch logs, remove exact disposable artifacts via runner | UNVERIFIED |

## Approved entry-point retest

I-02 is **PARTIALLY RESOLVED**. The guard in `Application/artisan` closes the tested direct command forms before app/vendor autoload. Direct PHPUnit/pre-provider isolation remains unverified. [B05 retest](synthetic-safety-check-results.md#artisan-guard-retest)

## CP3B.1 operational retest

| Finding | Verified mitigation | Residual risk | Status |
|---|---|---|---|
| I-01 | Synthetic profile uses a clean child environment and excludes `.env` and config cache | The application and dependencies still need a reviewed, sanitized payload | PARTIALLY RESOLVED |
| I-02 | B05 Artisan pre-autoload, B10 project XML and Laravel test factory, pre-bootstrap browser PHP hook | Raw PHPUnit can skip the XML and initiate plain test code. Standalone launchers can select their own path. | PARTIALLY RESOLVED |
| I-03, I-16 | Guest SQLite `SELECT 1`, pinned runtime, invalid profile and cache rejections | Both effective Laravel DB profiles and alternate connections remain unqualified | PARTIALLY RESOLVED |
| I-07, I-13 | Guest mappings, runtime network checks and PowerShell child connection denial | Independent transports, browser runtime and all real-app paths still require evidence | PARTIALLY RESOLVED |
| I-17, I-18 | Fixed synthetic check set and per-run temporary evidence | Full-suite discovery, browser output and resource cleanup remain unqualified | BLOCKED |

All original findings remain open. The original 20-resource application matrix still has 0 qualified resources. [Current evidence](synthetic-safety-check-results.md#cp3b1-sandbox-retest)

## Revised boundary evidence

I-01 and I-02 remain partially resolved. The supported runner supplies a sanitized payload and synthetic settings. Both configured PHPUnit and the actual Laravel factory refuse an invalid launch. I-07 and I-13 now have operational guest egress evidence for PHP clients and Chromium, with real application integrations and browser cases still pending. I-11 and I-18 have a verified read-only staging share and a private guest scratch filesystem. Named storage and cleanup behavior still require their own gates. The source findings remain visible until the later profiles and integrations are qualified. [Controlled boundary](controlled-test-execution-boundary.md)

I-03 now has a verified SQLite target guard after configuration resolution and before provider registration. CP3B.3 verified the live guest MariaDB schema, restricted grants and representative engine semantics, narrowing I-04 without establishing production parity. I-16 and I-18 remain open for the MariaDB runner because the final receipt was absent despite passing fixture events. CP3B.4–CP3B.7 controls remain pending. [Database evidence](database-profile-guide.md)

### Receipt and queue retest

The corrected result handoff closes the I-16/I-18 missing-receipt gap for the SQLite and MariaDB synthetic modes. I-08 and I-09 have operational evidence for named SQL and Redis queue/cache targets, default session mode, failed jobs, batching, retries, distributed scheduler mutexes, separate Redis databases and cache flush isolation. Application worker workloads, production infrastructure parity and the complete baseline remain separate acceptance gates. [Queue results](synthetic-safety-check-results.md#cp3b4-queue-cache-and-scheduler-resources)

### Final synthetic disposition

I-01–I-03 have verified clean environment, preflight and resolved database controls. I-04 has verified engine-specific synthetic evidence. I-05–I-07 have the guest network boundary and tested fixture transport refusals. I-08–I-09 have explicit private queue/cache verification. I-10–I-15 have synthetic message, storage, session, auth, profile and artifact evidence, and I-16–I-18 have runtime, fixed test selection and receipt validation. No critical issue remains within the verified synthetic selection. Business regressions, classifying existing baseline cases for each database profile, actual browser workflows and production parity still need separate evidence. [Resource matrix](test-environment-isolation.md#current-controlled-execution-resource-evidence)
