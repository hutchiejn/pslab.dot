# Bot Feature Implementation Plan

## Overview

Three tasks to extend the Trading Bot module:

1. **Manual Close Position** — UI button to close exchange position without a TradingView signal
2. **Per-bot Stats + Positions + History tabs** — Summary card, paired positions view, and chronological activity log on the bot show page
3. **Redesigned Bot List Row** — Rich card-style row with inline stats (Image 4)

---

## User Review Required

> [!IMPORTANT]
> **Stats from response_payload**: Profit, PnL, and avg fill price are extracted from Binance's `response_payload` JSON that is already stored in `bot_order_executions`. A new `avg_price` and `realized_pnl` decimal column will be added to store these cleanly for fast querying. Existing records will have `null` for these fields until new orders come in.

> [!IMPORTANT]
> **Position pairing**: The "Positions" tab pairs open/close executions by sequence (last unfulfilled open before each fulfilled close, per bot). This works reliably for one-way position bots. For reversal bots that open+close in one signal, the pairing still works but the entry price will be from the open execution in the same webhook event.

> [!WARNING]
> **New migration required**: `php artisan migrate` must be run after deployment for the two new columns (`avg_price`, `realized_pnl`) on `bot_order_executions` and the new `bot_activity_logs` table.

> [!NOTE]
> **Bot Activity Log**: The History tab (Image 3) shows "Bot enabled / Bot disabled" events. These don't exist yet. A new `bot_activity_logs` table + model will record these whenever `pause()` or `resume()` is called.

---

## Proposed Changes

### Database Layer

#### [NEW] Migration: `add_stats_columns_to_bot_order_executions_and_create_activity_logs`
- Add `avg_price decimal(20,8) nullable` to `bot_order_executions`
- Add `realized_pnl decimal(20,8) nullable` to `bot_order_executions`
- Create `bot_activity_logs` table: `id`, `user_bot_id` (FK→user_bots), `event` (string: enabled/disabled/created/settings_changed), `metadata` (json nullable), `created_at`, `updated_at`

---

### Model Layer

#### [MODIFY] [BotOrderExecution.php](file:///c:/laragon/www/pscriptlab/Application/app/Models/BotOrderExecution.php)
- Add `avg_price` and `realized_pnl` to `$fillable`
- Add decimal casts for both new fields

#### [NEW] `BotActivityLog.php`
- `App\Models\BotActivityLog`
- Constants: `EVENT_ENABLED`, `EVENT_DISABLED`, `EVENT_CREATED`, `EVENT_SETTINGS_CHANGED`
- Relations: `bot()` → BelongsTo UserBot

#### [MODIFY] [UserBot.php](file:///c:/laragon/www/pscriptlab/Application/app/Models/UserBot.php)
- Add `activityLogs()` → HasMany BotActivityLog

---

### Service Layer

#### [MODIFY] [BotOrderExecutionService.php](file:///c:/laragon/www/pscriptlab/Application/app/Services/TradingBots/BotOrderExecutionService.php)
- Update `recordExecution()` to extract `avg_price` from `data_get($data, 'response_payload.data.avgPrice')` and `realized_pnl` from `data_get($data, 'response_payload.data.fills.*.realizedPnl')` (summed) or from Binance `realizedPnl` field
- Add `closeManualPosition(UserBot $bot): array` — closes the current open position without needing a webhook event; creates a synthetic `BotWebhookEvent` record with source=`manual`, then calls `closePosition()`

#### [NEW] `BotStatsService.php`
- `App\Services\TradingBots\BotStatsService`
- `summaryFor(UserBot $bot): array` — returns:
  - `profit` (sum of realized_pnl on fulfilled close executions)
  - `trading_days` (count of distinct dates with fulfilled executions)
  - `closed_positions` (count of fulfilled reduce_only executions)
  - `total_wins` (fulfilled close executions where realized_pnl > 0)
  - `total_losses` (fulfilled close executions where realized_pnl < 0)
  - `win_rate` (wins / closed × 100)
  - `growth` (profit / investment_value × 100)
