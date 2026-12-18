# AGENTS.md

> PineScriptLab repository instructions. Updated 20 August 2026 to reflect the current Marketplace/Public Bot, multi-exchange, Scheduled Actions, SL/TP, cached dashboard metrics, and TradingView historical-import architecture.

## 1. Non-Negotiable Operating Rules

Before modifying this repository:

1. Read this file completely.
2. Trace the **actual current local code path** before proposing a fix.
3. Treat the checked-out working tree as authoritative. Handoff notes, ZIP snapshots, old patches, screenshots, and prior chat conclusions are context only until verified against the current files.
4. Fix the smallest root cause in the correct layer. Do not stack symptom-level overrides when an authoritative service/rule already exists.
5. Reuse existing services, helpers, DTOs, models, Blade partials, CSS roles, exchange contracts, and tests before creating new abstractions.
6. Preserve security, privacy, transactional integrity, data-loss protection, accessibility, and exchange-safety rules even when a shorter implementation is possible.
7. Do not mass-revert or clean a dirty worktree. The repository may contain intentional local changes, backups, generated diagnostics, or unapplied work.
8. If a safe patch preflight does not match the current source, **stop and inspect the current source**. Do not weaken the preflight just to make the patch apply.
9. Do not silently change behavior outside the requested scope.
10. Do not claim a patch is accepted until its focused verification passes. For non-trivial behavior changes, run the full regression suite when the local environment supports it.

## 2. Ponytail (Always On)

Use the installed Ponytail plugin/skill for coding tasks in this repository. Default to `full` intensity unless the user explicitly requests `lite`, `ultra`, or asks to turn Ponytail off.

Lazy means efficient, not careless. Understand the request and trace the real code path before choosing the smallest solution. Stop at the first rung that works:

1. Does this need to exist at all? Skip speculative work (YAGNI).
2. Does it already exist in this codebase? Reuse the existing helper, service, pattern, component, or test harness.
3. Does the language standard library solve it? Use it.
4. Does Laravel, Blade, the database, browser, CSS, or another native platform feature solve it? Use it.
5. Does an already-installed dependency solve it? Use it; do not add a dependency for a few lines of code.
6. Can the correct implementation be one clear line? Keep it one line.
7. Only then write the minimum code that works.

Rules:

- Fix root causes in the shared service/function used by all affected callers, not symptoms in one controller or view.
- Do not add unrequested abstractions, speculative configuration, boilerplate, wrappers, factories, or scaffolding.
- Prefer deletion over addition, boring code over clever code, and the fewest files that correctly cover the full behavior.
- The shortest working diff wins only after the full flow is understood; a small change in the wrong layer is not acceptable.
- When two solutions are equally small, choose the one that handles edge cases correctly.
- Mark deliberate simplifications with a known ceiling using a `ponytail:` comment that names the ceiling and upgrade path.
- Never simplify away trust-boundary validation, data-loss prevention, security, accessibility, required error handling, transactional integrity, or anything explicitly requested.
- Non-trivial logic must leave one smallest useful runnable check.
- Keep explanations concise unless the user asks for a report or walkthrough.

Reference: <https://github.com/DietrichGebert/ponytail>

## 3. Project Purpose

PineScriptLab is a Laravel 10 application whose current product surface includes:

- TradingView/Pine Script marketplace and subscription-gated script access
- TradingView username approval and script access synchronization
- Trading strategy Excel/XLSX analysis and performance calculations
- Public Bot Marketplace pages
- Admin-uploaded TradingView historical performance for Public Bots
- TradingView webhook-driven live bot automation
- Copy trading / copier relationships
- Multi-exchange Spot/Futures support
- Direction-aware SL/TP automation
- One-time Scheduled Actions using date/time or price triggers
- User dashboard cached bot metrics and Chart.js visualizations
- Legacy CMS, billing, storage, blog, FAQ, image, localization, and payment modules that may still be routed and active

The Laravel app lives under `Application/`, but the repository root is also part of the deployment/public layout.

## 4. Repository Shape And Canonical Sources

### Laravel / PHP

- `Application/app/**` — controllers, models, jobs, middleware, services, providers
- `Application/routes/**` — web, admin, API, console routes
- `Application/resources/views/**` — Blade templates
- `Application/database/**` — canonical migrations, factories, seeders
- `Application/tests/**` — unit, feature, asset/runtime regression tests

### Frontend

- root `assets/**` — primary editable app JS/CSS source used by Vite and directly served source files
- `Application/resources/js/**`, `Application/resources/css/**` — Vite entrypoints/bundle composition
- `Application/public/assets/**` — directly served asset tree used by many Blade templates; some app-specific files intentionally mirror root `assets/**`
- root `assets/build/**` — generated Vite output
- `Application/public/build/**` — generated/junctioned build output

