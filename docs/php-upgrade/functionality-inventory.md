# System functionality inventory

The path names in this table are relative to `Application/` unless noted. Admin routes use the configured `adminPath()` prefix and public/user routes may have a locale prefix. Test names are existing examples, including tests outside this phase's executed subset. A routed integration may be disabled by settings in a deployed environment.

| Module | Functionality | Entry point | Related files and state | Dependencies | Existing tests / verification gap | Risk |
|---|---|---|---|---|---|---|
| Public site | Home, pricing, FAQ, feature listing, contact, legal/CMS pages, sitemap, locale, cookies and popup | `routes/web.php`, root static public files and front controller | `LandingController`, `GlobalController`, `ExtraController`, page/menu/language models, Blade | Localization, storage, active settings, SEO helpers | `LegacyHomepageBrandingTest`, asset tests. Smoke all public pages in each supported locale. | Medium |
| Registration and login | Register, email verify/resend, login/logout, reset, 2FA, profile completion | `Auth::routes`, custom auth routes | `Auth/*Controller`, auth and rate-limit middleware, `User`, `EventServiceProvider` | Laravel UI, sessions, mail, Google2FA, CAPTCHA | `EmailVerificationRateLimitTest`, `TwoFactorRateLimitTest`. Full lifecycle and OTP replay need runtime proof. | High |
| OAuth and tool bridging | Social login/linking, trusted custom tool domain and session return | `oauth` groups and signed bridge routes | `TradingviewToolDomainService`, `ToolAuthenticationService`, Socialite config and `AppServiceProvider` | Socialite, Microsoft and VK providers, state/cookies, HTTPS | `ToolAuthenticationServiceTest` and tool-domain/service tests. Stage callback/logout flows. | High |
| Account and admin authorization | Profile/account/security settings, permissions, admin authentication, audit logs, controlled impersonation | User settings and configured admin routes | `User/SettingsController`, admin Auth/User/Account controllers, `Policies/`, impersonation middleware/service, logs | Laravel guards, encrypted sessions, mail, 2FA | `BillingSecurityTest` and scoped authorization tests. Verify the whole role matrix. | Critical |
| Plans and promotions | Display public plans by eligibility, intervals, savings, discounts/coupons, tax | Public pricing, subscribe/checkout, admin plans/coupons/taxes | `Plan`, `PlanDisplayService`, `Coupon`, checkout requests/controllers, promotion services | DB JSON plan features, Stripe catalog, affiliate settings | `PlanYearlySavingsTest`, `PlanDisplayServiceTest`, promotion and pricing asset tests. | High |
| Stripe checkout | Select plan, checkout, trial, payment state, success and purchase confirmation | `subscribe`, localized `checkout`, `ipn/stripe_checkout` | `User/CheckoutController`, `StripeCheckoutController`, `StripeBillingService`, `Transaction`, `SubscriptionManager` | Stripe SDK, DB, idempotency refs, notifications | `SubscribeStripeResubscribeTest`, `StripeBillingServiceSecurityTest`, purchase assets. Fake provider round trip. | Critical |
| Stripe lifecycle | Signature validation, invoice/subscription webhooks, setup intents, payment methods, recovery, cancel/resume, plan changes | `POST /stripe/webhook`; user billing settings and scheduled subscription commands | `StripeWebhookController`, billing requests/services, `StripeSetupIntentUsage`, `Subscription` | Stripe, DB constraints, Carbon, trusted URLs, queue/notifications | `StripeBillingLifecycleSyncTest`, `BillingSecurityTest`, `StripeTrustedUrlServiceTest`, reminder tests. | Critical |
| Other gateways | Payment creation and return/IPN for PayPal Express, Mollie and Razorpay, admin gateway configuration | Localized `ipn/*`, checkout and admin settings | `Http/Controllers/Gateways/`, payment gateway models/settings, `vironeer/Paypal/`, transactions | Local PayPal SDK, Mollie, Razorpay, cURL/TLS | No equivalent Phase 1 behavioral evidence per provider. Replay verified callbacks through fakes, check corrupted payloads and money units. | Critical |
| Entitlements | Free registration subscription, paid upgrades/downgrades, renew/expire/delete, pending feature changes, bot/copy quotas | Subscription controllers, Registered event, subscription commands | `SubscriptionManager`, `CreateFreeSubscription`, `Subscription`, `ScriptAccessService`, `BotPlanAccessService`, lifecycle services | DB locks/timestamps, mail, clock and plan configuration | Lifecycle and bot limit tests, `CopierSubscriptionEnforcementTest`. Compare near-boundary reminders and grace intervals. | Critical |
| TradingView scripts | Public list/detail and metrics; admin categories, markets, upload and publishing; username approval and partial/granted/declined/removed access | `scripts`, admin `scripts` and `tradingview`; dashboard, `/api/access-status` | `ScriptController`, `ScriptMetricsUpdater`, `UserActivationService`, `ScriptAccessService`, `AccessStatusService`, models and status composer | Spreadsheet parser, plan feature JSON, DB, Blade/JS | `ScriptAccessServiceTest`, `ScriptMetricsUpdaterTest`, `UserActivationServiceTest`, `AutomaticPartialStatusTest`, `ScriptPerformanceAuthorizationTest`. | High |
| Tools and reporting | TradingView/strategy analysis, subscription-gated results and tables, uploads, tool usage and analytics | Analyzer routes, `/api/analyze-trades`, admin analysis and tool usage | `AdminScriptAnalysisController`, `Trading/`, tool tracking middleware/services, strategy table views/assets | PhpSpreadsheet, Excel/CSV, formulas, JS chart/table renderers | `PerformanceMetricsCalculatorServiceTest`, `ExcelFileParserServiceCsvTest`, `StrategyPerformanceTableServiceTest`, analyzer error tests. | High |
| Public Bot Marketplace | Public list/detail/filters, real+imported performance, active positions and masked/synthetic copier projection | `marketplace`, public bot legacy aliases and copy routes; admin bot public edit | `PublicBotController`, `PublicBotPerformanceService`, `BotPerformanceBreakdownService`, copier projections, public Blade | DB, localization, Chart.js, availability/plan switches | `PublicBotPerformanceServiceTest`, `PublicBotCopierPrivacyTest`, `PublicBotSyntheticCopierTest`, marketplace assets. | High |
| TradingView bot history | XLSX/CSV intake, symbol validation, recalculate/re-import/clear, admin summary | Admin trading-bot public edit/import/clear | `TradingViewBotHistoryImportService`, parser and calculator, `BotImportedTrade`, model history relations | Spreadsheet, DB transactions, original settings and first real entry | `TradingViewBotHistoryImportTest`, `TradingViewImportPerformanceSnapshotTest`. | Critical |
| Bot management | Create/edit/pause/activate, margin/leverage, setup alerts, token rotation, targets, symbols/history | User dashboard/bots and admin trading-bot/symbol groups | `User/BotController`, `BotCreationService`, `BotActivationService`, `BotPauseService`, `Bot`, target, event and history models | Entitlements, adapter capability, DB locks, live/demo permissions | Bot creation, activation, pause, multi-target and asset tests. | Critical |
| Exchange accounts | Create/edit/test/disable credentials, scope discovery, exchange-market/retirement settings | User exchange-account group; admin exchanges | `ExchangeAccountController`, `ExchangeAccountService`, `ExchangeAccountIdentityService`, `ExchangeApiKey`, exchange settings | Crypt, HTTP signing, TLS, ownership/impersonation policy | Registry, manager, connection/security and adapter tests. Verify each configured venue/market and missing permission. | Critical |
| Webhook execution | Validate TradingView alerts, dedup, async processing, waiting-for-flat and position-aware action | `POST /api/v1/bot/webhook/{webhookToken}`, legacy TradingView route | `Webhooks/TradingViewBotWebhookController`, `TradingViewWebhookMiddleware`, `BotWebhookService`, `ProcessBotWebhookEvent` | Throttling, queue, DB, exchange adapters and execution | Webhook tests, `Phase13MultiExchangeExecutionTest`, open/close idempotency tests. | Critical |
| Order and position lifecycle | Open/close/reverse/recover, position accounting, scale-in protection, pending sync, position history | Bot webhook, manual actions and scheduler paths | `BotOrderExecutionService`, order/position/execution models, `SyncClosedBotPosition`, reconciliation jobs | `ExchangeManager`, `ExchangeOrderRulesService`, Binance/Bybit/Bitget/KuCoin/OKX spot and futures bindings, BCMath | `BotOpenOrderIdempotencyTest`, `BotCloseOrderIdempotencyTest`, `BotCloseFillProofTest`, `NormalizedExchangeDataTest`, `ScaleInProtectionRecoveryTest`. | Critical |
| Manual Multi-Coin | Multi-venue targets and allocations, preparation, release-gated execution, demo evidence, reconciliation, settlement/recovery | Bot manual trade/target UI, admin/rehearsal commands and guards | `BotManualCoin*Service`, dispatch/observation models, release/authorization config, vendor demo adapters | Decimal math, queue/DB locks, explicit capability and release gates | `ManualMultiCoinPhase3SafetyReviewTest`, `ManualCoinDispatchStateMachineTest`, `ManualCoinExactFillSetReviewTest`, venue-specific tests. | Critical |
| Automation and protection | Parent scheduled opens/closes, date/price triggers, position-scoped actions, SL/TP, protection repair | Bot actions routes, schedule and per-symbol/worker jobs | `BotScheduledAction*Service`, `BotSlTpService`, `QueueBotScheduledActions`, `QueueSymbolSlTpEvaluation`, `QueueDegradedScaleInProtection` | DB cache/locks, queue, timezones, shared prices and order service | `BotScheduledActionTimezoneTest`, `BotScheduledMultiTargetSafetyTest`, SL/TP direction/semantics and reconciliation tests. | Critical |
| Copiers and shared bots | Public copy, share-link acceptance, detach/toggle/suspend, parent-to-child fan-out | Marketplace copy, `copy-trade/{shareCode}`, user shares, copier subscription scheduler | `PublicBotCopierService`, `BotCopierLifecycleService`, `BotShareController`, `PropagateParentAction`, `ExecuteChildBotAction` | Plans, owner permissions, DB target scope, queue and exchange | `CopierSubscriptionEnforcementTest`, `PublicBotCopierPrivacyTest`, scheduled copy compatibility tests. | Critical |
| Prices and symbols | Price collection/cache, exchange catalog sync, top symbols, ranks and retirement | `prices:collect`, admin exchanges/symbols, collect jobs/commands | `Symbol`, `TopSymbolsFetchService`, `CoinGeckoTopSymbolsFetchService`, retirement services | Exchange public APIs, CoinGecko, rate limit and scheduled jobs | Symbol, exchange and market compatibility tests. Verify bounded retries and stale cache handling. | High |
| Dashboard and histories | Cached totals, cumulative/month/symbol/bot reporting, live P&L panel, activity/operation logs | User dashboard/bot details, admin dashboards, metric and P&L commands | `DashboardController`, `UserBotDashboardMetricService`, `BotPerformanceBreakdownService`, `RefreshBotDashboardMetrics`, direct assets | DB-only aggregate render, scheduled queue + Chart.js; separate live-position read paths | Dashboard reporting/migration/source contracts and public performance tests. Verify query count, ownership, and closed-state filter. | High |
| Affiliates | Referral attribution, promotions, eligible commission, materials, payouts, admin review | `r/{code}`, public affiliates, user settings and admin affiliates | `ReferralTrackingService`, `AffiliateCommissionService`, `AffiliatePayoutRequestService`, materials controllers/services/models | Cookies/session, DB, SVG/ZIP/file delivery through storage | `AffiliateSystemTest`, `AffiliatePayoutRequestServiceTest`, `AffiliateMaterialsTest`, affiliate pages/features. | High |
| Messaging and email | Verification/password, subscription and billing events, admin/user notifications, queued Telegram and preference-driven routing | Account/admin Telegram settings, signed-secret webhook, scheduler and events | `TelegramPairingService`, `TelegramNotificationRouter`, `SendTelegramNotification`, `Notifications/`, SMTP and templates | SMTP, Telegram HTTP, database, jobs, mailers | `TelegramPairingTest`, `TelegramWebhookSecurityTest`, `SendTelegramNotificationTest`, subscription reminder tests. | High |
| Marketing and event reporting | Sales notification feed/display, referral banners, purchase funnel events, tracking, ads | Sales notifications API, admin popup/ads/settings, purchase confirmation and analyzer pages | Sales notification models/controllers, `PurchaseTrackingService`, `ToolUsageTracking`, pixel assets | DB, storage, external browser analytics, cookie/consent | Marketing asset tests and affiliate promotion tests. Validate synthetic per-event dedup and audience rules. | Medium |
| Admin content and media | Menus, pages, FAQs, blog categories/articles/comments, translations, SEO, images, AI image generation | Admin navigation/blog/other/settings, public blog and images | Blog service, `Engines/`, native image methods, CMS models, views | OpenAI, Stability AI, Replicate and ModelsLab engine adapters, GD/WebP, Intervention Image, SEO/sitemap | Blog and branding-specific evidence where present. Legacy engine and image/version changes require focused fakes. | High |
| Storage, installer and extension settings | File/image uploads, chunking, disk providers, captcha, OAuth/currency/settings, license/install prerequisites | Admin storage/extension settings, uploaded content entrypoints, installer routes/guards | `vironeer/Installer/`, `vironeer/chunk-upload/`, storage/config providers, app methods and helpers | Local/Flysystem/S3, legacy SDKs, TLS, file permissions, PHP upload limits | Static review and domain tests. Stage file upload, storage and installer view flows with synthetic fixtures and isolated files. | High |
| Operations and maintenance | Keyed scheduler invocation, system health/log viewer and run-now controls, failed jobs/recovery, retention/sitemap cleanup | `/cronjob`, admin system and user operations, `artisan` | `CronJobController`, `Console/Kernel`, `SystemOperationsMonitorService`, `EventServiceProvider`, `LogViewerService` | DB queues/cache, environment and process supervisor, command allow-lists | `CronJobSecurityTest`, `SystemOperationsMonitorServiceTest`, `UserOperationsMonitorTest`, architecture checks. | Critical |
| Runtime data and support tooling | Canonical schema, seed data, scoped test schemas, operational CLI diagnostics | `database/`, `routes/console.php`, Artisan command discovery, `scripts/`, `tools/` | Models, migrations, seeders, factories, isolated safety jobs and diagnostic scripts | PDO, SQL differences, migrations, file/console contracts | Seeders and focused model/schema tests. Review standalone scripts before any use. | Critical |

