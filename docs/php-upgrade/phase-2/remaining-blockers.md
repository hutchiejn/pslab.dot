# Phase 2 remaining blockers

The IDs and severity below follow the [Phase 1 risk register](../risk-register.md). Checkpoint 1 added documentation only. For every row, changes to application files, dependencies and tests are **none**. Verification here covers local environment and metadata. Release or security remediation is tracked independently.

| Phase 1 ID | Severity | Original evidence and Checkpoint 1 result | Status / next evidence |
|---|---|---|---|
| R-01 | Critical | Locked Laravel 10.50.3 and critical advisory. The installed version and end of regular support were reconfirmed. | Open. Refresh advisory and verify applicability in Checkpoint 2. |
| R-02 | Critical | PHP 8.3.30 predates upstream security patches. Both current local CLI and app CGI still resolve to 8.3.30. | Open. Qualify the PHP 8.3 patch independently, with actual production version and backport status verified later. |
| R-03 | High | Root graph fails PHP 8.3. Reproduced on installed and locked graphs. Five locked packages block it. | Cause verified. Root usage decision and any corrective implementation remain open. |
| R-04 | High | App declares PHP ^8.1 while the locked graph requires a higher runtime. Verified production-only PHP 8.2 failure on ZipStream's 64-bit requirement. | Open. Align the release contract after approval and qualification. |
| R-05 | High | PHP constraints permit 8.5 while Laravel 10's supported range ends at 8.3. Both points were reconfirmed. | Open. Supported framework and target runtime must be qualified separately. |
| R-06 | Critical | Workbook and HTTP parser dependency advisories. | Phase 1 evidence carried forward to Checkpoint 2. |
| R-07 | Medium | First-party and Sanctum deprecations in Phase 1. Sanctum 3.3.3 remains installed. | No rerun in Checkpoint 1. Checkpoint 7. |
| R-08 | High | Carbon 3 changes date difference and timestamp semantics. App remains on Carbon 2.73.0. | Future framework migration regression gate. |
| R-09 | Critical | Currency, quantity and price rounding compatibility risks. | Open. Isolated baseline and targeted regression coverage. |
| R-10 | Critical | Multiple runtimes and unknown production parity. CLI and local app CGI reconfirmed. An additional Windows PHP 8.4.23 TS binary is on PATH. | Production web, CLI, queue and scheduler profiles remain open. |
| R-11 | Critical | Mixed-version job and scheduler replay risk. | Open. Require isolated worker/replay and rollback verification. |
| R-12 | High | Legacy image and gateway packages. Intervention 2.7.0 remains locked. | Open. Dependency and integration disposition. |
| R-13 | Critical | No isolated full-suite baseline. Active PHPUnit XML still leaves database settings commented. | Open. Checkpoints 3 and 4. |
| R-14 | Critical | Dirty working tree and unverified rollback. Worktree and baseline commit differences reconfirmed. | Open. Preserve reproducible release input and rehearse restore later. |
| R-15 | High | PHP 8.5 configuration, OPcache and MySQL TLS compatibility. No 8.5 binary found in checked locations. | Open. Qualify on target runtime and production-equivalent environment. |
| R-16 | High | Framework changes to session, request and URL behavior. | Open. Regression assessment and isolated acceptance. |
| R-17 | Medium | PHP tooling version constraints and framework alignment. PHPUnit 10.5.64 and related package versions reconfirmed. | Open for later framework work. |
| R-18 | High | Render, performance and enabled integration evidence remains incomplete. | Open. Qualified baseline and production runtime checks. |
| R-19 | Critical | Possible payout claim contention documented in Phase 1. | Carried forward. Isolated concurrency regression needed before classification or change. |

**Remaining release gates** include security disposition, test isolation and full baseline, necessary approved fixes, production parity, and restore rehearsal. The root package failure is reproducible and understood. Its appropriate remediation depends on the external consumer check.

## Checkpoint 2 security disposition

- **Critical TokenGuard (R-01)**: 10.50.4 is the verified Laravel 10 fix; the candidate 10.50.5 inherits it. No local TokenGuard route was identified. The patch is uninstalled and production guard configuration remains open.
- **Residual framework findings (R-01/R-05)**: five feed entries remain even in the feasible Laravel 10 candidate. They include two records for a reachable default email validation issue. Qualify a supported framework, with Laravel 13 preferred.
- **App input/parser notices (R-06)**: all non-framework app advisories have a candidate within current PHP and dependency-major boundaries. Safety, output precision and business regressions remain untested.
- **Independent root (R-03)**: a six-package solution clears its advisory matches in the solver. Its existing PHP >=8.4.1 floor, actual consumption and ownership remain open.

[Advisory matrix](security-advisory-matrix.md) · [Remediation plan](security-remediation-report.md)

## Checkpoint 3 isolation disposition

