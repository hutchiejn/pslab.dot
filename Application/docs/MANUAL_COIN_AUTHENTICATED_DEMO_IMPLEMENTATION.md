# Manual Multi-Coin authenticated DEMO integration

Release status: **BLOCKED pending external acceptance and regression clearance**.
Binance, Bybit, Bitget and OKX now have executable DEMO clients, authenticated
accounting, two-step reversal, native position protection and independent follower
execution. KuCoin stays disabled because a supported replacement DEMO environment
has not been verified. No real exchange requests/orders, operational migrations,
deployment or `.env` enablement were performed. LIVE remains disabled in this feature.

## Inventory and phase status

The checkout already had allocations, intents, attempts, fences, native payloads,
five-venue signing, mock transport, read-only reconciliation, settlement reviews,
reversal/protection plans and structural copy-route reviews. These are reused.
Raw/offline `submit()` and `book()` methods remain denied; an operator review or
signed payload cannot book a position or authorize an order.

| Phase | Implemented | Outstanding acceptance |
| --- | --- | --- |
| 1 | Four dedicated clients through existing ExchangeManager/adapter capability; owner/account allowlists; fresh credential, permission, mode, leverage, market and exposure certification; exact sizing/contracts; committed uncertainty and one durable wire claim before one submission | Real account certification and authorized DEMO orders; supported KuCoin replacement |
| 2 | Authenticated order/fill IDs, explicit USDT fees/funding, bounded paging, exact cost basis, weighted entry, partial reductions, unique bookings and locked transactions; independent bot/account/symbol positions | MySQL migration, parallel-process/crash checks and native history retention |
| 3 | Verified CLOSE/flat/accounting/funding before a separately identified opposite OPEN; native LONG/SHORT mark-price SL/TP, tick checks, position generations, modification/cancellation, spawned fill linkage, partial-size replacement and sibling cleanup | Real native trigger/cancellation and reversal acceptance |
| 4 | Existing route checks reused; durable settled-parent deliveries and cycles; independent follower allocation, sizing, fills and P&L; both-side cross-exchange consent; OPEN/Scale-In/CLOSE and separate reversal legs; partial-fill recovery and isolated failures | Real cross-exchange DEMO acceptance and worker-restart/concurrency checks |
| 5 | Owner-scoped controllers; trading/protection and follower authorization/history controls; DB-only GET rendering; separately gated scheduler; PHPUnit, source preflights, migrations and source artifacts | Browser acceptance, full regression clearance and external security/rollback signoff |

The read-only release audit distinguishes implementation from acceptance. It
cannot authorize orders and still exits nonzero with `BLOCKED`.

## Submission and accounting

An owner stages a UUID intent for its exact allocation and position. The executor
reuses existing attempts, compiler, signer, fence and bot/account execution locks.
Server gates, owner/operator and account allowlists, active subscription, DEMO mode,
isolated one-way mode and explicit request consent are mandatory. Accounts must be
dedicated to the bot; unrelated pending orders and unattributed net exposure block execution.

Fresh native certification must finish within five seconds. The database commits
`send_uncertain` before transport independently commits its one-use `wire_claimed_at`.
TLS, fixed DEMO hosts, no redirects/proxies/cookies and no automatic retries apply.
ACKs, errors and timeouts never book positions. A crash cannot rearm an uncertain
identity. Recovery queries the original client order ID, including with the gate
off or an expired subscription, and never resends.

Accounting retrieves its own authenticated evidence, verifies native order/client/
trade identity, side, symbol, timestamps, fill totals, fee currency and independent
exposure, then books only new unique fills inside locked transactions. Moving,
conflicting or incomplete snapshots preserve existing accounting. Entry notional
uses 16 decimals; quantities, prices and booked USDT values have an eight-decimal
ceiling. Unsupported precision fails closed. MySQL uses DECIMAL; SQLite test ledgers
use exact strings to avoid floating-point affinity. Unrealized P&L stays separate.

Only explicit USDT settlement/fees are supported. Non-USDT fees and unsupported
Bitget coupon deductions block booking; there is no assumed conversion. Funding
uses explicit windows up to seven days, with a 70-day bounded recovery span. Native
retention can be shorter (Bybit DEMO orders: seven days); unavailable history never
means zero fills. Private production HTTP uses a separate Laravel factory without
an event dispatcher/global logging middleware so Telescope cannot capture signed
URLs, credentials or private bodies. Errors are sanitized. Tests prohibit stray HTTP.