## Background execution inventory

`Console/Kernel.php` schedules prices, bot P&L, parent scheduled actions, degraded scale-in protection, and SL/TP every minute with shared database scheduling locks. It staggers free renewal, plan enforcement, expiry/recovery reminders, pending feature changes, Stripe overdue sync, and expired image cleanup across five-minute windows. It enqueues the dashboard cache refresh every 30 minutes. Hourly work cleans unpaid transactions and expired subscriptions and enforces copier subscriptions. Daily work generates the sitemap, sends exchange retirement notices and prunes operations records. A keyed HTTP entry can invoke the scheduler. `EventServiceProvider` attaches queue and scheduler monitoring. The current queue jobs also cover webhook execution, child actions/SLTP, price/symbol batches, reconciliation, protective cleanup and Telegram delivery.

## Route and runtime coverage

The entry point appendix enumerates literal route declarations, before inherited locale, admin and API prefixes or middleware. Framework-generated auth/resource operations, installer provider routes, closures, conditional feature switches, and deployment-specific host routing require an isolated `route:list` comparison later. `routes/channels.php` exists. The current route provider attaches web, admin and API files, so broadcasting channel reachability should be established from deployed provider configuration. The complete PHP corpus sizes and file groups are in the [source report](source-code-compatibility.md). Feature, unit, browser and performance suites are listed in the [baseline report](baseline-test-report.md).

