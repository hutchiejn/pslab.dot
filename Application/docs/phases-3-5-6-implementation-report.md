# PScriptLab Phases 3, 5, and 6 implementation report

11 November 2026

## Phase 3 — Position P&L and activity logs

The per-position and minute-update paths used the bot’s configured symbol even when a position carried its own identity. The old snapshot path could also reuse recorded P&L and present it with a current timestamp. The activity log displayed opening amounts under Result and could infer historical margin from current leverage.

- Position reads now resolve the saved account and symbol first. The exchange snapshot checks direction, quantity, and available entry evidence before attributing exchange P&L. A missing or mismatched exchange result leaves current P&L unavailable. A legacy single-account position can still use the bot’s original account and symbol context.
- The snapshot reuses the same verified per-position results. Previous samples remain in history with their recorded timestamps. Scheduled estimates use the venue, symbol, market type, and mode of the position, and public P&L expires after three minutes based on the quote timestamp.
- Both activity views show requested margin, executed notional, and estimated entry margin when those values can be supported by the stored evidence. The log retains an older recorded opening amount with a missing-information note where fill or leverage evidence is incomplete. Closing results show reconciliation state, recorded realized P&L or a labelled estimate, and available fees or funding.
- The supplied AGT figures imply 14.99358 USDT of executed notional and about 1.50 USDT of entry margin at 10x. A 15 USDT request at 10x implies 150 USDT of requested exposure. The original order intent, symbol rules, and fills are needed to explain that difference.

## Phase 5 — Marketplace availability

The existing policy checked the administrator switch alone. It now also checks the visitor’s unfiltered eligible inventory. The same request-level decision governs navigation, landing CTAs, and routes. Eligible listings are published, enabled parent bots with a slug and the existing plan visibility. Publishing the first or unpublishing the last eligible bot changes availability on the next request. A search that finds no matches still returns the normal results page.

The manual walkthrough found that the active automation homepage had no Browse Marketplace button. The active template now renders it under the same availability check. All 13 Marketplace tests passed after the correction, and the disposable browser fixture confirmed the published, unlisted, and disabled states for guest and signed-in visitors.

## Phase 6 — Stripe trials

Checkout already passed the captured trial duration to Stripe when a transaction had a trial. Pricing checked Stripe gateway availability independently, and Laravel kept billing-period dates without dedicated Stripe trial dates.

- Pricing and checkout share the offer check for a configured recurring plan, available Stripe gateway and currency, gateway minimum, and first-time subscriber eligibility. An unused checkout offer is revalidated before checkout. Previously issued open sessions continue through the existing session reuse rules.
- Trial sessions collect a card, contain the configured recurring price and trial duration, and omit one-time processing fees. The local checkout shows zero due and the estimated first billing date. Hosted checkout receives explicit trial copy.
- Stripe’s trial start and end are stored separately from paid billing periods. Signed, mocked webhooks verified trial activation, cancellation and expiry through lifecycle tests, first-payment failure, recovery, duplicate delivery, and a late trial event. Older subscription rows can have null trial dates.
- The original Starter incident still requires the original transaction and Stripe test-mode checkout evidence to establish its cause.

## Verification

| Check | Result |
| --- | --- |
| Focused phases plus order execution, TradingView webhooks, copy lifecycle, SL/TP, and Add Exchange Account | 256 passed, 1,691 assertions |
| Stripe billing and resubscribe tests run independently | 25 passed, 132 assertions. These overlap the focused run. |
| Offline SL/TP preview, SL/TP service, and order sizing scripts | 52, 17, and 7 checks passed. Existing market-movement percentage and legacy ROI configurations are preserved. |
| PHP syntax, Blade compilation, and scoped Git whitespace check | Passed |
| Trial-date migration and rollback on a disposable local MySQL schema | Passed. Existing subscription row survived both directions. |
| Full PHPUnit regression on disposable SQLite | 2,545 tests, 12,236 assertions, 458 errors, 52 failures. The final run resolved four activity-label assertions from the earlier run and added no failing test identities in that comparison. |
| Existing script-plan display unit suite | Eight errors on SQLite because a countries migration requires Doctrine DBAL. Eight errors on disposable MySQL because the Script fixture omits required `category_id`. Trial pricing is covered by the passing Stripe feature suite. |
| Separate manual multi-coin suite | 344 tests, 258 errors, 12 failures. The current audit identifies missing source dependencies. |