### Non-standard boot/layout details

- Root `index.php` boots `Application/bootstrap/app.php`.
- `App\Providers\AppServiceProvider` points Vite at root `assets/build` and `.vite/manifest.json`.
- Routes commonly use legacy string controller syntax because `RouteServiceProvider` restores the controller namespace.
- Laravel requirement: `^10.10`.
- PHP requirement in Composer: `^8.1`.
- PhpSpreadsheet is part of the current trading/import stack.

### Never treat these as canonical source unless the task explicitly targets deployed/generated output

- `assets/build/**`
- `Application/public/build/**`
- `Application/storage/framework/views/**`
- uploaded/generated files under public file/output locations
- timestamped `*.bak` files
- `Application/Application/database/migrations/**` duplicate/stray subtree

Do not add new migrations to the duplicate `Application/Application/database/migrations` tree.

## 5. Safe Patch Discipline

When the user asks for a downloadable PowerShell patch, use this standard unless the task explicitly requires another delivery method.

### Before the first write

- Resolve the project root.
- Verify every target file exists.
- Verify every mutation anchor/count against the **current** file content.
- Verify related mirrored source/runtime files are in an expected state.
- Detect a clean already-applied state when practical and exit safely rather than applying twice.
- Do not write anything until the complete preflight passes.

### During the patch

- Create timestamped backups of every modified existing file.
- Use atomic writes where practical.
- Preserve encoding and line-ending style unless a format change is required.
- Modify the fewest authoritative files necessary.
- Never patch a `.bak` file as source of truth.

### After writes

- Verify required post-state markers and absence of obsolete markers.
- Run syntax checks for changed PHP when possible.
- Run the smallest focused test/build/runtime gate for the behavior.
- Roll back modified files if source verification or syntax verification fails inside the patch.
- Do not hide test failures.

### If preflight fails

**Do not loosen the anchor.** Inspect the current local source and regenerate the patch from that source.

A preflight failure is evidence that the working tree differs from the assumed baseline; it is not permission to use broad regex replacement or unguarded appends.

## 6. Service-First / Layered Architecture Rule

For behavioral changes, work in this order:

1. Service/domain rule
2. Model/data representation
3. Controller/orchestration
4. Blade/presentation
5. JS/CSS/assets
6. Tests/verification

Controllers should remain thin. Blade should render state, not invent business rules. Exchange-specific protocol behavior belongs in exchange adapters, not controllers or generic bot services.

Before creating a new service, inspect `Application/app/Services/**` for an existing authority.

---

# CURRENT PRODUCT ARCHITECTURE

## 7. Scripts Marketplace

Primary files include:

- `Application/app/Models/Script.php`
- `Application/app/Http/Controllers/ScriptController.php`
- `Application/app/Http/Controllers/LandingController.php`
- `Application/app/Http/Controllers/Admin/Scripts/ScriptController.php`
- `Application/app/Services/Trading/ScriptMetricsUpdater.php`

Rules:

- Scripts are first-class marketplace items.
- Script metrics come from uploaded trading files and service-layer calculations, not Blade arithmetic.
- `scripts.default_performance` and related persisted metrics are application data; trace `ScriptMetricsUpdater` before changing how uploads affect Script performance.
- The auto-classifier write-back block in `ScriptMetricsUpdater` has intentionally been left disabled/commented in prior work; do not silently re-enable it.

## 8. Plans, Subscriptions, TradingView Username Access

Primary files:

- `Application/app/Models/Plan.php`
- `Application/app/Models/Subscription.php`
- `Application/app/Models/TradingviewUsername.php`
- `Application/app/Models/UserPlanPinescriptAccess.php`
- `Application/app/Services/ScriptAccessService.php`
- `Application/app/Services/AccessStatusService.php`
- `Application/app/Services/UserActivationService.php`
- `Application/app/View/Composers/AccessStatusComposer.php`

Invariants:

- `plans.scripts` is a JSON array of Script IDs, not a relational pivot.
- `ScriptAccessService` is the source of truth for synchronizing per-script access with plans/subscriptions.
- Do not manually reproduce access synchronization in a controller or Blade view.
- `/api/access-status` and public/user activation UI are service-driven; update service mappings and presentation together when statuses change.

Status models currently include:

- `TradingviewUsername`: `pending`, `approved`, `declined`, `removed`, `partial`
- `UserPlanPinescriptAccess`: `pending`, `granted`, `declined`, `removed`

