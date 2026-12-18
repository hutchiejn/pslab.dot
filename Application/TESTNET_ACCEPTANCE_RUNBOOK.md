# Phase 13 — Controlled Binance/Bitget TESTNET SL/TP acceptance runbook

**State: DRAFT / PREPARATION ONLY — NO EXCHANGE EXECUTION APPROVED**

## 1. Objective and fixed scope

Demonstrate one logical bot can maintain **independent** Binance Futures TESTNET and Bitget Futures DEMO positions and close them via automatic Stop Loss / Take Profit. The acceptance must use the shared production bot/position/close-sync/compounding code paths, with only the environment-specific API credentials and endpoints differing. TESTNET success reduces risk but does not guarantee LIVE behavior.

| Item | Scope |
|---|---|
| Logical bot | `7` |
| Symbol | `BTCUSDT` (reconfirm live DB record) |
| Binance Futures TESTNET | target `9`, exchange API key record `9` |
| Bitget Futures DEMO | target `10`, exchange API key record `6` |
| Queue | database, `sltp-isolated-testnet-<run-uuid>` (run-specific) |
| Run TTL | 21,600 s (6 h) |
| Evaluation window | 900 s (15 min) |
| Signed job envelope TTL | 120 s |
| Default database `retry_after` | 420 s unless application configuration overrides |

**Mandatory rule:** The current production `SlTpIsolatedCloseExecutionAuthority` always throws and **must remain disabled** during this preparation. No generic environment variable, browser button, or unsecured Artisan flag may turn this authority on. None of the commands marked as PREPARATION below creates/dispatches a run or places orders.

## 2. Historic evidence; do not treat as live authorization

