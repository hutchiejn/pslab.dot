# Phase 13 — TESTNET acceptance evidence worksheet

**Status:** Draft / no order approval

## Setup and sign-off

| Field | Value |
|---|---|
| Date / local time / time zone | ______________________________ |
| Operator and independent reviewer | ______________________________ |
| Source code reference (clean repo commit / source archive checksum) | ______________________________ |
| Laravel `APP_KEY` safely retained, verified backup/restore test | Yes / No |
| TESTNET-only approval ID, specific expiration | NOT AUTHORIZED |
| Approved maximum Binance quantity / notional / margin / leverage | NOT SET |
| Approved maximum Bitget quantity / notional / margin / leverage | NOT SET |
| Bot / symbol | 7 / BTCUSDT — reverify before session |
| Binance target/account | 9 / 9 — reverify before session |
| Bitget target/account | 10 / 6 — reverify before session |
| Current read-only inventory JSON archived privately | Yes / No |
| All-symbol positions/orders dashboard snapshot rechecked | Yes / No |
| Local workers/tasks/services verified | Yes / No |
| Test authority still always-deny | Yes / No |

## Exchange-side evidence (enter sanitized details only)

| Scenario | Exchange / target | Run ID (sanitized) | Client order ID | Exchange order ID | Expected qty | Filled qty | Terminal status | Net realized PnL | Fee | Before investment | After investment | Unrelated target unchanged? | Outcome |
|---|---|---|---|---|---:|---:|---|---:|---:|---:|---:|---|---|
| Binance isolated SL/TP | Binance / 9 | | | | | | | | | | | | |
| Bitget isolated SL/TP | Bitget / 10 | | | | | | | | | | | | |
| Opposite SL/TP outcome if approved | | | | | | | | | | | | | |

## Recovery evidence

| Field | Detail |
|---|---|
| Prepared durable close created and bound to exact position | |
| Atomic claim prevented second submission | |
| Unknown / partial exchange status failed closed | |
| Exchange full-fill and realized PnL source reconciled | |
| Protection orders cancelled only with verified owner identity | |
| Crash / retry / expired authorization scenario in mocks | |
| Relevant queue job/failed job references | |
| Audit authorization/completion sequence reconciled | |
| Terminal position, queue, run and account state verified | |

## Incident / stop record

| Field | Detail |
|---|---|
| Trigger time | |
| Reason / failed gate | |
| New dispatch disabled at | |
| Outstanding exchange orders/positions at stop | |
| Unresolved durable close IDs preserved | |
| Queue/claim/audit records retained | |
| Recovery reviewed by | |
| Result | |

## Final sign-off

- [ ] Two exchange DEMO/TESTNET ledgers reconcile with application state.
- [ ] No duplicate close or unverified partial-fill finalization.
- [ ] Per-target PnL and compounding confirmed independently.
- [ ] No orphan protection orders; no pending claims or jobs.
- [ ] Durable recovery audit and backups preserved.
- [ ] Reviewer independently approves Phase 13 TESTNET acceptance results.

**LIVE release remains a separate production-readiness decision.**