## 9. Trading File Parser And Performance Calculator

Primary files:

- `Application/app/Services/Trading/ExcelFileParserService.php`
- `Application/app/Services/Trading/PerformanceMetricsCalculatorService.php`
- `Application/app/Services/Trading/DTOs/AnalysisConfig.php`
- `Application/app/Services/Trading/ScriptMetricsUpdater.php`

Rules:

- Parse TradingView/strategy workbooks once, then reuse the normalized trade-breakdown representation.
- Reuse `PerformanceMetricsCalculatorService`; do not duplicate P&L/position-size calculations in Public Bot, Script, controller, or Blade code.
- For Futures-style recalculation, effective position value is based on configured margin/order size and leverage through `AnalysisConfig`.
- When a source trade contains raw `net_pnl_usdt` and raw `position_size_value`, the calculator is designed to prefer the more precise source return:

  `raw net P&L / raw position value * 100`

  rather than relying only on a rounded exported percentage.
- If a calculation unexpectedly matches TradingView's rounded `%` column, inspect parser header normalization/alias mapping before changing calculator math.
- Parser aliases are part of the trust boundary for calculation correctness; add a regression test when adding/repairing TradingView header aliases.

### Precision regression rule

When testing TradingView precision, use at least one trade where:

`rounded exported return % != raw net P&L / raw position value * 100`

That proves whether the precise path or fallback path is being used.

## 10. Public Bot Marketplace

Primary files:

- `Application/app/Http/Controllers/PublicBotController.php`
- `Application/app/Http/Controllers/Admin/TradingBotController.php`
- `Application/app/Services/TradingBots/PublicBotPerformanceService.php`
- `Application/app/Services/TradingBots/BotPerformanceBreakdownService.php`
- `Application/app/Services/TradingBots/PublicBotCopierService.php`
- `Application/resources/views/public-bots/index.blade.php`
- `Application/resources/views/public-bots/show.blade.php`
- `Application/resources/views/public-bots/partials/performance-tabs.blade.php`
- `Application/resources/views/public-bots/partials/copiers-list.blade.php`
- root `assets/extra/css/public-bots.css`
- `Application/public/assets/extra/css/public-bots.css` when the directly served mirror is intentionally maintained

### Public performance source-of-truth split

`BotPerformanceBreakdownService` deliberately has two modes:

- authenticated/user bot metrics: **real PineScriptLab positions only**
- Public Marketplace metrics: **imported TradingView historical trades + real PineScriptLab positions**

Do not merge these policies.

Imported TradingView history exists to provide historical public context. It must not silently contaminate authenticated owner/dashboard execution metrics.

## 11. Public Bot TradingView Historical Import

Primary files:

- `Application/app/Services/TradingBots/TradingViewBotHistoryImportService.php`
- `Application/app/Models/BotImportedTrade.php`
- `Application/app/Services/Trading/ExcelFileParserService.php`
- `Application/app/Services/Trading/PerformanceMetricsCalculatorService.php`
- `Application/app/Services/Trading/DTOs/AnalysisConfig.php`
- `Application/tests/Feature/TradingBots/TradingViewBotHistoryImportTest.php`
- `Application/resources/views/admin/bots/public-edit.blade.php`

### Core import invariants

1. Import is an **admin-managed Public Bot historical-performance feature**.
2. Imported rows use `BotImportedTrade::SOURCE_TRADINGVIEW` (`tradingview_import`).
3. Re-upload replaces the previous TradingView imported segment; it must not append duplicate history.
4. Clearing imported history must not delete or alter real `bot_positions`.
5. Workbook symbol must match the bot symbol after the importer's intended symbol normalization (for example exchange prefixes / TradingView `.P` handling).
6. The workbook's account size is **not** the Public Bot's investment base.
7. Historical money must be recalculated using the **parent bot's original configuration**, not later/current settings.
8. Current verified local implementation resolves original configuration from the oldest recorded leverage and initial-margin histories, with a fallback derived from the oldest order-size history/current order size divided by leverage when no initial-margin history exists.
9. Recalculation must reuse `PerformanceMetricsCalculatorService::recalculateTradeBreakdown(...)` / `AnalysisConfig`; do not build a second historical-P&L formula in the importer.

### Automatic live-timeline cutoff

TradingView can be exported after PineScriptLab has already begun receiving the same strategy through webhooks. Therefore the workbook may contain trades already represented by real `bot_positions`.

The first real PineScriptLab position is the authoritative transition point.

Current intended rule:

- find the earliest real `bot_positions.created_at`
- keep an imported TradingView trade only when **both**:
  - `entry_at < cutoff`
  - `exit_at < cutoff`