## Literal route declarations

### `Application/routes/admin.php`

| Source line | Declaration | URI or resource, before inherited groups |
|---:|---|---|
| 17 | GET | `/` |
| 18 | GET | `login` |
| 19 | POST | `login` |
| 20 | GET | `password/reset` |
| 21 | POST | `password/reset` |
| 22 | GET | `password/reset/{token}` |
| 23 | POST | `password/reset/change` |
| 24 | POST | `logout` |
| 26 | GET | `2fa/verify` |
| 27 | POST | `2fa/verify` |
| 34 | GET | `/` |
| 35 | GET | `charts/earnings` |
| 36 | GET | `charts/users` |
| 37 | GET | `charts/logs` |
| 41 | GET | `/` |
| 42 | GET | `view/{id}` |
| 43 | GET | `readall` |
| 44 | DELETE | `deleteallread` |
| 48 | POST | `{user}/bot-demo-visibility` |
| 49 | POST | `{user}/edit/change/avatar` |
| 50 | DELETE | `{user}/edit/delete/avatar` |
| 51 | POST | `{user}/edit/sentmail` |
| 52 | GET | `{user}/edit/logs` |
| 53 | GET | `{user}/edit/logs/get/{userLog}` |
| 54 | GET | `logs/{ip}` |
| 55 | GET | `impersonation/logs` |
| 56 | POST | `{user}/impersonate` |
| 59 | POST | `impersonation/leave` |
| 63 | RESOURCE | `users` |
| 66 | GET | `/` |
| 67 | GET | `{image}/download` |
| 68 | GET | `{image}/edit` |
| 69 | POST | `{image}/update` |
| 70 | DELETE | `{image}` |
| 71 | POST | `multiDelete` |
| 74 | RESOURCE | `subscriptions` |
| 76 | RESOURCE | `transactions` |
| 78 | RESOURCE | `plans` |
| 81 | GET | `materials/{material}/preview` |
| 82 | RESOURCE | `materials` |
| 83 | GET | `/` |
| 84 | GET | `commissions` |
| 85 | POST | `commissions/{commission}/status` |
| 86 | GET | `payout-requests` |
| 87 | GET | `payout-requests/{payoutRequest}` |
| 88 | POST | `payout-requests/{payoutRequest}/status` |
| 89 | GET | `{user}` |
| 95 | GET | `categories/slug` |
| 96 | RESOURCE | `categories` |
| 98 | GET | `markets/slug` |
| 99 | RESOURCE | `markets` |
| 101 | GET | `slug` |
| 102 | POST | `{category_id}/upload` |
| 103 | POST | `{category_id}/files/load` |
| 104 | DELETE | `{category_id}/files/{id}/delete` |
| 106 | GET | `plan-items` |
| 107 | POST | `{script}/toggle-status` |
| 110 | RESOURCE | `scripts` |
| 113 | RESOURCE | `coupons` |
| 116 | GET | `/` |
| 117 | GET | `{id}` |
| 118 | POST | `{id}/reply` |
| 119 | DELETE | `{id}` |
| 123 | GET | `pending` |
| 124 | GET | `approved` |
| 125 | GET | `partial` |
| 126 | GET | `expired` |
| 127 | GET | `declined` |
| 128 | GET | `removed` |
| 129 | GET | `{tradingviewUsername}/script-access` |
| 130 | POST | `{tradingviewUsername}/script-access` |
| 131 | POST | `{tradingviewUsername}/bulk-script-access` |
| 132 | POST | `{tradingviewUsername}/remove-script-access` |
| 133 | POST | `{tradingviewUsername}/approve-with-access` |
| 134 | POST | `{tradingviewUsername}/approve` |
| 135 | POST | `{tradingviewUsername}/decline` |
| 136 | POST | `{tradingviewUsername}/remove` |
| 137 | POST | `{tradingviewUsername}/restore` |
| 141 | GET | `/` |
| 142 | GET | `public` |
| 143 | GET | `public/{bot}/edit` |
| 144 | POST | `public/{bot}` |
| 145 | POST | `public/{bot}/metrics-visibility` |
| 146 | POST | `public/{bot}/tradingview-history` |
| 147 | DELETE | `public/{bot}/tradingview-history` |
| 148 | POST | `public/{bot}/synthetic-copiers` |
| 149 | POST | `public/{bot}/synthetic-copiers/random` |
| 150 | DELETE | `public/{bot}/synthetic-copiers/{syntheticCopier}` |
| 151 | POST | `public/{bot}/unlist` |
| 152 | GET | `bots` |
| 153 | POST | `bots/{bot}/execution-settings-access` |
| 154 | POST | `bots/{bot}/pause` |
| 155 | POST | `bots/{bot}/resume` |
| 156 | POST | `symbols/collect` |
| 157 | POST | `symbols/status` |
| 158 | POST | `symbols/{symbol}/enable` |
| 159 | POST | `symbols/{symbol}/disable` |
| 160 | RESOURCE | `symbols` |
| 161 | GET | `webhook-logs` |
| 162 | GET | `order-logs` |
| 163 | GET | `settings` |
| 164 | POST | `settings` |
| 165 | GET | `testing-access` |
| 166 | POST | `testing-access` |
| 170 | GET | `/` |
| 171 | GET | `{exchange}/edit` |
| 172 | POST | `{exchange}` |
| 173 | POST | `{exchange}/enable` |
| 174 | POST | `{exchange}/disable` |
| 175 | GET | `{exchange}/settings` |
| 176 | POST | `{exchange}/settings` |
| 180 | GET | `/` |
| 181 | GET | `{advertisement}/edit` |
| 182 | POST | `{advertisement}` |
| 186 | GET | `/` |
| 187 | GET | `logs` |
| 188 | GET | `fingerprints` |
| 189 | GET | `fingerprints/{id}` |
| 190 | POST | `fingerprints/{id}/block` |
| 191 | POST | `fingerprints/{id}/unblock` |
| 192 | GET | `daily-stats` |
| 193 | GET | `abuse-report` |
| 198 | POST | `navbarMenu/nestable` |
| 199 | RESOURCE | `navbarMenu` |
| 200 | POST | `footerMenu/nestable` |
| 201 | RESOURCE | `footerMenu` |
| 205 | GET | `categories/slug` |
| 206 | RESOURCE | `categories` |
| 207 | GET | `articles/slug` |
| 208 | GET | `articles/categories/{lang}` |
| 209 | RESOURCE | `articles` |
| 210 | GET | `comments` |
| 211 | GET | `comments/{id}/view` |
| 212 | POST | `comments/{id}/update` |
| 213 | DELETE | `comments/{id}` |
| 217 | GET | `general` |
| 218 | POST | `general/update` |
| 220 | GET | `generation` |
| 221 | POST | `generation/update` |
| 224 | GET | `/` |
| 225 | GET | `{engine}/edit` |
| 226 | POST | `{engine}` |
| 227 | POST | `{engine}/default` |
| 231 | GET | `/` |
| 232 | GET | `{oauthProvider}/edit` |
| 233 | POST | `{oauthProvider}` |
| 234 | POST | `{oauthProvider}/default` |
| 238 | GET | `/` |
| 239 | GET | `edit/{storageProvider}` |
| 240 | POST | `edit/{storageProvider}` |
| 241 | POST | `connect/{storageProvider}` |
| 242 | POST | `default/{storageProvider}` |
| 246 | GET | `/` |
| 247 | GET | `{captchaProvider}/edit` |
| 248 | POST | `{captchaProvider}` |
| 249 | POST | `{captchaProvider}/default` |
| 253 | GET | `/` |
| 254 | POST | `update` |
| 255 | POST | `test` |
| 259 | GET | `/` |
| 260 | POST | `update` |
| 264 | GET | `/` |
| 265 | GET | `{extension}/edit` |
| 266 | POST | `{extension}` |
| 270 | GET | `/` |
| 271 | GET | `{gateway}/edit` |
| 272 | POST | `{gateway}` |
| 276 | GET | `/` |
| 277 | POST | `settings/update` |
| 278 | GET | `{mailTemplate}/edit` |
| 279 | POST | `{mailTemplate}` |
| 282 | RESOURCE | `taxes` |
| 284 | GET | `pages/slug` |
| 285 | RESOURCE | `pages` |
| 287 | RESOURCE | `admins` |
| 290 | POST | `sort` |
| 291 | GET | `translate/{code}` |
| 292 | POST | `translate/{code}/export` |
| 293 | POST | `translate/{code}/import` |
| 294 | POST | `{id}/update` |
| 295 | GET | `translate/{code}/{group}` |
| 298 | RESOURCE | `languages` |
| 300 | RESOURCE | `seo` |
| 309 | GET | `/` |
| 310 | GET | `create` |
| 311 | POST | `/` |
| 312 | GET | `popup-settings` |
| 313 | POST | `popup-settings` |
| 314 | GET | `{salesNotificationCustomer}/edit` |
| 315 | PUT | `{salesNotificationCustomer}` |
| 316 | DELETE | `{salesNotificationCustomer}` |
| 321 | GET | `custom-css` |
| 322 | POST | `custom-css/update` |
| 323 | GET | `popup-notice` |
| 324 | POST | `popup-notice/update` |
| 325 | GET | `sales-notifications` |
| 328 | GET | `sales-notifications/create` |
| 331 | GET | `sales-notifications/popup-settings` |
| 334 | GET | `sales-notifications/{salesNotificationCustomer}/edit` |
| 340 | RESOURCE | `features` |
| 341 | RESOURCE | `faqs` |
| 344 | POST | `ckeditor/upload` |
| 347 | GET | `info` |
| 348 | GET | `info/cache` |
| 350 | GET | `maintenance` |
| 351 | POST | `maintenance` |
| 353 | GET | `operations` |
| 354 | POST | `operations/{taskKey}/run` |
| 359 | GET | `logs` |
| 360 | GET | `logs/download` |
| 363 | POST | `logs/clear` |
| 368 | GET | `/` |
| 369 | POST | `key-generate` |
| 370 | POST | `key-remove` |
| 371 | POST | `run` |
| 374 | GET | `editor-files` |
| 375 | DELETE | `editor-files/{editorFile}` |
| 379 | GET | `/` |
| 380 | POST | `details` |
| 381 | POST | `password` |
| 382 | POST | `2fa/enable` |
| 383 | POST | `2fa/disable` |