- `positionsFor(UserBot $bot, int $limit = 50): Collection` — pairs open+close executions into position rows: type (Long/Short), entry_price, exit_price, contracts, realized_pnl, opened_at, closed_at
- `historyFor(UserBot $bot, int $limit = 50): Collection` — merges `bot_order_executions` (fulfilled) + `bot_activity_logs` into a unified chronological collection, each item tagged as `trade` or `action`

---

### Controller Layer

#### [MODIFY] [BotController.php](file:///c:/laragon/www/pscriptlab/Application/app/Http/Controllers/User/BotController.php)
- Update `show()` to inject `BotStatsService` and pass `$stats`, `$positions`, `$history` to the view
- Add `closePosition(UserBot $bot, BotOrderExecutionService $service)` — calls `closeManualPosition()`, flashes success/error toastr, redirects back
- Update `pause()` to log `BotActivityLog::EVENT_DISABLED`
- Update `resume()` to log `BotActivityLog::EVENT_ENABLED`
- Update `store()` to log `BotActivityLog::EVENT_CREATED`

---

### Routes

#### [MODIFY] [web.php](file:///c:/laragon/www/pscriptlab/Application/routes/web.php)
- Add `Route::post('{bot}/close-position', 'BotController@closePosition')->name('close-position');` inside the `bots.` group

---

### Views

#### [MODIFY] [show.blade.php](file:///c:/laragon/www/pscriptlab/Application/resources/views/user/bots/show.blade.php)
**Major redesign:**
- Add "Close Position" button in the header actions area (with confirmation modal)
- Replace left panel "Bot Setup" plain dl list → **Summary card** (Image 1 style):
  - Exchange (logo + name), Symbol, Investment Type, Leverage, Api Key (account name), Order Size, Profit, Trading Days, Closed Positions, Total Wins, Total Losses
  - "Live/Testnet" badge in top-right of card header
- Add tabbed section on the right replacing the two plain tables:
  - **Tab: Webhook Events** (existing content, keep)
  - **Tab: Recent Orders** (existing content, keep)
  - **Tab: Positions** (Image 2) — table with Type, Price (Entry/Exit), Contracts, Profit (Realized), Open/Close datetimes
  - **Tab: History** (Image 3) — table with Action/Trade label, description (trade: "Open long 616 VIRTUAL at 0.636 (≈$39.18)"), profit, datetime

#### [MODIFY] [index.blade.php](file:///c:/laragon/www/pscriptlab/Application/resources/views/user/bots/index.blade.php)
**Row redesign (Image 4):**
- Remove old multi-column table (Bot | Exchange | Investment | Last Signal | Last Order | Status | Actions)
- Replace with card-style rows:
  - Left: Symbol icon placeholder + symbol name bold, Exchange · Bot name subtitle, mode badge (Live/Testnet) + status badge (Active/Disabled)
  - Center stats strip: Leverage (x10), Order Size (USDT), Win Rate (%), Growth (%), Profit (USDT), Trading Days
  - Right: "···" dropdown menu (View, Edit, Pause/Resume)
- Load stats eagerly per bot using `BotStatsService` in `BotController::index()`

#### [MODIFY] [extra.css](file:///c:/laragon/www/pscriptlab/assets/extra/css/extra.css)
- Add styles for: stats strip, new bot row layout, summary card KV rows, positions table, history table (action/trade row types), tab bar

---

## Verification Plan

### Automated Tests
- `php artisan migrate` — must complete without errors
- `php artisan route:list | findstr bot` — verify `close-position` route appears

### Manual Verification
1. Go to bot list → confirm rows show new stat strip layout
2. Go to bot show → confirm Summary card has all fields
3. Click Positions tab → confirm table renders (empty state OK if no data)
4. Click History tab → confirm table renders
5. Pause and resume a bot → check history tab shows "Bot disabled / Bot enabled"
6. Click "Close Position" → confirm request hits the route, Binance is called, order logged