- exclude a TradingView trade when its entry **or** exit touches/passes the cutoff
- do this automatically during import; do not require the admin to manually trim the workbook or enter a cutoff date

Do not revert to rejecting the entire workbook merely because its latest rows overlap the live PSLAB timeline.

### Real verified example (20 Aug 2026)

A Public Bot with original margin `25 USDT`, leverage `10x`, and first real PSLAB entry on `2026-07-24 06:18` imported a 73-trade TradingView workbook. The correct cutoff retained TradingView trades `#1-#70` and excluded `#71-#73`, producing `70` imported trades (`31W / 39L`, `44.29%`) in the admin import verification panel.

Treat this as a regression example, not hardcoded application data.

## 12. Bot Performance Breakdown Rules

Primary file:

- `Application/app/Services/TradingBots/BotPerformanceBreakdownService.php`

Rules:

- Closed real positions are authoritative for live execution history.
- Pending-sync / sync-failed close states must not be treated as cleanly closed performance.
- Public combined performance must resequence TradingView historical rows followed by real PSLAB positions chronologically.
- Do not double-count a strategy trade in both imported history and real positions.
- `PublicBotPerformanceService` is the public-safe projection. Do not expose arbitrary Bot/Position model fields directly from controllers/Blade.
- Public active-position data must remain deliberately allow-listed.

## 13. Public Copiers / Copy Trading Privacy

Primary files:

- `Application/app/Models/BotCopier.php`
- `Application/app/Services/TradingBots/PublicBotCopierService.php`
- `Application/app/Services/TradingBots/BotCopierDisplayService.php`
- `Application/resources/views/public-bots/partials/copiers-list.blade.php`
- `Application/tests/Feature/TradingBots/PublicBotCopierPrivacyTest.php`

Public copier presentation may expose only intentionally allow-listed information such as:

- masked identity/email
- initial margin when intended for public display
- copying date
- allow-listed exchange name/logo
- market type such as Spot/Futures

Never expose through Public Marketplace copier data:

- API key IDs
- API credentials/secrets
- private exchange-account labels
- internal child-bot IDs
- unmasked private email/identity
- arbitrary model serialization

Masking is a backend/public-projection responsibility, not merely CSS/Blade obfuscation.

## 14. Trading Bots And Webhook State

Primary files:

- `Application/app/Models/Bot.php`
- `Application/app/Models/BotPosition.php`
- `Application/app/Models/BotWebhookEvent.php`
- `Application/app/Services/TradingBots/BotCreationService.php`
- `Application/app/Services/TradingBots/BotActivationService.php`
- `Application/app/Services/TradingBots/BotWebhookService.php`
- `Application/app/Services/TradingBots/BotOrderExecutionService.php`
- `Application/app/Http/Controllers/Api/TradingViewBotWebhookController.php`

Invariants:

- Bot activation must reconcile exchange state before normal webhook execution.
- If activation occurs while the exchange is already in a position that PSLAB did not witness opening, treat the bot as waiting for flat.
- Do not synthesize a missed local entry for an inherited exchange position.
- While waiting for flat, block new entry/open signals.
- The first close/flat confirmation for an inherited position is cleanup only; it must not create a local reversal/open.
- After inherited state is cleared and flat is confirmed, normal entry behavior may resume.
- `BotWebhookService` owns webhook/action/state validation.
- `BotOrderExecutionService` owns exchange reconciliation and open/close/reversal execution.
- Do not duplicate these transitions in controllers or Blade.

## 15. SL/TP Automation

Primary files:

- `Application/app/Services/TradingBots/BotSlTpService.php`
- `Application/app/Console/Commands/EvaluateBotSlTp.php`
- `Application/app/Console/Commands/QueueSymbolSlTpEvaluation.php`
- `Application/app/Jobs/EvaluateChildBotSlTp.php`
- `Application/tests/Unit/TradingBots/BotSlTpDirectionalSafetyTest.php`
- `Application/tests/Unit/TradingBots/BotSlTpEvaluationSemanticsTest.php`
- `Application/tests/Unit/TradingBots/BotSlTpServiceTest.php`

Directional invariants:

- Long TP triggers at/above TP price.
- Long SL triggers at/below SL price.
- Short TP triggers at/below TP price.
- Short SL triggers at/above SL price.

Keep trigger evaluation and close-reason semantics aligned through the shared SL/TP service. Do not implement a separate direction formula in Blade/controller JavaScript and assume it is authoritative.

## 16. Scheduled Actions

Primary files:

