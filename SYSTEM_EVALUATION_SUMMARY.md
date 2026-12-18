# PinescriptLab System Evaluation Summary

## Current System Summary

PinescriptLab already has a strong MVP for:

- Trading script marketplace and detail pages
- Plan/subscription-based access control
- TradingView username submission and admin approval
- Per-script access status tracking
- User dashboard Activation Center and approval timeline
- Stripe billing center, payment method updates, cancellation/resume flows
- Trading tools:
  - Strategy Analyzer
  - TradingView Strategy Tester
  - Strategy Performance Table
- Tool usage limiting and fingerprint-based abuse tracking

## System / Product Tools Needed

These are product tools that would add value inside PinescriptLab itself, similar to the existing tester/analyzer pages.

### 1. Strategy Comparison Tool

Compare multiple scripts side by side using win rate, profit factor, drawdown, monthly profit, trade count, timeframe, market, and plan availability.

**Why needed**

Users can browse scripts one by one, but there is no dedicated decision tool to compare strategies before subscribing or choosing what to trade.

### 2. Portfolio Builder / Allocation Simulator

Let users select several scripts, assign capital weights, leverage, and date ranges, then estimate combined portfolio return, drawdown, and exposure.

**Why needed**

A single-strategy tester is useful, but serious users also need to know how multiple strategies behave together.

### 3. Risk Calculator

Calculate position size, max risk per trade, liquidation buffer, suggested leverage, capital required, and drawdown tolerance based on user inputs and script performance data.

**Why needed**

This would help users understand whether a script fits their account size and risk profile before activating it.

### 4. Script Screener / Ranking Tool

Filter and rank all available scripts by metrics such as profit factor, win rate, max drawdown, average monthly return, holding duration, instrument, timeframe, and market.

**Why needed**

Current script filtering is basic. A screener would make discovery much faster and more useful for users comparing many scripts.

### 5. Alert Setup Helper

Generate TradingView alert setup instructions per script, including suggested alert conditions, frequency, webhook message templates, and a setup checklist.

**Why needed**

The dashboard gives first-alert guidance, but users still need script-specific alert setup support after approval.

### 6. Backtest Report Generator

Turn analyzer/tester results into downloadable PDF/XLSX reports with charts, summary metrics, trade distribution, date range, assumptions, and methodology.

**Why needed**

Users may want to save, share, and compare strategy analysis outside the website.

### 7. Saved Analysis Library

Allow logged-in users to save tester runs, name them, compare old vs new runs, and reopen past analysis sessions.

**Why needed**

Currently, analysis appears session/request based. A saved library would make the tools feel like a real research workspace.

### 8. Trade Journal / Forward-Test Tracker

Let users manually log live trades or import TradingView alert/trade results, then compare forward performance against backtest metrics.

**Why needed**

Backtests alone are not enough; users need a way to track whether a script still performs in real market conditions.

### 9. Strategy Change Log / Version Tracker

Display version history for each script and show what changed, when metrics were last updated, and whether settings or logic changed.

**Why needed**

This improves trust and helps users understand whether a script’s historical performance still reflects its current version.

### 10. Subscription Plan Matcher

Recommend the best plan based on the scripts a user selected, username limit needs, and billing preference.

**Why needed**

Pricing currently lists plan contents, but users still need help choosing the cheapest plan that includes their desired scripts.

## Key Gaps And Suggested Solutions

### 1. Script access CTA may bypass approval checks

**Finding**

On script detail pages, if `tradingview_script_url` or `chart_url` exists, the controller sets the script CTA to an open TradingView state before calling `UserActivationService::getScriptAccessState()`. That may expose direct TradingView links to users who are not subscribed or not approved yet.

**Suggested solution**

- Make `UserActivationService` the single source of truth for script CTA state.
- Always resolve access state through that service first.
- Only expose direct TradingView script/chart links when the user has granted access or when the script is intentionally public/free.
- Add automated tests for guest, unsubscribed, pending, approved, partial, expired, and removed states.

### 2. Access-status API uses invalid route names

**Finding**

`AccessStatusService` builds next-action URLs with `route('user.settings')`, but route definitions use names like `user.settings.index` and `user.settings.access`.

**Suggested solution**

- Replace invalid route names with the correct route names.
- Add a feature test for `/api/access-status` for each major user state.
- Consider centralizing next-action route resolution in one service/helper to avoid future drift.

### 3. TradingView approval UX lacks decision context

**Finding**

`tradingview_usernames` stores only `user_id`, `username`, and `status`. The UI shows status, but not decline reasons, reviewer notes, approval ETA, or decision history.

**Suggested solution**

- Add schema fields such as:
  - `decision_reason`
  - `review_note`
  - `reviewed_by`
  - `reviewed_at`
- Show these details in:
  - user access page
  - access status panel
  - admin TradingView review pages
- Send clearer user notifications when a request is declined, partially approved, removed, or expired.

### 4. No user self-service username edit/remove flow

**Finding**

The user routes expose username submission, but there is no obvious user-side route to edit or remove a submitted TradingView username.

**Suggested solution**

- Add user-side update/remove actions for TradingView usernames.
- Enforce safe state transitions through `ScriptAccessService` and model transition rules.
- In the UI, explain what happens when a username is removed or resubmitted and how that affects current script access.

