# PineScriptLab — Phase 13 controlled TESTNET acceptance preparation

**Preparation only. Not authorization to trade.**

This package contains a read-only Windows environment preflight, an operator acceptance runbook, an evidence worksheet, and a future authorization implementation design. It **does not** include a production PHP replacement, an enabled exchange-close authority, a job dispatcher, or any command that places or cancels orders.

The current `SlTpIsolatedCloseExecutionAuthority::assertAuthorized()` still always throws. **Keep it that way until a separate scoped code review and explicit authorization.**

## Package contents

- `scripts/testing/InspectSlTpTestnetAcceptanceReadiness.ps1` — read-only local environment inspection. It does not call authenticated exchange APIs, dispatch jobs, or create runs.
- `TESTNET_ACCEPTANCE_RUNBOOK.md` — phase-by-phase operator plan and stop conditions.
- `TESTNET_EXECUTION_AUTHORIZATION_DESIGN.md` — reviewed implementation proposal, not executable code.
- `TESTNET_ACCEPTANCE_EVIDENCE.md` — operator worksheet for acceptance results and incident recording.
- `SOURCE_BASELINE_SHA256.md` — representative source hashes for integrity review.

## How to use now

1. Extract into your working Laravel Application directory with Beyond Compare. **Only one new `.ps1` file is added under `scripts/testing`.** The other files are documentation.
2. Open PowerShell from `C:\ProgramData\envkit\projects\pscriptlab\Application`.
3. Run this read-only command:

   ```powershell
   powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\testing\InspectSlTpTestnetAcceptanceReadiness.ps1
   ```

4. Send back the sanitized JSON result. A `local_preflight_passed` result means only local evidence was checked; it is **not permission** to create runs, start workers, submit exchange orders, or change authority code.

## Verified source basis and limits

Prepared from the user's source ZIP `pscriptlab-phase13-audit-current.zip`, with the subsequently provided durable recovery audit patch layered for review. The user reported 253/253 regression invocations, 11/11 worker retry tests, the MySQL audit migration applied, and zero open TESTNET positions/orders on both exchanges. Those are **historical check results, not guarantees of current state**. This sandbox cannot inspect the user's current Windows database or run its Laravel PHPUnit suite.

The runbook intentionally avoids proposing a TESTNET-only parallel trading path. The future acceptance must exercise the SAME production trading service path using only TESTNET credentials/endpoints and an explicitly approved, short-lived execution authority. LIVE and non-target accounts stay denied.
