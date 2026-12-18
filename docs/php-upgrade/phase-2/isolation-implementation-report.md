# Checkpoint 3B isolation implementation report

**25 November 2026 · CHECKPOINT 3 — QUALIFIED FOR SYNTHETIC ISOLATION · NOT READY FOR UPGRADE**

CP3B.1 qualified the disposable application guest. CP3B.2 qualified pre-provider SQLite safety, and CP3B.3 qualified the MariaDB profile and repaired result handoff. CP3B.4–CP3B.7 qualified the remaining synthetic isolation selections. Checkpoint 4 requires separate approval and an explicit baseline command. [Boundary](controlled-test-execution-boundary.md) · [Current verification](synthetic-safety-check-results.md#receipt-handoff-remediation)

## Initial CP3B.1 assessment

A repository-free Windows Sandbox probe qualified an available offline guest boundary. CP3B.1 then failed a separate requirement: an ordinary direct Artisan test invocation reaches Laravel provider boot before any PHPUnit or test-only hook. The approved scope excludes changing the ordinary Artisan entry point. This is a scope blocker, observed from source without running that command.

`Application/artisan:18–35` loads Composer and the application, then calls the console kernel. The installed `Illuminate/Foundation/Console/Kernel.php:190–202,444–452` runs bootstrap before Artisan command dispatch, with provider boot in its bootstrapper list. Only afterward does Collision's `TestCommand.php:72–132` start a PHPUnit subprocess. The app's installed-state provider logic can access the configured database during that parent boot. Changing `phpunit.xml`, `tests/CreatesApplication.php` or a new test-only bootstrap cannot run ahead of the parent. The currently configured Laravel test guard remains after boot. [Runner guide](isolated-test-runner-guide.md) · [Prior source assessment](test-infrastructure-inventory.md)

## Sub-checkpoints

| Step | Finding IDs | Work and verification | Remaining gap and rollback |
|---|---|---|---|
| CP3B.1 runner and direct preflight | I-01–03, I-07, I-13, I-16–18 | Verified PHP 8.3.30 binary, enabled Windows Sandbox, offline guest/loopback and child route isolation. Direct parent Artisan path failed the design gate (B05). | Stop before repository code changes. Closed only the disposable probe client. No launcher or guard to revert. |
| CP3B.2 pre-boot DB controls | I-01–04, I-16 | Blocked by CP3B.1. | Existing boot order remains. No tests or changes to roll back. |
| CP3B.3 SQLite and MariaDB | I-03, I-04, I-15 | Blocked. Neither profile launched. | No schemas, credentials, migrations or data resources introduced. |
| CP3B.4 queue/cache/Redis/scheduler | I-08, I-09, I-12 | Blocked. | Explicit named connections and lock stores remain unverified. |
| CP3B.5 client doubles | I-05–07, I-10, I-14 | Blocked. No existing mocks changed. | SDK/transport rejection and regression preservation remain untested. |
| CP3B.6 network enforcement | I-05–08, I-10, I-13 | Guest-only infrastructure proof belongs to the CP3B.1 preflight. Full application and browser qualification was stopped. | No external canaries, real network clients or guest application workload were run. |
| CP3B.7 credentials and storage | I-01, I-10–15, I-18 | Blocked. Probe used only synthetic script and output files. | No app settings, fixtures, credentials or storage changes. |

## Before and after

| Metric | Before | After |
|---|---:|---:|
| Critical risks unresolved | 8 | 8 |
| High risks unresolved | 7 | 7 |
| Medium risks unresolved | 2 | 2 |
| Low risks unresolved | 1 | 1 |
| Failed resource checks | 10 | 10 |
| Unverified resource checks | 10 | 10 |
| Passed resource checks | 0 | 0 |

The guest probe narrowed I-07 with one infrastructure proof. It did not resolve that risk or pass the application HTTP resource check. The evidence register contains 22 checks or acceptance cases, with **4 PASS, 1 FAIL, 16 BLOCKED and 1 UNVERIFIED**. The 87.1-second guest probe did not mount or boot the app. [Check evidence](synthetic-safety-check-results.md) · [Network isolation](network-isolation-report.md) · [Resource requalification](test-environment-isolation.md#checkpoint-3b-resource-requalification)

## Changes and next decision

Added five assessment documents and updated seven existing Phase 2 documents. No runner, test configuration, test code, app source, runtime or production infrastructure changed. Both Composer manifests, lockfiles and installed package inventories retain their prior SHA-256 hashes. PHP 8.3.30 remains installed and Laravel stays at 10.50.3. No app discovery, baseline suite, database connection, real provider request or production operation occurred.

Authorize a narrow pre-bootstrap safety check in `Application/artisan` for test invocations if the direct-command rejection requirement stands. The change requires separate approval because that file is the ordinary CLI entry point. Verify that ordinary authorized commands retain existing behavior and unsafe synthetic invocations are rejected before autoload, using a secret-free fixture. If raw host Artisan is explicitly removed from the qualification scope, resume with a test-only runner and direct PHPUnit guard, documenting that raw host Artisan remains outside the approved workflow. Checkpoint 4 remains held for operational qualification and separate approval.

## Approved Artisan change

After explicit approval, `Application/artisan:4` rejects direct `test` commands and Symfony test abbreviations before Composer or the app can load, including when a testing environment is selected. Ordinary command forms still proceed to autoload. The guard disables the Artisan test wrapper in every environment. A qualified runner can invoke PHPUnit directly after enforcing isolation.

PHP 8.3.30 lint and diff whitespace checks passed. All 26 synthetic invocations on a copy of the entry point passed. Sixteen test forms exited 1 without reaching a stub autoloader. Ten other command forms reached the stub. No application boot, actual test suite, database, queue or provider activity occurred. The entry point is the only tracked code file changed in this follow-up. [Synthetic results](synthetic-safety-check-results.md#artisan-guard-retest)

The tested B05 path is addressed. CP3B.1 still needs a qualified launcher and direct PHPUnit preflight. Zero of 20 app resource checks have operational isolation proof. The current checkpoint is **REMEDIATION REQUIRED**. Reverting the added pre-autoload guard would reopen B05.

## CP3B.1 operational verification

**CP3B.1 blocked. Checkpoint 3 requires remediation.** An actual Windows Sandbox run exercised the pinned PHP binary and the positive and negative fixture paths. Installed PHPUnit 10.5.64 refused the inert test through the project configuration. The same test executed when PHPUnit skipped that configuration. CP3B.2 through CP3B.7 and Checkpoint 4 are held. [Results](synthetic-safety-check-results.md#cp3b1-sandbox-retest)

### Bootstrap order and production preservation

- **Before this work.** `artisan` required `vendor/autoload.php` and `bootstrap/app.php`. Laravel's `Console\Kernel::handle()` bootstrapped service providers before dispatching Collision's test command. `tests/CreatesApplication.php` also checked the database after its kernel bootstrapped.
- **Now.** `Application/artisan` mirrors Symfony's initial global option bind only enough to infer the first command, including the effective separated `--env` value. It checks `test`, case/prefix variants and near matches that Symfony can offer interactively. It requires the test-only preflight before defining `LARAVEL_START` or loading Composer. An absent runner or invalid profile exits nonzero with directions to the runner guide. Missing test support files also fail closed.
- **Ordinary invocation.** The guard reads a copy of `argv`, leaves the actual input untouched and falls through to the original Composer, Laravel, dispatch and termination code for non-test commands. The synthetic autoload and bootstrap sentinels received the original argv for all verified ordinary commands. No ordinary command body was executed during verification. Application providers, business code, dependencies, Composer manifests and locks were outside the change.

### Entry points

| Path | Control and evidence | Residual risk |
|---|---|---|
| Artisan, including explicit PHP path and alternate working directories | The path to the preflight is relative to Artisan and the preflight checks the resolved Application directory and `PHP_BINARY`. An alternate path does not bypass the tested guard. | The guard tracks the installed Symfony CLI grammar. Reverify when global options, aliases or Symfony change. |
| Installed PHPUnit with project XML | `Application/phpunit.xml` selects `tests/Isolation/phpunit-bootstrap.php`. The PHP unit test factory invokes the same preflight before requiring Laravel. Actual PHPUnit rejected the inert test with project XML. | Composer runs before PHPUnit's XML hook. PHPUnit configurations and bootstrap options can bypass this hook. Plain PHPUnit classes have no Laravel factory invocation. |
| Composer and Pest | Both manifests lack a Composer test command. Installed metadata has no Pest package. | External wrappers and alternate PHPUnit configurations remain outside these controls. |
| Custom regression scripts | `RunMultiExchangeTests.ps1` and `RunTradingRegressionGate.php` invoke PHPUnit with the application XML/default configuration. That layer now rejects ordinary host execution before suite code. | Other `scripts/testing` utilities bootstrap Laravel or select their own target directly. Running them is not part of this runner. |
| PHP browser fixture, npm and Playwright | The PHP trading fixture refuses before loading Composer or Laravel. The npm copier target runs a browser script using that fixture. | Standalone browser scripts, including ones selecting `APP_URL`, can start without the fixture. Child PowerShell egress passed in the guest. Chromium, browser drivers and independent clients still lack operational proof. |

### Guest isolation and dependencies

`Run-SafetyChecks.ps1` stages an exact test support allowlist and pinned CLI binaries. `Verify-Sandbox.ps1` verifies the network before starting PHP, checks the pinned executable hash and runs PHP with fresh allowlisted synthetic variables. The gate verifies the local guest marker and selected profile. The marker is the handoff from the launcher. It does not serve as a security boundary against deliberate host-side file tampering.

The actual application, application env, installed package implementations, browser profiles and production resources are outside the guest mappings. Only host metadata establishes the selected Laravel and PHPUnit versions for this run. The guest uses a synthetic vendor autoload and a synthetic application boot marker. A sanitized version-matched full dependency payload and the effective Laravel configuration still require operational proof. The only writable host mapping was the per-run evidence directory. [Reproduction](isolated-test-runner-guide.md)

The guest verified 46 of 46 fixture invocations. PHP 8.3.30 lint, PowerShell parser checks and the Composer manifest, lockfile and installed-version checksums passed. The eight Phase 2 documents record the changes. Release readiness stays **NOT READY FOR UPGRADE**. Counts of unresolved risks and unqualified resources above remain unchanged because the fixture run did not qualify any of the 20 application resources.

### CP3B.1 rollback

Revert the argument guard in `Application/artisan` to the previously approved deny-all test wrapper and retain its pre-autoload position. Remove the newly added `require` from `tests/CreatesApplication.php` and `tests/Browser/TradingFixture.php`. Restore only the previous PHPUnit `bootstrap="vendor/autoload.php"` attribute and preserve existing testing configuration and source edits. Remove the four new files in `Application/tests/Isolation/` after restoring their callers. Keep the evidence and update the checkpoint record. Close only a Sandbox session launched for the run. Cleanup can remove only that run's identified `pslab-safety-*` temporary directory after preserving its evidence.

## CP3B.3 result handoff correction

Windows PowerShell 5.1 added `PSPath`, `PSParentPath`, `PSChildName`, `PSDrive`, `PSProvider` and `ReadCount` to the strings returned by `Get-Content -Tail`. The MariaDB listener evidence included those objects. An isolated reproduction stalled between the markers immediately before and after `ConvertTo-Json`. Reading the same content into plain strings let serialization finish. Earlier guest artifacts were written before that call and remained readable on the host.

`Verify-DatabaseProfiles.ps1` now reads the startup log as plain text and saves an actual PHPUnit exit, JUnit counts and artifact digests. It records a bounded shutdown and profile cleanup outcome independently. `Verify-Application.ps1` snapshots child exit before handling output. `Verify-Sandbox.ps1` adds profile, checkpoint, timestamps and status, then publishes using `ResultReceipt.ps1`. `Run-SafetyChecks.ps1` uses the matching validator before it closes its own Sandbox. `Test-ResultHandoff.ps1` exercises the receipt path without application code or database resources. [Synthetic handoff evidence](synthetic-safety-check-results.md#receipt-handoff-remediation)

To roll back, restore the prior receipt-related launcher and guest script sections together, then remove `ResultReceipt.ps1` and `Test-ResultHandoff.ps1`. Retain the existing evidence directories. That rollback would reopen the MariaDB receipt gate.

## CP3B.4–CP3B.7 changes and rollback

`QueueResources.php`, `ExternalTransports.php`, and `PrivateResources.php` are test-only helpers called from `tests/CreatesApplication.php` and the PHP trading browser fixture. They constrain queue/cache/session, external HTTP and Stripe, and delivery/storage during Laravel bootstrap. The runner adds the fixed guest selections for queue, provider stubs, extended egress and storage with separate receipt checkpoint IDs. The new probes are `QueueBoundaryProbeTest.php`, `ExternalBoundaryProbeTest.php`, `NetworkBoundaryProbeTest.php`, `PrivateResourcesProbeTest.php`, `Verify-QueueResources.ps1`, and `network-stream.php`. The existing `browser-probe.mjs` now exercises a dedicated Chromium worker and queued PHP process in the extended mode.

Roll back later selections by restoring their launcher, staging and guest script sections together, removing the three new factory/router hooks and the corresponding test-only helpers and probes. Revert only the extended portion of the Chromium probe. Preserve the CP3B.1–CP3B.3 qualified paths and existing receipts. Generated staging archives and service resources are scoped to each guest run. Removing later controls requires requalifying those gates before baseline execution.