### 5. Marketplace trust and discovery features are limited

**Finding**

The scripts catalog has search and basic filters, but no visible support for reviews/ratings, favorites/watchlist, script changelog/version history, richer sorting, or script-level structured SEO metadata.

**Suggested solution**

- Add marketplace trust features:
  - ratings/reviews or curated testimonials per script
  - favorites/watchlist
  - script changelog/version history
- Add stronger discovery tools:
  - sort by win rate, drawdown, profit factor, newest, most viewed
  - filter by timeframe, instrument, market, plan inclusion, and risk profile
  - compare selected scripts side by side
- Add script page SEO metadata and structured data.

### 6. Analyzer/reporting tools need export and portfolio workflows

**Finding**

The tools pages support upload and calculation, but there is no obvious export/report download workflow in the Blade views.

**Suggested solution**

- Add export options for analyzer results:
  - CSV
  - XLSX
  - PDF summary report
- Add saved-analysis history for logged-in users.
- Add multi-strategy portfolio comparison and ranking.
- Show assumptions, data date range, and methodology clearly in each exported report.

### 7. Stripe setup-intent audit data has no admin visibility

**Finding**

`stripe_setup_intent_usages` is stored and checked in backend logic, but there is no matching admin/reporting screen for that audit trail.

**Suggested solution**

- Build an admin page for Stripe setup-intent usage logs.
- Include filters by user, subscription, payment method, processed date, and setup intent ID.
- Use this to investigate duplicate-submission attempts, support issues, and suspected abuse.

### 8. TradingView grant/revoke workflow appears manual

**Finding**

There is local approval state management, but no dedicated service found for external TradingView invite-only access automation.

**Suggested solution**

- If TradingView API/automation is available for your operational workflow, add a dedicated integration service and job queue.
- If approval must remain manual, improve the admin queue:
  - pending requests list
  - one-click copy/open TradingView profile
  - script-by-script grant checklist
  - reviewer notes and decision timestamps
  - SLA/status filters

### 9. User dashboard still contains legacy image-gallery leftovers

**Finding**

`DashboardController` still loads `GeneratedImage` data, and `user/gallery/index.blade.php` still renders legacy image pagination and an edit-image modal after the TradingView dashboard block.

**Suggested solution**

- Split the TradingView dashboard and legacy image gallery into separate dedicated screens.
- Remove old gallery-only UI from the main dashboard if image generation is no longer part of the current product journey.
- Keep legacy modules only where still intentionally routed and maintained.

### 10. Developer/test tooling is not production-ready

**Finding**

- No `.env.testing` was found under `Application/`
- `phpunit.xml` has sqlite test DB config commented out
- `ScriptFactory` sets `category_id` to `null`, which likely breaks script-related tests
- `package.json` only defines `dev` and `build`

**Suggested solution**

- Add an isolated test environment:
  - `Application/.env.testing`
  - dedicated test DB config
  - working script/category factories
- Add CI checks:
  - `composer install`
  - `php artisan test`
  - `vendor/bin/pint --test`
  - `npm ci`
  - `npm run build`
- Add Playwright smoke tests for:
  - pricing -> checkout -> subscription success
  - add TradingView username -> admin approval -> user access display
  - script page CTA behavior for each access state
  - billing recovery and payment method update

## Recommended Implementation Priority

### Phase 1: Fix correctness and access safety

- Fix script CTA authorization logic
- Fix invalid `route('user.settings')` references
- Replace hard 401 on user access page with a friendly redirect/empty state
- Add regression tests for access-state transitions and access-status API responses

### Phase 2: Improve user/admin access workflows

- Add username edit/remove flows
- Add review metadata and decline reasons
- Improve admin approval queue and audit visibility
- Add admin screen for Stripe setup-intent usage logs

### Phase 3: Improve marketplace conversion and analytics

- Add sorting/filtering improvements, favorites/watchlist, compare, and script changelogs
- Add ratings/reviews or curated per-script testimonials
- Add script-page SEO metadata and structured data
- Track script-page CTA clicks, approval SLA, billing recovery, and analyzer-to-subscription conversion

### Phase 4: Improve tools and reporting

- Add analyzer export/download features
- Add saved analysis history
- Add portfolio comparison/ranking workflows

## High-Risk Files To Review First Before Implementation

- `Application/app/Http/Controllers/ScriptController.php`
- `Application/app/Services/UserActivationService.php`
- `Application/app/Services/AccessStatusService.php`
- `Application/app/Services/ScriptAccessService.php`
- `Application/app/Http/Controllers/User/SettingsController.php`
- `Application/app/Http/Controllers/Admin/TradingviewController.php`
- `Application/resources/views/scripts/view.blade.php`
- `Application/resources/views/user/settings/request-access.blade.php`
- `Application/resources/views/user/gallery/partials/activation-dashboard.blade.php`

## Notes

- This system is service-driven and state-sensitive, so access and approval changes should be implemented in the service layer first, then reflected in models/controllers/UI.
- `plans.scripts` is JSON-based, so plan/script membership changes must continue to respect existing synchronization logic.
- Trading metrics should continue to come from uploaded data and service-layer calculations, not Blade-side calculations.