Legacy TradingView retains its flow. Unresolved manual intents and manual-owned
positions block unsafe legacy mutation. Legacy bot-level SL/TP and copy workers do
not execute the new positions.
The legacy minute P&L writer and close-fallback synchronizer explicitly exclude
manual positions, so unrealized estimates cannot overwrite their verified realized ledger.

## Protection and followers

Protection needs persistent owner authorization for the original position cycle.
The same controls and service protect verified follower positions independently,
including when automatic copying has been paused.
Binance uses `/fapi/v1/algoOrder`; Bybit uses reducing conditional market orders;
Bitget uses quantity-specific native `profit_plan`/`loss_plan`; OKX uses reducing
conditional algos. All use mark price. Authenticated algo-to-market order linkage
is required before spawned fills are booked. OKX aggregates at most 20 verified
children, validating each individual order/fill.

Two legs reconcile as one exposure batch, including simultaneous partial fills.
Modification or size changes cancel the exact original protector or spawned market
child, wait for authenticated cancellation, then place new reducing generations.
Cancellation has one committed claim; an uncertain cancellation is queried and
cannot cause a retry/replacement. Closed positions cancel siblings, and their
authorization cannot affect later positions.

Manual CLOSE/Scale-In/reversal suspends and confirms protection cancellation first.
After verified fills, explicit **Reconcile / maintain** or separately enabled
background maintenance restores protection to the new size. This workflow has an
unprotected interval; pending/suspended/degraded states are displayed. Native
protection can trigger independently of Laravel workers.

Followers opt in from **Copied bot → Actions → DEMO coin Copy Trading**, using their
own margin, leverage and account. The parent must also permit cross-exchange copying.
Only authenticated terminal parent settlement creates deliveries; ACKs/operator
reviews cannot trigger copying. A durable cycle maps one parent position to one
independent child position. Child intents reuse the same certification, dispatch
and accounting pipeline, with their own market rules, balances and native quantities.

Partial parent reductions use an authenticated position-quantity snapshot and the
follower's own quantity step, rounded down. Native protective reductions propagate
after terminal authenticated execution. Earlier unresolved deliveries block later
actions for that follower. Reversal propagates as settled CLOSE then the parent's
separately verified opposite OPEN; each follower must settle its own CLOSE and pass
fresh flat certification first. Repeated events never resend. Failures are isolated.

Disable revokes new submissions; existing orders still reconcile. The same owner
can resume an unchanged allocation/credential grant while exposure exists. Changing
sizing/account/scope requires a reconciled flat follower. Controllers cannot stage
unrelated manual child actions.

An owner may explicitly CLOSE its already-verified follower position while copying
or the child bot is stopped, subject to the existing subscription and server gates. This separate
owner exit has durable consent, a stable request identity and the same native
reduce-only/exposure/accounting guards. Pending exit IDs remain available for
recovery after reload; later parent events cannot mutate that retired child cycle.
Resuming a grant does not replay parent orders submitted during its paused interval.

`bots:maintain-manual-coin-demo` runs every minute but makes no exchange requests
unless both execution and background flags are explicitly enabled. It maintains
only persisted owner-authorized lifecycles, bounds each batch, and repairs the
parent-commit/outbox crash gap. Parent Scheduled Actions remain scheduler-only.

## Venue restrictions

| Venue | Fixed DEMO destination and native restrictions |
| --- | --- |
| Binance | `https://demo-fapi.binance.com`; USDT perpetual, single-asset, isolated, one-way |
| Bybit | `https://api-demo.bybit.com`; separate DEMO keys, Unified isolated, ContractTrade permission, positionIdx=0; native per-coin collateral inputs required, with bonus/borrowed/locked values excluded conservatively |
| Bitget | `https://api.bitget.com` with `paptrading: 1` on every request; separate DEMO keys, classic single-asset isolated one-way USDT Futures |
| OKX | `https://openapi.okx.com` with `x-simulated-trading: 1`; Futures/net/isolated mode; exact `ctVal * ctMult`, contract step and alphanumeric identities |
| KuCoin | Disabled; the former sandbox hostname is not a verified replacement environment |

Missing permission/collateral fields, unsupported shapes, unrelated orders,
contract drift, exposure mismatches and incomplete history fail closed. Documentation
and mocked fixtures do not prove compatibility with an actual account.

## Windows installation and testing

The focused diff targets the inspected dirty checkout, **not Git HEAD**. Check
`manifest.json`: existing files must match before-hashes, new targets must be absent.
All after-hashes matching means already applied. Preserve local work and make
timestamped backups of every affected existing file before applying.