- `Application/app/Models/BotScheduledAction.php`
- `Application/app/Services/TradingBots/BotScheduledActionService.php`
- `Application/app/Services/TradingBots/BotScheduledActionTriggerService.php`
- `Application/app/Services/TradingBots/BotScheduledActionExecutionService.php`
- `Application/app/Services/TradingBots/BotScheduledActionExchangeCompatibilityService.php`
- `Application/app/Console/Commands/QueueBotScheduledActions.php`
- `Application/app/Jobs/ExecuteBotScheduledAction.php` (backward-compatible/queue path may still exist)

Current architecture:

- Parent Scheduled Actions are evaluated and executed from the Laravel scheduler path.
- `bots:queue-scheduled-actions` runs every minute and currently performs scheduler-driven execution through `BotScheduledActionExecutionService`.
- Do not reintroduce a queue dependency for parent Scheduled Actions without a deliberate architecture change.
- Other copy/background work can still depend on queue workers.
- Date/time actions must preserve the user's/browser timezone conversion rules.
- Price actions must use the shared market-price/exchange compatibility layer.
- Scheduled opens must respect bot-active, flat/waiting-for-flat, active-position, and exchange capability rules.
- Scheduled closes are position-sensitive: a close should not accidentally close a different replacement position after the tracked position has ended.
- Retry/defer behavior for temporary execution contention must remain distinct from terminal failure/skipped behavior.

## 17. Exchange Architecture

Primary contracts/services:

- `Application/app/Services/Exchanges/Contracts/ExchangeAdapter.php`
- `Application/app/Services/Exchanges/Contracts/ExchangeDriver.php`
- `Application/app/Services/Exchanges/ExchangeRegistry.php`
- `Application/app/Services/Exchanges/ExchangeManager.php`
- `Application/app/Services/Exchanges/ExchangeCapabilityService.php`
- `Application/app/Services/Exchanges/ExchangeOrderRulesService.php`
- `Application/app/Services/Exchanges/ExchangeLabelService.php`
- `Application/app/Services/Exchanges/ExchangeSettingsService.php`

Current exchange-specific namespaces include:

- `Application/app/Services/Exchanges/Binance/**`
- `Application/app/Services/Exchanges/Bybit/**`
- `Application/app/Services/Exchanges/Bitget/**`
- `Application/app/Services/Exchanges/Kucoin/**`
- `Application/app/Services/Exchanges/Okx/**`

Spot/Futures drivers/adapters exist for multiple exchanges. Verify registry/provider wiring before assuming an adapter is active in production.

### Exchange rules

1. Vendor-specific API signing, endpoint URLs, response parsing, and error translation belong inside that exchange namespace.
2. Generic bot services depend on contracts/manager/capability/order-rule services, not concrete vendor adapters.
3. Use `ExchangeManager` / `ExchangeRegistry` as the adapter resolution boundary.
4. Use `ExchangeCapabilityService` for Spot/Futures/leverage capability decisions.
5. Use `ExchangeOrderRulesService` for reusable sizing/quantity/min-notional rules.
6. Use `ExchangeLabelService` for user-facing exchange/account wording.
7. Do not hardcode Binance behavior in shared bot code.
8. Do not create a generic production `Application/app/Services/Exchanges/Adapters` dumping ground.
9. Do not add a new production exchange unless explicitly requested.
10. Preserve existing exchange compatibility when refactoring shared services.

### Binance timeout safety

The narrow Binance Futures position-read fallback is for the read-only timeout case. Do not generalize it into automatic retries for signed mutations/order placement without a separate safety analysis.

## 18. User Dashboard Cached Bot Metrics

Primary files:

- `Application/app/Models/UserBotDashboardMetric.php`
- `Application/app/Services/TradingBots/UserBotDashboardMetricService.php`
- `Application/app/Jobs/RefreshBotDashboardMetrics.php`
- `Application/app/Http/Controllers/User/DashboardController.php`
- root `assets/extra/js/dashboard-bot-metrics.js`

Architecture:

- Dashboard overall bot metrics are **DB-only at render time**.
- Dashboard rendering must not perform exchange HTTP/API calls.
- Cached metrics are refreshed in background on a 30-minute schedule.
- The source is real closed `bot_positions` across bots owned by the user, including copied child bots where ownership rules include them.
- Open positions and unresolved pending/sync-failed closes are excluded from closed-performance totals.
- Admin-uploaded Public Bot TradingView historical imports are **not** part of the user's dashboard cache.
- Cached chart JSON feeds the dashboard Chart.js views (cumulative P&L, monthly P&L, P&L by bot).

When changing the dashboard metric service/job, remember that long-running queue workers may need a restart after deployment so they load changed code.

