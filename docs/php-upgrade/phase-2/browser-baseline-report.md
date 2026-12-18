# Checkpoint 4 browser baseline

Actual browser flows executed **0**. The earlier Chromium loopback and outbound refusal checks qualify the guest transport for synthetic checks. No baseline launcher option selects application browser workflows.

| Existing suite | Cases or entry points | Required guest prerequisites and disposition |
|---|---|---|
| `AccessStatusCenterTest.php` | 16 Dusk methods | Missing installed Dusk package and shared `Tests\DuskTestCase` class. Needs guest-local app and synthetic migrations/identity. |
| `TradingExecutionTest`, `DashboardTradingTest`, `BotListMetricsTest`, `BotDetailsSidebarTest` | Four Playwright scripts | Guest-local PHP router, pinned PHP/Chromium, disposable DB and scratch, scoped app accounts. Trading execution also starts PHPUnit and uses queue/scheduler paths. The npm copier script is an alias. |
| `AffiliateLandingTest` and `playwright-workflow` | One browser test and one supplemental workflow | Existing `APP_URL` or ordinary app hostname; affiliate script explicitly requests a Chrome channel. Needs fixed guest loopback origin and a compatible guest executable. |
| `Phase13ExecutionTargetCompatibilityTest`, `Phase13MultiTargetReviewTest` | Two Playwright scripts | Use synthetic in-page markup. Need a fixed guest Chromium launch selection. |
| `BotRiskConsentModalTest`, `GatewayCredentialVisibilityTest`, `MetaPixelFunnelTest`, `PurchaseSuccessTrackingTest`, `ThemePreferenceTest` | Five Node VM scripts | Synthetic DOM mocks, source files and Node; no actual browser in these files. Need a fixed guest selection for this checkpoint. |

Login, registration, dashboard navigation, form submission, subscription and bot configuration, admin screens and public pages therefore retain their actual-browser verification gaps. [Entry-point and payload details](controlled-test-execution-boundary.md)