```powershell
# Project root, after extracting the focused archive:
git -c core.autocrlf=false apply --check C:\path\to\manual-coin-demo-focused.patch
# Apply only after the complete manifest/preflight matches the intended checkout:
git -c core.autocrlf=false apply C:\path\to\manual-coin-demo-focused.patch
Set-Location Application
composer install
php --ri bcmath
php artisan migrate --pretend
# Review prerequisites and back up the actual target DB before applying:
php artisan migrate --path=database/migrations/2026_11_02_180000_create_manual_coin_demo_accounting.php
php artisan migrate --path=database/migrations/2026_11_02_190000_create_manual_coin_copy_lifecycle.php
php artisan config:clear
php artisan route:clear
php artisan view:cache
# Supplied config forces a fresh in-memory SQLite test DB and default-off gates:
php -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --configuration phpunit.manual-coin.xml --filter ManualMultiCoin
php -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --configuration phpunit.manual-coin.xml --filter BotOrderExecutionServiceTest
php -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --configuration phpunit.manual-coin.xml --filter TradingViewBotWebhookControllerTest
php -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --configuration phpunit.manual-coin.xml --filter CopyTradeLifecycleIntegrityTest
node scripts/testing/CheckManualCoinAuthenticatedLifecycleDeployment.cjs
php scripts/testing/RunManualCoinPhase5ReleasePolicyStandalone.php
php -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --configuration phpunit.manual-coin.xml
```

The full suite has existing failures; read the verification record instead of
treating these commands as clean acceptance. SQLite does not prove MySQL locking.
No operational database was migrated or cleaned to make tests pass.

Trading Bots → Testing Access now has an explicit **Multi-Coin DEMO trading**
section. Select testing users above, select their supported DEMO exchange accounts,
and explicitly enable order execution. The existing Bot Pages Allowlist and
Exchange Development Stage controls grant page access only. Keep background
processing off while testing individual trades. No operational settings were
enabled by this implementation.

`BotSettingsService::manualCoinDemoSettings()` is the shared authorization source
for the dialogs, executor, wire claims, native protection, followers and background
command. Once explicitly saved, the admin DEMO policy overrides the environment
fallback, including an explicit disable. Operators come from the selected testing
users; accounts remain separately scoped. Each authorization reads current DB
settings without the ordinary page-settings cache, so revocation does not require
restarting workers. Unavailable or malformed authorization settings fail closed.
Existing account ownership, LIVE denial, dedicated DEMO credentials, native mode
checks and per-trade owner consent are still mandatory.

Before the admin feature is explicitly configured, these legacy environment
fallbacks remain supported and default off:

```dotenv
MANUAL_COIN_DEMO_EXECUTION_ENABLED=false
MANUAL_COIN_DEMO_BACKGROUND_ENABLED=false
MANUAL_COIN_DEMO_OPERATOR_IDS=
MANUAL_COIN_DEMO_ACCOUNT_IDS=
```

Before enabling, restart long-running scheduler/queue processes to load the shared
mutation guard and lifecycle code. Use existing deployment procedures;
`php artisan queue:restart` requests a graceful queue-worker reload. Never use
production credentials as a DEMO fallback.

Migrations refuse rollback of nonempty financial/copy authorization tables.
Disable execution while retaining code/schema for reconciliation. Export,
reconcile uncertainty and verify backups before a planned rollback.

## Official protocol references checked

- [Binance DEMO host](https://developers.binance.com/en/docs/products/derivatives-trading-usds-futures/general-info)
- [Binance orders, conditional orders and fills](https://developers.binance.com/en/docs/catalog/core-trading-derivatives-trading-usd-s-m-futures/api/rest-api/trade)
- [Bybit DEMO endpoints and retention](https://bybit-exchange.github.io/docs/v5/demo)
- [Bybit native fills](https://bybit-exchange.github.io/docs/v5/order/execution)
- [Bybit isolated collateral formula](https://bybit-exchange.github.io/docs/v5/account/wallet-balance)
- [Bybit funding transaction log](https://bybit-exchange.github.io/docs/v5/account/transaction-log)
- [Bitget DEMO isolation](https://www.bitget.com/docs/classic/demo-trading/rest-api)
- [Bitget contract trading](https://www.bitget.com/docs/catalog/classic-contract-trade/classic-contract-trade)
- [Bitget TPSL/history/cancellation](https://www.bitget.com/docs/catalog/classic-contract-plan/classic-contract-plan)
- [OKX contracts, algos, fills, funding and DEMO](https://www.okx.com/docs-v5/en/)
- [KuCoin sandbox suspension](https://www.kucoin.com/announcement/kucoin-will-delist-the-sandbox-mode-0629)

These sources support protocol choices, not successful real DEMO acceptance.