## 19. Frontend / Marketplace Theme And Asset Rules

### Asset ownership

Before editing a frontend file, inspect how the Blade page loads it:

- `@vite(...)` → root source + build flow matters
- `asset('assets/...')` → directly served `Application/public/assets/**` may be authoritative at runtime

Some app-specific files are intentionally mirrored between root `assets/**` and `Application/public/assets/**`. Do not assume a Vite build copies every direct-served asset.

### Public Bot Marketplace

The Public Bot detail page intentionally reuses the `/scripts` visual system while `public-bots.css` remains Marketplace-specific supplemental CSS.

For Marketplace UI changes:

- prefer existing Script detail/card/tab/empty-state patterns
- keep light/dark parity
- preserve semantic green/red P&L colors
- use role/token-based text colors where existing rules provide them
- avoid sharp-black one-off light-mode text when the surrounding design uses softer primary text roles

### Critical light-theme rule

Do **not** revive the previous system-wide light-theme centralization attempt as part of a Marketplace fix. It changed too much frontend behavior and was rolled back.

Current light-mode fixes should remain narrowly scoped to the actual affected surface unless the user explicitly approves a separate audited global-theme refactor with visual regression coverage.

When a CSS change appears to do nothing:

1. inspect browser computed style
2. identify the exact winning selector and stylesheet URL
3. verify whether the page loads the expected source/runtime asset
4. inspect selector specificity and `!important`
5. patch the real winner instead of stacking another blind override

## 20. Scheduler And Runtime Responsibilities

Current `Application/app/Console/Kernel.php` includes, among other jobs/commands:

### Every minute

- `bots:update-pnl`
- `prices:collect`
- `bots:queue-scheduled-actions`
- `bots:queue-sl-tp`

### Every 30 minutes

- queued `RefreshBotDashboardMetrics` job on the database queue

### Other recurring work

- subscription/billing enforcement/reminders
- copier subscription enforcement
- exchange retirement reminders
- sitemap generation
- cleanup tasks

Production/runtime expectations depend on the feature:

- Laravel scheduler must be alive for scheduled commands/actions.
- Queue workers must be alive for queued/background work such as cached dashboard refresh and copy/child jobs.
- Restart long-running queue/scheduler processes when changed PHP code must be reloaded by those workers.
- Do not deploy diagnostic helper commands as permanent production dependencies unless they are intentionally part of operations.

## 21. Legacy Modules

Image-generation, blog, FAQ, CMS/pages, payment gateways, storage providers, localization, and other inherited modules may still be routed/admin-managed.

Do not delete or rewrite them as "dead code" merely because the current task concerns trading. Trace routes/callers first.

---

# TASK-SPECIFIC INSPECTION MAPS

## 22. If The Task Is About Public Bot TradingView Import

Inspect together:

- `TradingViewBotHistoryImportService`
- `ExcelFileParserService`
- `PerformanceMetricsCalculatorService`
- `AnalysisConfig`
- `BotImportedTrade`
- Bot original margin/leverage/order-size history relations
- `BotPerformanceBreakdownService`
- `PublicBotPerformanceService`
- `TradingViewBotHistoryImportTest`
- admin Public Bot edit/import view

Verify, in order:

1. workbook parsing/header mapping
2. symbol validation
3. parent original configuration
4. precise trade recalculation
5. first real-position cutoff
6. atomic replacement of imported rows
7. Public Marketplace combination
8. owner/user metrics remain real-only

## 23. If The Task Is About Public Marketplace Performance

Inspect:

- `PublicBotController`
- `PublicBotPerformanceService`
- `BotPerformanceBreakdownService`
- Public Bot Blade partials
- `public-bots.css`
- imported history only if the displayed period includes historical TV data
- active position projection if the issue concerns current position/P&L

Never compute authoritative performance totals in Blade.

## 24. If The Task Is About Copiers

Inspect:

- `BotCopier`
- copy execution/services
- `PublicBotCopierService`
- `BotCopierDisplayService`
- public Copiers partial
- privacy test

Public privacy rules must be validated at the service/projection layer.

## 25. If The Task Is About Bot Setup/Webhook/Position Sync

Inspect:

- `BotCreationService`
- `BotActivationService`
- `BotWebhookService`
- `BotOrderExecutionService`
- `Bot`
- `BotPosition`
- webhook controller
- relevant exchange manager/driver/adapter
- focused bot/webhook tests

Keep state transitions out of controllers/Blade.

## 26. If The Task Is About SL/TP

Inspect:

- `BotSlTpService`
- SL/TP command/job path
- bot configuration validation
- directional safety tests
- live/manual close integration in `BotOrderExecutionService`

