# Future TESTNET execution-authority design — review only

**NOT IMPLEMENTED. NOT ENABLED. NO ORDERS MAY BE SENT.**

The inspected source intentionally denies all isolated exchange operations in `app/Services/TradingBots/SlTpIsolatedCloseExecutionAuthority.php`; its `assertAuthorized()` always throws `DomainException`. That implementation remains unmodified in this package.

The goal of a *future*, explicitly approved code change is to exercise the **existing shared production close execution path**, under independent environment/scoping controls, **without enabling LIVE exchange access** or substituting a TESTNET-specific execution implementation. This must not use a simple `TESTNET_ENABLED=true` toggle, reusable signed token in queued payload, a bypass route, or a generic exchange client method callable outside the isolated close lifecycle.

## Acceptance-specific authority boundaries (future implementation)

- **Immutable approved scope:** bot 7, symbol BTCUSDT, target 9 / account 9 / Binance Futures TESTNET, target 10 / account 6 / Bitget Futures DEMO. Verify the *resolved HTTP endpoint*, driver, market type, and demo credentials on each authorization check; DB `is_live=false` is insufficient.
- **Operation control:** separately authorize the only required stages of the existing isolated lifecycle (`submit`, `recover`, `synchronize`, `cleanup`, `complete`), retaining all durable close identity, full-fill checks, ownership, and financial safeguards. Ensure an approval doesn't inadvertently permit ordinary trading or cross-exchange LIVE operations.
- **Quantitative caps:** maximum one initially approved position per target; explicit per-target leverage, gross notional, base quantity and margin ceiling from current exchange filters. Disallow increases, unexpected direction changes, and orders beyond approved exposure. Do not choose these sizes until verifying current demo-account filters.
- **Short-lived approval:** operator-acknowledged, audit-backed, target-bound, run-bound, expires after a short review window, no silent renewal. Re-evaluate time, scope, credentials, and remaining budget before any irreversible submission.
- **Idempotency & recovery:** require durable prepared close with unchanged client order ID; atomic submission claim; no second order after response uncertainty; full fill and authoritative net PnL for sync; preserve exclusive position ownership for any unresolved state. Do not allow expiry or operator checkbox to release a submitted/unknown close.
- **Pre- and post-conditions:** inventory clear and exchange-state reconciliation BEFORE authority creation; runtime guard at submission AND for recovery/cleanup; snapshot and audit before and after each operation. Inability to write audit must fail closed before submission (not just before claim release).
- **Kill behavior:** ability to stop new dispatch and revoke future submissions without discarding already submitted close recovery; queue name must be an exact `sltp-isolated-testnet-<run-id>` on `database`; no global queue worker; delayed jobs older than signed 120-second authority fail closed.
- **Cross-exchange compatibility:** no changes to Binance/Bitget/KuCoin/OKX regular LIVE order paths, no symbol-wide protection cancellation, and no TESTNET-only duplicated business logic.

## Required test-first acceptance contract

Before implementing any TESTNET authority, write failing tests for unauthorized LIVE scope, wrong account, wrong symbol, wrong target, stale/double approval, forbidden stage, excessive notional, leverage mismatch, queued payload replay, expired signed job, concurrent submission race, partial fill, unknown result, missing net PnL, and unchanged ordinary LIVE trading. Prove that only explicitly approved small DEMO/TESTNET scenarios can enter the shared submission path.

Test positive flows using mocked adapters first and validate the complete Regression group. Current regression passes do **not** test any real TESTNET order submission through the always-deny authority.

## Required review and approval gate

A separate user decision must explicitly authorize the proposed code diff and its limits. The approver must decide whether to authorize TESTNET order submission *at all*, plus both per-target maximum position sizes and whether controlled manual entry/exit is permitted. If any one is unspecified, keep the always-deny implementation.

Deployment of the future authority and start of worker must be separate actions with a human acknowledgement of fresh inventory and exchange dashboard evidence immediately before the test. There is **no activation instruction in this package**.