Representative full-suite issues include the SQLite migration prerequisite, missing manual multi-coin methods, and unrelated asset or billing fixture assertions. The comparison uses two iterations of this task in the existing working tree. A clean-branch baseline remains unverified.

## Release and rollback

The three phases passed focused offline verification. Production release still requires a green broader regression and hosted Stripe test-mode acceptance for the Starter plan, including amount due and first billing date. Exchange DEMO acceptance and browser viewport checks remain open. Verification used synthetic trading data, mocked Stripe, and disposable databases.

Deploy the nullable Stripe trial-date migration with the application change and refresh Laravel views and long-running processes that load these services. Rolling back the application can leave the nullable columns in place to preserve captured dates. Reverting the migration removes only those two columns and their stored values. Verification and database writes were confined to disposable schemas.

See [the separate manual multi-coin audit](manual-multi-coin-current-audit.md). Manual multi-coin execution remains gated.

## File changes

Created

- `database/migrations/2026_11_11_000001_add_stripe_trial_dates_to_subscriptions.php`
- `docs/manual-multi-coin-current-audit.md`
- `docs/phases-3-5-6-implementation-report.md`

Modified existing working-tree files

- `app/Console/Commands/UpdateBotPositionsPnl.php`
- `app/Http/Controllers/SubscribeController.php`
- `app/Http/Controllers/User/BotController.php`
- `app/Http/Controllers/User/CheckoutController.php`
- `app/Models/Bot.php`
- `app/Models/BotPosition.php`
- `app/Models/Subscription.php`
- `app/Services/PlanDisplayService.php`
- `app/Services/StripeBillingService.php`
- `app/Services/TradingBots/BotActivityDetailService.php`
- `app/Services/TradingBots/BotDetailLivePnlMonitorService.php`
- `app/Services/TradingBots/BotDetailPositionPnlService.php`
- `app/Services/TradingBots/BotDetailSnapshotService.php`
- `app/Services/TradingBots/BotMarketPriceService.php`
- `app/Services/TradingBots/BotOrderExecutionService.php`
- `app/Services/TradingBots/BotOrderSizingSnapshotService.php`
- `app/Services/TradingBots/BotPositionCloseSyncService.php`
- `app/Services/TradingBots/MarketplaceAvailabilityService.php`
- `app/Services/TradingBots/PublicBotPerformanceService.php`
- `resources/views/public-bots/partials/performance-tabs.blade.php`
- `resources/views/landing/partials/automation-home.blade.php`
- `resources/views/user/bots/logs.blade.php`
- `resources/views/user/bots/partials/position-explorer.blade.php`
- `resources/views/user/bots/show.blade.php`
- `resources/views/user/checkout.blade.php`
- `tests/Feature/Assets/BotPositionMultiExchangeUnrealizedPnlContractTest.php`
- `tests/Feature/TradingBots/MarketplaceAvailabilityControlTest.php`
- `tests/Feature/TradingBots/UpdateBotPositionsPnlCommandTest.php`
- `tests/Feature/TradingBots/UserBotLifecycleControllerTest.php`
- `tests/Feature/User/SubscribeStripeResubscribeTest.php`
- `tests/Unit/TradingBots/BotActivityDetailServiceTest.php`
- `tests/Unit/TradingBots/BotDetailPositionPnlServiceTest.php`
- `tests/Unit/TradingBots/BotOrderExecutionServiceTest.php`

Files deleted by this work — none. Changes remain local and uncommitted.