- **R-13, R-14:** The default full-suite path lacks a qualified runner and test DB. A name-only guard runs after boot and ordinary env values remain available. No isolation change or operational verification occurred.
- **R-10, R-11:** Explicit DB queues, failed jobs, scheduler locks and retries extend beyond XML defaults. Prove worker and scheduler isolation in a separate approved profile.
- **R-09, R-16, R-18, R-19:** Exact financial results, auth/session/browser and concurrent SQL evidence remain pending. Use a dedicated MariaDB lane where SQLite cannot exercise production-like behavior.
- **Security risks:** Checkpoint 2 findings remain open. Finish isolation before executing the full baseline or qualifying patches.

[Isolation risks](test-isolation-risk-register.md) · [Resource gates](test-environment-isolation.md#resource-matrix) · [Proposed remediation](test-isolation-remediation-plan.md)

## Checkpoint 3B release blocker

CP3B.1 failed the direct Artisan pre-bootstrap gate. A test-only bootstrap cannot intercept the parent process before Laravel boots. [Source order and required approval](isolated-test-runner-guide.md#why-the-requested-runner-gate-cannot-pass-yet)

A repository-free offline Windows guest passed adapter, route, local loopback and child route checks. This reduces runner infrastructure uncertainty, while I-07 and the other resource controls stay unresolved for the real test run. Both database profiles, credentials, named queues, storage, SDK and browser behavior remain unqualified. No Checkpoint 4 activity is authorized. [Synthetic check results](synthetic-safety-check-results.md)

## Artisan gate retest

The tested direct Artisan forms now fail safely before autoload. The isolated runner, direct PHPUnit preflight, database profiles and remaining safety probes still gate the full baseline. [Approved change](isolation-implementation-report.md#approved-artisan-change)

## Earlier CP3B.1 blocker

Raw PHPUnit can skip the project XML and execute plain `PHPUnit\Framework\TestCase` tests without the shared preflight. A test-only bootstrap also cannot enforce isolation for a standalone script that calls Laravel or Playwright independently. The browser fixture that shares the Laravel app is guarded. Independent browser automation, child Chromium, an application-capable dependency payload and the two Laravel database profiles still need operational qualification. R-13 remains open and Checkpoint 4 remains held. [Entry points and evidence](isolation-implementation-report.md#cp3b1-operational-verification)

## Revised boundary decision

Independent plain PHPUnit fixtures remain unsupported standalone execution. Their ability to run from arbitrary host CLI commands is outside CP3B.1 acceptance. Real Laravel harness attempts must still be refused before unsafe initialization. Direct operational scripts and browser drivers that can select the ordinary app remain explicitly excluded from the supported test command. The inventory records their actual bootstrap or connection path and the required control for later qualification. [Controlled boundary](controlled-test-execution-boundary.md)

## Earlier operational stop at CP3B.3

MariaDB ran on a guest-owned loopback listener and Laravel's restricted-schema probe passed nine assertions. The guest exported the event log and completion stage marker without delivering the runner's final JSON receipt. Resolve and verify the guest evidence handoff before advancing to queue and later isolation gates. Real browser workflows, production DB parity, external test doubles, named queue/Redis resources and final storage isolation remain unqualified. The full baseline is unauthorized. [Probe evidence](synthetic-safety-check-results.md#cp3b3-disposable-mariadb)

## Current Phase 2 isolation state

The handoff defect is resolved. CP3B.3–CP3B.7 have validated synthetic receipts. There is no unresolved critical failure for the fixed synthetic execution modes. The existing runner accepts synthetic checks only. Production runtime and database parity, actual browser flows, and provider-specific business cases remain unverified. [Result evidence](synthetic-safety-check-results.md#receipt-handoff-remediation)

## Earlier Checkpoint 4 baseline execution blocker

The user authorized Checkpoint 4. The launcher still lacks guest PHPUnit discovery and a fixed application baseline selection. This infrastructure limitation blocks R-13, even though the synthetic isolation receipts remain valid. Existing Dusk and application-browser entry points also have separate prerequisites. Add the smallest baseline selection to the existing launcher and validate it there before application execution. [Failure register](baseline-failure-register.md) · [Proposed correction](full-baseline-test-report.md#smallest-required-infrastructure-correction)

## Current compatibility and implementation gates

The revised checkpoint ended work on a general-purpose baseline launcher. R-13 remains a coverage limitation, with targeted qualification required for affected paths. Stage B qualified the local PHP patch bridge. The remaining implementation gates include the local background process cutover, production host/SAPI parity, removal of the Carbon 2 dependency and migration of the affected date semantics, Sanctum and schema changes, guest qualification of financial/queue/SDK behavior, and deployment rollback. The separate root dependency graph still has unknown consuming ownership. Five application framework advisory entries remain in the actual Stage A audit. [Stage A results](security-remediation-report.md#stage-a-implementation) [Prioritized implementation plan](revised-checkpoint-4-compatibility.md#prioritized-implementation-and-rollback)