Do not maintain separate direction formulas in multiple layers.

## 27. If The Task Is About Scheduled Actions

Inspect:

- `BotScheduledActionService`
- `BotScheduledActionTriggerService`
- `BotScheduledActionExecutionService`
- exchange compatibility/price service
- scheduler command
- `Console/Kernel.php`
- bot order execution service
- browser/user timezone handling

Preserve scheduler-only parent execution unless intentionally redesigning runtime architecture.

## 28. If The Task Is About Exchange Support

Inspect:

- Contracts (`ExchangeAdapter`, `ExchangeDriver`)
- `ExchangeRegistry`
- `ExchangeManager`
- capabilities/order rules/labels
- the vendor-specific namespace
- bot creation/activation/execution callers
- exchange registry/manager/order-rule tests

Read-only capabilities first; mutation/order behavior only after contract behavior is verified.

## 29. If The Task Is About Dashboard Metrics

Inspect:

- `UserBotDashboardMetricService`
- `UserBotDashboardMetric`
- `RefreshBotDashboardMetrics`
- `DashboardController`
- dashboard Blade/JS
- `Console/Kernel.php`

Do not add exchange requests to dashboard rendering.

## 30. If The Task Is About Frontend CSS/JS

Inspect:

1. the exact Blade view/partial
2. actual loaded asset reference (`@vite` vs direct `asset()`)
3. root source asset
4. directly served mirror if one exists
5. computed browser winner/specificity when debugging CSS
6. existing tests under `Tests/Feature/Assets` where the project protects runtime/source sync or theme rules

Do not create a new standalone CSS file when an established page-specific stylesheet already owns the component unless there is a clear architecture reason.

---

# TESTING AND ACCEPTANCE

## 31. Verification Policy

Use the smallest gate that proves the changed behavior, then expand confidence.

Typical order:

1. source/post-state verification
2. PHP syntax/lint for modified PHP
3. focused unit/feature/asset test(s)
4. relevant build/view compilation if frontend/Blade changed
5. full `php artisan test` regression for non-trivial behavior changes when feasible
6. manual browser/runtime acceptance for visual/workflow changes

Do not replace a failed focused test with a screenshot-only acceptance.

Do not treat a passing unit test as proof that an already-imported database dataset has been migrated/recomputed when the behavior only runs on upload. Re-run the workflow that produces the data when required.

## 32. Current Verified TradingView Import Gate

As of 20 August 2026, the local project successfully ran:

`php artisan test --filter=TradingViewBotHistoryImportTest`

with:

- `7` tests passed
- `54` assertions

including automatic live-timeline cutoff and original parent margin/leverage recalculation.

This is a checkpoint, not a permanent guarantee. Re-run the gate after touching the relevant code.

## 33. Useful Commands

Run from `Application/` unless noted otherwise.

- Install PHP deps: `composer install`
- Install JS deps: `npm install`
- Start Vite: `npm run dev`
- Production build: `npm run build`
- Clear application caches: `php artisan optimize:clear`
- Clear compiled views: `php artisan view:clear`
- List routes: `php artisan route:list`
- Full tests: `php artisan test`
- Specific test: `php artisan test --filter=<TestName>`
- TradingView Public Bot import: `php artisan test --filter=TradingViewBotHistoryImportTest`
- Bot webhook: `php artisan test --filter=TradingViewBotWebhookControllerTest`
- Bot creation/activation: `php artisan test --filter=BotCreationServiceTest`
- Bot order/reconciliation: `php artisan test --filter=BotOrderExecutionServiceTest`
- SL/TP directional safety: `php artisan test --filter=BotSlTpDirectionalSafetyTest`
- Bybit Futures validation: `php artisan exchanges:validate-bybit-futures {exchange_api_key_id} --symbol=BTCUSDT`

When the shell/environment is uncertain on Windows, a clean invocation is:

`powershell.exe -NoProfile -ExecutionPolicy Bypass`

Do not encode user-specific absolute paths into application code.

---

# SECURITY / DATA SAFETY

## 34. Trust Boundaries

Never simplify away validation for:

- uploaded workbooks/files
- webhook identity/payloads
- exchange credentials/API keys
- account/bot ownership
- admin-only actions
- plan/subscription access
- symbol/exchange compatibility
- order quantities/min-notional rules
- scheduled-action state
- SL/TP state

## 35. Exchange Mutation Safety

Read-only retries/fallbacks are not automatically safe for mutations.

Do not add broad retries around:

- order placement
- close orders
- signed mutation endpoints
- leverage/account mutations

without idempotency and exchange-specific safety analysis.

