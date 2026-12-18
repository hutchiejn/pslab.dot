# Checklist A — GitHub Actions acceptance

Starting remote main: `228fc633902218c9437b4bf4c56341d1841b3e90`.
All commands below use the **Application/** working directory unless noted.
No production environment, account, credential, payment, database, or trading
endpoint is needed. No deployment or merge is included.

## A1. Code and test inventory

The current Composer lock is Laravel 13.48.0 / PHPUnit 12.5.45; AGENTS.md's
Laravel 10 version note is historical. CI uses PHP 8.5 (current patch),
Node 22, locked Composer/npm dependencies, SQLite and installed Playwright
Chromium. No external DB, Redis, or exchange service is used by the hosted jobs.

| Entry point | CI placement or dependency |
| --- | --- |
| `php vendor/bin/phpunit` / `php artisan test` | Laravel Unit + Feature suites; configured PHPUnit bootstrap requires isolation. PHPUnit directly is the CI entry point. |
| `tests/Isolation/{BoundaryProbe,DatabaseBoundaryProbe,ExternalBoundaryProbe,PrivateResourcesProbe}Test.php` | Explicit focused Laravel gate; pre-provider DB safety, synthetic settings, transport and storage restrictions. |
| `tests/Isolation/QueueBoundaryProbeTest.php` | Explicit SQLite queue, cache and scheduler boundary; optional Redis path requires Windows-provisioned Redis. |
| `tests/Isolation/{MariaBoundaryProbe,NetworkBoundaryProbe}Test.php`, browser-probe.mjs, http-probe.php, network-stream.php, Maria setup | Existing Windows Sandbox guest launchers provision MariaDB and guest-specific loopback probes. Not part of default phpunit.xml suites. CI has separate loopback-only proof, not equivalence for these optional services. |
| `tests/Isolation/{Laravel11Compatibility,UpgradeCompatibility}Test.php` | Explicit compatibility suites; no automatic suite entry. Explicit CI gate. |
| `npm run build` | Vite emits to repository-root assets/build and .vite/manifest.json. Build runs in browser job; never commit generated assets. |
| `node tests/Browser/AdminPlanVisibilityTest.mjs --ci` | Synthetic account, PHP server, disposable SQLite, visibility persists and subscription preserved. |
| Same script `--ci --plan-crud` (imports AdminPlanCrudTest.mjs) | Creates/updates/reads/deletes; rejects missing scripts; Cancel and subscribed deletion protected. |
| Same script `--local --coupon-crud`, `--local --stripe-billing` (imports AdminCouponCrudTest.mjs, StripeBillingTest.mjs) | Windows local fixture path; optional billing/checkout fixtures currently depend on that local mode. Not executed on CI; no real payment testing. |
| Same script `--local --marketplace`, `--local --public-bot`, `--local --tradingview-history`, `--local --marketplace-access`, `--local --blog-silo` (imports BlogSiloPublishingTest.mjs) | Existing special local CDP fixture modes, Windows PHP layout and disabled network functions. Need separate hosted port before execution; do not use ordinary app/database. |
| `node tests/Browser/{BotDetailsSidebarTest,BotListMetricsTest,DashboardTradingTest,TradingExecutionTest}.mjs` | Standalone Playwright on TradingFixture.php, synthetic DB and mock adapters. Hosted scratch path; run sequentially after build. TradingExecution includes focused backend gate and default copier paths. |
| TradingExecutionTest.mjs `--copier`, `--real-clock`, `--local` | Narrow copier mode, Windows guest real-clock worker, Windows local-only extended reconciliation; default suite is hosted. Real-clock and extended local-only modes remain separate. |
| `node tests/Browser/{BlogArticleEditorTest,Phase13ExecutionTargetCompatibilityTest,Phase13MultiTargetReviewTest}.mjs` | Standalone Playwright source/component tests. Blog editor uses Chrome channel installed on hosted Ubuntu; other two use Playwright Chromium. |
| `node tests/Browser/{BotRiskConsentModalTest,GatewayCredentialVisibilityTest,MetaPixelFunnelTest,PurchaseSuccessTrackingTest,ThemePreferenceTest}.mjs` | Node assertions / VM source tests; no browser server. |
| `node tests/Browser/{AffiliateLandingTest,CryptoToolsTest,ToolsVisualAudit}.mjs` | Developer host (`pscriptlab.test`, or external APP_URL for Affiliate). Need synthetic app/route fixture first; visual audit also needs explicit output/stage. Never target live or developer installation in CI. |
| tests/Browser/AccessStatusCenterTest.php | Laravel Dusk test uses missing Dusk dependency/base class; not in phpunit.xml. No attempt to install unrequested dependencies. |
| tests/Performance/AccessStatusPerformanceTest.php | Explicit optional performance suite, machine-sensitive timings, not default PHPUnit suite. |
| tests/Postman/RunTradingCollection.mjs, TradingCases.mjs | Newman runner uses Windows local fixture and tool provisioning per README; not part of hosted gate. |
| `composer audit --locked` and `npm audit --package-lock-only` | Separate read-only dependency audit job; does not run application code or any paid scan. |

## A2–A5. Workflow and evidence expected

- **A2:** Before PHP boot, `isolated-ci.sh` verifies no ordinary .env/config,
  rejects the normal network even with a claimed CI profile, creates a private
  namespace with only loopback and drops privileges / inherited environment.
  In that namespace the preflight rejects invalid run marker, dummy DB host and
  unsafe DB name. DatabaseBoundaryProbeTest checks resolved connection before
  provider boot. Existing Windows profile and framework guards remain active.
- **A3:** Playwright plan CRUD submits the real authenticated admin form;
  incomplete POST must not create a row, valid POST and update must reopen
  correctly, canceled delete must preserve it, protected plan must survive.
  Visibility workflow additionally proves persistence/public view/subscription.
- **A4:** TradingViewBotWebhookControllerTest terminal duplicate test exercises
  HTTP webhook route, real queued event processing and real order service, with
  only the ExchangeManager/ExchangeAdapter faked. Assert order account, symbol,
  side, quantity, client ID, no reduce-only, persisted long and duplicate
  replay without a second order. Existing Phase13 multi-target tests and
  TradingExecutionTest remain wider coverage.
- **A5:** PHPUnit full Unit/Feature; explicit authorization/ownership/privacy
  checks (ImpersonationRouteSecurityTest, UserExchangeAccountControllerTest,
  PublicBotCopierPrivacyTest), frontend build, standalone scripts and locked
  dependency audits. No live services. No raw request/response artifacts.
  Browser failure logs redact the generated admin token; all test accounts are
  synthetic. The browser job runs independently of Laravel and audits for
  early feedback. Superseded PR revisions cancel; final revision must run all.

## Evidence and baseline

Focused acceptance and broader regression are independent PR workflows.
[Run 2 on this PR](https://github.com/hutchiejn/pslab.dot/actions/runs/50240679887)
also ran the starting commit with only the hosted preflight overlaid:
2,769 tests, 336 errors and 65 failures. The PR run matched all 401
failing test identities and added one assertion-fixture error, addressed
in the following revision. The locked dependency audit is intentionally
not waived: the unchanged lockfiles reported 62 Composer advisories
(across 17 packages) and 19 npm vulnerabilities.

## Acceptance status

Prepared, not verified. A1 requires inventory in the draft PR; A2–A5 require
successful Actions evidence on the final PR revision. No starting-commit
baseline failure is established without a run. No tests are weakened for a
green result. Record failing/skipped cases and job links after CI is available.