### `Application/routes/api.php`

| Source line | Declaration | URI or resource, before inherited groups |
|---:|---|---|
| 17 | GET | `/user` |
| 27 | POST | `analyze-trades` |
| 28 | GET | `sales-notifications` |
| 29 | POST | `sales-notifications/{salesNotificationCustomer}/displayed` |
| 41 | GET | `access-status` |
| 50 | POST | `analyze-trades` |

### `Application/routes/web.php`

| Source line | Declaration | URI or resource, before inherited groups |
|---:|---|---|
| 16 | GET | `cronjob` |
| 17 | VIEW | `maintenance` |
| 18 | POST | `stripe/webhook` |
| 27 | POST | `api/v1/bot/webhook/{webhookToken}` |
| 40 | POST | `webhooks/tradingview/{webhookToken}` |
| 53 | POST | `webhooks/telegram` |
| 68 | GET | `copy-trade/{shareCode}` |
| 71 | POST | `copy-trade/{shareCode}/accept` |
| 78 | GET | `paypal_express` |
| 79 | GET | `stripe_checkout` |
| 80 | GET | `mollie` |
| 81 | POST | `razorpay` |
| 84 | GET | `r/{code}` |
| 87 | GET | `cookie/accept` |
| 88 | GET | `popup/close` |
| 91 | GET | `login` |
| 92 | POST | `login` |
| 93 | POST | `logout` |
| 94 | MATCH | `logout/bridge` |
| 99 | GET | `register` |
| 100 | POST | `register` |
| 102 | GET | `register/success` |
| 108 | GET | `{provider}` |
| 109 | GET | `{provider}/callback` |
| 112 | GET | `data/complete` |
| 113 | POST | `data/complete` |
| 117 | GET | `password/reset` |
| 118 | POST | `password/email` |
| 119 | GET | `password/reset/{token}` |
| 120 | POST | `password/reset` |
| 122 | GET | `email/verify` |
| 123 | POST | `email/verify/email/change` |
| 124 | GET | `email/verify/{id}/{hash}` |
| 125 | POST | `email/resend` |
| 129 | GET | `2fa/verify` |
| 130 | POST | `2fa/verify` |
| 134 | GET | `/` |
| 139 | GET | `{checkout_id}` |
| 140 | POST | `{checkout_id}/coupon/apply` |
| 141 | POST | `{checkout_id}/coupon/remove` |
| 142 | POST | `{checkout_id}/proccess` |
| 147 | GET | `/` |
| 148 | POST | `{id}/update` |
| 149 | DELETE | `{id}` |
| 152 | GET | `operations` |
| 154 | VIEW | `tutorials/tradingview` |
| 157 | GET | `/` |
| 158 | GET | `create` |
| 159 | POST | `/` |
| 160 | GET | `{exchangeApiKey}/edit` |
| 161 | PUT | `{exchangeApiKey}` |
| 162 | POST | `{exchangeApiKey}/test` |
| 166 | DELETE | `{exchangeApiKey}` |
| 170 | POST | `leave` |
| 176 | GET | `/` |
| 177 | GET | `create` |
| 178 | POST | `/` |
| 179 | GET | `{bot}` |
| 180 | GET | `{bot}/logs` |
| 181 | GET | `{bot}/snapshot` |
| 182 | GET | `{bot}/edit` |
| 183 | PUT | `{bot}` |
| 184 | PATCH | `{bot}/copy-symbol-filter` |
| 185 | POST | `{bot}/pause` |
| 186 | POST | `{bot}/resume` |
| 187 | POST | `{bot}/confirm-exchange-flat` |
| 188 | POST | `{bot}/rotate-webhook-token` |
| 189 | POST | `{bot}/open-position` |
| 190 | POST | `{bot}/execution-targets` |
| 191 | PATCH | `{bot}/execution-targets/{target}` |
| 192 | PATCH | `{bot}/entry-direction` |
| 193 | PATCH | `{bot}/execution-rules` |
| 194 | PATCH | `{bot}/execution-end-date` |
| 195 | PATCH | `{bot}/entry-execution-limit` |
| 196 | POST | `{bot}/close-position` |
| 197 | POST | `{bot}/scale-in` |
| 198 | POST | `{bot}/add-margin` |
| 199 | GET | `{bot}/scheduled-actions/price` |
| 200 | POST | `{bot}/scheduled-actions` |
| 201 | DELETE | `{bot}/scheduled-actions/{scheduledAction}` |
| 202 | MATCH | `{bot}/sl-tp` |
| 203 | POST | `{bot}/duplicate` |
| 204 | GET | `{bot}/shares` |
| 205 | POST | `{bot}/shares` |
| 206 | PATCH | `{bot}/shares/settings` |
| 207 | DELETE | `{bot}/shares/{share}` |
| 208 | POST | `{bot}/shares/{copier}/toggle` |
| 212 | GET | `/` |
| 213 | POST | `details/update` |
| 214 | GET | `telegram` |
| 215 | POST | `telegram/connect` |
| 216 | POST | `telegram/disconnect` |
| 217 | POST | `telegram/test` |
| 218 | POST | `telegram/preferences` |
| 219 | GET | `access` |
| 220 | GET | `access/scripts` |
| 221 | GET | `affiliate` |
| 222 | GET | `affiliate/materials` |
| 223 | GET | `affiliate/materials/{material}/preview` |
| 224 | GET | `affiliate/materials/{material}/download` |
| 225 | POST | `affiliate/payout` |
| 226 | POST | `affiliate/request-payout` |
| 227 | GET | `subscription` |
| 228 | GET | `billing` |
| 229 | MATCH | `subscription/manage-billing` |
| 230 | POST | `billing/setup-intent` |
| 231 | POST | `billing/payment-method` |
| 232 | POST | `billing/cancel` |
| 233 | POST | `billing/resume` |
| 234 | GET | `subscription/success/{checkout_id}` |
| 235 | POST | `set-tradingview-username` |
| 236 | GET | `payment-history` |
| 237 | GET | `password` |
| 238 | POST | `password/update` |
| 239 | GET | `2fa` |
| 240 | POST | `2fa/enable` |
| 241 | POST | `2fa/disabled` |
| 247 | GET | `/` |
| 248 | GET | `/api/strategies/{id}` |
| 249 | POST | `/api/check-username` |
| 250 | GET | `/api/username-status` |
| 251 | POST | `/api/check-strategy-data` |
| 254 | POST | `/api/strategy-metrics` |
| 259 | POST | `/api/strategy-details` |
| 263 | GET | `/api/access-status` |
| 266 | GET | `api/tool-auth-status/{toolName}` |
| 271 | GET | `/about` |
| 272 | VIEW | `/copy-trading` |
| 273 | GET | `/affiliates` |
| 274 | GET | `/affiliates/terms` |
| 275 | GET | `/terms` |
| 276 | GET | `/privacy` |
| 277 | GET | `/refund` |
| 278 | GET | `/disclaimer` |
| 281 | GET | `/pages/home` |
| 282 | GET | `/old-home` |
| 283 | GET | `/load-more-scripts` |
| 286 | GET | `/explore` |
| 287 | POST | `generate` |
| 288 | GET | `{id}/view` |
| 289 | GET | `download/{id}/{name}` |
| 292 | GET | `features` |
| 294 | GET | `pricing` |
| 295 | POST | `pricing/{id}/{type}` |
| 299 | GET | `bots/public` |
| 300 | GET | `bots/public/{slug}` |
| 301 | POST | `bots/public/{slug}/copy` |
| 303 | GET | `/` |
| 304 | GET | `{slug}/copiers` |
| 307 | GET | `{slug}` |
| 308 | POST | `{slug}/copy` |
| 312 | GET | `tools` |
| 313 | GET | `tools/strategy-analyzer` |
| 314 | GET | `tools/strategy-performance-table` |
| 315 | GET | `tools/tradingview-strategy-tester` |
| 318 | GET | `api/tool-usage-info/{toolName}` |
| 323 | POST | `tools/tradingview-strategy-tester/upload` |
| 326 | POST | `tools/tradingview-strategy-tester/calculate` |
| 329 | POST | `tools/tradingview-strategy-tester/render` |
| 332 | POST | `tools/strategy-performance-table/calculate` |
| 336 | GET | `/` |
| 337 | GET | `categories` |
| 338 | GET | `categories/{slug}` |
| 339 | GET | `articles` |
| 340 | GET | `articles/{slug}` |
| 341 | POST | `articles/{slug}` |
| 344 | GET | `faqs` |
| 347 | GET | `/` |
| 348 | GET | `{slug}` |
| 349 | POST | `{slug}/calculate-performance` |
| 353 | GET | `contact-us` |
| 354 | POST | `contact-us` |
| 359 | GET | `{lang}` |
| 362 | GET | `{slug}` |

### `Application/vironeer/Installer/Routes.php`

| Source line | Declaration | URI or resource, before inherited groups |
|---:|---|---|
| 7 | GET | `/` |
| 8 | GET | `requirements` |
| 9 | POST | `requirements` |
| 10 | GET | `permissions` |
| 11 | POST | `permissions` |
| 12 | GET | `license` |
| 13 | POST | `license` |
| 14 | GET | `database` |
| 15 | POST | `database` |
| 16 | GET | `import` |
| 17 | POST | `import` |
| 18 | POST | `import/download` |
| 19 | POST | `import/skip` |
| 20 | GET | `complete` |
| 21 | POST | `complete` |
| 22 | POST | `complete/back` |