## 36. Public Data Safety

Public Bot/Marketplace projections must remain allow-listed. Never expose internal Eloquent models wholesale.

Especially protect:

- API keys/IDs
- secrets/tokens
- exchange private account labels
- internal child/copier bot identifiers
- private email/identity
- admin-only metadata

## 37. Database Safety

- Do not delete real `bot_positions` when clearing/replacing imported TradingView history.
- Use transactions for replacement/import/state mutations where partial writes would corrupt behavior.
- Do not run destructive migrations/seeders against an unknown active database merely to make a test pass.
- Inspect migration ownership before adding a new migration.

---

# STRICT ANTI-PATTERNS

## 38. Do Not

- Put business logic in Blade.
- Duplicate service-layer logic in controllers.
- Hardcode access-state synchronization instead of using `ScriptAccessService`.
- Bypass `BotActivationService`, `BotWebhookService`, or `BotOrderExecutionService` for bot state transitions.
- Bypass `ExchangeManager`/`ExchangeRegistry` to instantiate concrete vendor adapters in generic bot code.
- Hardcode Binance/Bybit/Bitget/Kucoin/OKX protocol behavior into shared bot services.
- Treat an inherited exchange position as if PSLAB opened it.
- Double-count TradingView history after real PSLAB positions begin.
- Use current bot margin/leverage to rewrite historical imported performance when original configuration history exists.
- Trust a rounded TradingView percentage when raw source P&L/position value are available and the existing calculator supports precise derivation.
- Expose copier/API/internal identifiers on public pages.
- Reintroduce system-wide light-theme centralization as a narrow Marketplace bug fix.
- Hand-edit Vite build output as canonical source.
- Assume root `assets/**` and `Application/public/assets/**` are automatically synchronized.
- Append another CSS `!important` override before identifying the real winning rule.
- Weaken a patch preflight after it fails.
- Mass-revert a dirty repository.
- Add a dependency when the existing stack already solves the problem.

---

# EXPECTED AI / CODEX WORKFLOW

## 39. Before Coding

1. State the domain being changed.
2. Read the minimum relevant files.
3. Trace route/controller -> service -> model/data -> view/assets -> tests.
4. Identify the single source of truth for the behavior.
5. Check for recent local changes that differ from old ZIP/handoff assumptions.
6. State the proposed smallest root-cause change.
7. Identify the focused verification gate.

## 40. While Coding

- Keep the diff narrow.
- Reuse existing abstractions.
- Preserve public/private performance boundaries.
- Preserve exchange safety.
- Preserve runtime/scheduler/queue architecture unless redesign is explicitly requested.
- Update source and intentional runtime mirrors together only when the codebase already maintains both.
- Add/adjust the smallest regression test that would have caught the defect.

## 41. After Coding

Report:

1. files changed
2. root cause fixed
3. important invariants preserved
4. focused test/build results
5. full regression result, if run
6. runtime/deployment actions required (cache clear, build, migration, queue restart, scheduler restart, re-upload/recompute, etc.)
7. any remaining uncertainty

Do not call work "accepted" when required gates have not run.

---

# CURRENT HIGH-RISK INVARIANTS TO REMEMBER

## 42. TradingView Historical Import

- Public historical only.
- Original parent configuration.
- Precise calculator path when raw data exists.
- Automatic cutoff before first real PSLAB position.
- No double counting.
- Re-upload replaces imported rows.
- Real positions remain untouched.

## 43. Dashboard

- DB-only render.
- No exchange API calls during dashboard rendering.
- Imported Public Bot TradingView history excluded from dashboard cache.
- Background refresh every 30 minutes.

## 44. Scheduled Actions

- Parent execution is scheduler-driven.
- Position-aware close semantics.
- Browser/user timezone correctness.
- Exchange-compatible price layer.

## 45. Public Copiers

- Masked/allow-listed data only.
- No credentials, private account labels, internal IDs, or unmasked identity.

## 46. Marketplace Light Mode

- Narrow Marketplace scope for current fixes.
- Reuse shared Script visual system.
- Inspect computed CSS winner before adding overrides.
- Do not revive the rolled-back global centralization approach without a separate audited plan.

---

## Principle

PineScriptLab is **service-driven, state-sensitive, exchange-sensitive, and performance-data-sensitive**.

Correct changes depend on:

- using the correct service authority
- preserving source-of-truth boundaries
- preventing duplicate performance data
- respecting original-vs-current bot configuration semantics
- keeping exchange mutations safe
- preserving privacy in public projections
- understanding scheduler/queue runtime ownership
- verifying the actual local code before patching

**Accuracy and safe verification > speed.**