- Regression group: 253/253 individual invocations passed (user's last result).
- Standalone worker-handler suite: 11/11 tests, 131 assertions passed.
- Durable recovery and inventory suites: 53/53 and 11/11 passed at last report.
- Local Windows check: no matching queue workers, PHP scheduled tasks, or services found at the time.
- MySQL migration `2026_10_13_000001_create_sl_tp_no_submission_recovery_audit_events`: user reports applied; table exists.
- Last local inventory: no queue entries, claims, unresolved closes, scale-ins, or unmatched recovery authorizations for bot 7 targets 9 and 10.
- Last operator dashboard review: both TESTNET/DEMO accounts reported zero positions, regular orders, and conditional/algo orders across all symbols.

**These are snapshots.** All must be refreshed before a later authorized acceptance session; never infer current state from an earlier screenshot or response.

## 3. Preparation gates (NO trading)

1. Confirm an offline, separately restorable MySQL backup and secure retention of the same Laravel `APP_KEY` (do not share secrets). Verify clean repository/patch handoff independently of the dirty working directory.
2. Run `powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\testing\InspectSlTpTestnetAcceptanceReadiness.ps1` from the Application root. Inspect any blockers without deleting rows.
3. If needed, independently run the read-only database inventory: `php artisan sl-tp:isolation-inventory --json`.
4. Confirm the saved account scope using `php .\scripts\testing\InspectSlTpTestnetExchangePositions.php` **without** `--query-positions`. This is config-only.
5. Recheck both exchange DEMO/TESTNET dashboards for **all symbols**: positions, regular orders, conditional/algo/plan orders, long and short/hedged legs, account environment, and that the Bitget API key is DEMO-only. Record counts, not secrets.
6. Check Windows processes, scheduled tasks, service wrappers, and any alternate terminals or containers. No isolated worker, scheduler, or automatic dispatcher may be running. A clean MySQL inventory does not prove a worker is stopped or an exchange account is flat.
7. Repeat focused mocked tests and the 253-invocation regression runner after ANY production-code change. Use the repository's `RunMultiExchangeTests.ps1 -Group Regression` sequential SQLite harness; do not run `phpunit .\tests` because Dusk/browser test discovery previously failed.

**Any mismatch, unknown state, changed authority hash, unverified demo credentials, open orders, pending close, or missing audit evidence is a HARD STOP.** Do not auto-delete queue rows, force-retry failed jobs, or release claims.

## 4. Authorization design review (BEFORE running any trading commands)

A separate human approval is required for an explicit, reviewed **TESTNET-only** production-path execution authority. This package does not implement or enable it. Review `TESTNET_EXECUTION_AUTHORIZATION_DESIGN.md` first.

Approval must explicitly name: bot 7, BTCUSDT, target 9/account 9 Binance TESTNET, target 10/account 6 Bitget DEMO, maximum allowed **per-exchange notional, margin, leverage and contracts**, which SL/TP side(s), maximum trades/closes, valid time window and expiration, operator, and stop/rollback owner. Confirm exchange minimum order quantity/tick precision with the actual demo account before selecting size; do not invent a nominal dollar size. Keep shared LIVE support for Binance/Bitget/KuCoin/OKX untouched.

**Approval to prepare a runbook is not approval to place TESTNET or LIVE orders.** There is no authorized placement action in this package.

## 5. Future controlled TESTNET execution sequence (NOT AUTHORIZED HERE)

The steps in this section are a **design and evidence checklist**, not commands to execute now.

**Pre-entry:** With exclusive test accounts verified empty, record account equity, bot and per-target initial investment, symbol, leverage, margin mode, position mode, intended order quantity, intended stop and take-profit trigger prices, exchange clock skew, and unique run ID. Place the smallest exchange-valid test positions only after separate explicit authorization and corresponding reviewed code changes. Avoid `bots:queue-sl-tp` without `--isolation-run`, `php artisan schedule:run`, or an unscoped `queue:work`: they may interact with unrelated regular trading queues.

**Test A — Binance independent close:** Trigger one side (SL or TP) on target 9 while the other target is unaffected. Verify the exact client order ID and exchange order ID, terminal `FILLED` status, full expected quantity, actual realized net PnL and fees, durable execution state, only target-9 compounding, and preservation of target-10 position and investment.

**Test B — Bitget independent close:** Repeat for target 10. Verify the same independent reconciliation, actual net PnL, and preservation of target 9.

**Test C — Opposite close reasons / order outcome:** Where permitted by the new explicit authorization, exercise the opposite SL/TP outcome or separate fresh positions, to demonstrate not only the first path.

**Test D — Interrupted/duplicate close:** Simulate interruption only in an approved mocked environment by default. Real TESTNET interruption testing, if separately approved, must not create an uncertain second exchange order. Durable close ID and client order identity stay stable; unresolved fills keep the position exclusively claimed and never compound estimates.

**Test E — Stale job, revocation and worker restart:** In mocks confirm expired 120-second envelope rejects a delayed 420-second reservation retry, no automatic self-reauthorization. Do not start the worker on unreviewed stale jobs.

For every test compare **exchange evidence** (position, open order, trigger/conditional order history, order/trade fills, fees, realized PnL) with **application evidence** (target-specific positions, execution IDs/status, close sync, target investment, bot legacy snapshot, audit events). Capture timestamps and sanitized IDs, not API credentials. Flat exchange positions are not sufficient proof of correct PnL compounding.

## 6. Safe stop / rollback logic (future authorized session only)

**If any discrepancy appears:** stop new isolated dispatch; keep other trading queues untouched; block new authority issuance; assess outstanding jobs and irreversible exchange submissions; *do not* clear queues or free claims. Preserve the database, job rows, logs, durable close identities, audit entries, and exchange order history. Distinguish a prepared execution from submitted/unknown/partially filled orders before deciding how to recover.

The command `php artisan sl-tp:isolation-run stop --run=<run-uuid>` is a **state mutation** and belongs only to a later authorized incident runbook. Based on source, it can transition a run to revoked or draining. It does **not** safely release position claims by itself. Do not invoke it during read-only preparation.

A code rollback alone cannot reverse an already submitted TESTNET order. A database restore can erase local evidence while leaving exchange-side state unchanged, so **do not restore a pre-test database over an active/uncertain close**. Preserve durable audit records, signed payload evidence and `APP_KEY`. The no-submission claim-recovery API requires separate operator evidence and must never be used for ambiguous close states.

## 7. Go / no-go criteria for future session

**GO only after all are true:** explicit separate TESTNET-order authorization with numerical caps; reviewed production-path TESTNET authority implementation; test account identities/endpoint checks; current zero-state (or recorded controlled position state); operator backup/restore tested; empty unrelated queue/claims; durable audit table accessible; process/worker controls reviewed; fresh regression and focused safety tests green; a rollback/operator on call; full evidence template prepared.

**NO-GO:** any LIVE credential, unverified Bitget demo identity, changed bot/target/account/symbol, extra open order, incomplete/unknown execution, expired run or seal, queue or audit blocker, unreviewed retry/config change, inability to stop the specific queue, missing position/PnL evidence, or any code path bypassing `SlTpIsolatedCloseExecutionAuthority`.

## 8. Post-acceptance evidence and sign-off

Record every exchange-side filled trade and matching durable execution reference, verified fees/net realized PnL, per-target investment before/after, protection-order cleanup ownership, worker/queue state, and any nonterminal or unexpected state in `TESTNET_ACCEPTANCE_EVIDENCE.md`. An observer should sign off on both exchange ledgers before marking Phase 13 end-to-end acceptance complete. TESTNET acceptance does not itself authorize LIVE deployment.
