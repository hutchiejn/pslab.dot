# Checkpoint 4 application baseline

The user subsequently redirected Checkpoint 4 to [source and package compatibility](revised-checkpoint-4-compatibility.md). This report preserves the earlier baseline inventory and its limitations for future use.

**25 November 2026 · CHECKPOINT 4 — BLOCKED · NOT READY FOR UPGRADE**

Checkpoint 4 execution was authorized. The established Windows Sandbox launcher only runs fixed Checkpoint 3 safety probes. It exposes no qualifying command for project test discovery, application PHPUnit batches or browser regressions. The scope requires an existing supported invocation and asks for a proposal if test infrastructure needs correction. No application tests were started.

## Preflight

- The workspace was on `main` at `fdb9beed6e78c0254c71739712946a492eda4ba4` with 257 modified, eight deleted and 8,420 untracked entries before documentation. The working copy was preserved.
- The pinned x64 PHP executable reported 8.3.30. Installed metadata reported Laravel 10.50.3 and PHPUnit 10.5.64. All 167 application package versions matched the application lock. The Artisan, Composer manifest, lockfile and installed-inventory hashes matched the prior checkpoint.
- Compared archive member fingerprints with the current workspace. 16,302 archived application source, test and vendor files match, and every currently inventoried PHP test file is in the qualified manifest. The only difference among 16,303 compared members is the documented second active-session check in the launcher. Two seeders already had approved guest-only sanitization and were excluded from the byte comparison. A new baseline payload still needs its runtime preflight in the guest. [Preflight fingerprints](evidence/checkpoint-4/preflight.json)
- The historical MariaDB receipt was revalidated against its four artifacts. It records one synthetic test, nine assertions and exit 0. This is Checkpoint 3 evidence for the guest boundary and receipt contract. The current launcher review also confirmed the existing SQLite, queue/cache, network and local delivery selections are synthetic only. [Historical receipt](evidence/checkpoint-4/checkpoint-3-reference/result.json)

## Results and limits

| Measure | Result |
|---|---:|
| Statically discovered application PHP test methods | 2,480 |
| PHPUnit runtime-expanded unique cases | Unverified |
| Separate browser-directory JavaScript scripts | 12 |
| Application tests executed, unique or repeated | 0 |
| Application passes, failures, errors, skips, incomplete and risky | 0 observed in this checkpoint |
| Application assertions | 0 |
| Application runtime warnings, deprecations and performance | Unmeasured |

The 2,480 source methods include 2,457 in the default PHPUnit configuration, 16 Dusk methods without their installed runner and seven separately invoked performance methods. This count is not a dataset-expanded test total. The [inventory](baseline-test-inventory.md) explains source profiles and the [execution matrix](baseline-execution-matrix.md) reconciles the holds. Historical Checkpoint 1–3 results were kept separate from Checkpoint 4 counts.

The original 19 Phase 1 classes still contain 112 test methods. One `ExchangeOrderRulesServiceTest` method specifies two `coarseLotOrders` datasets, reconciling the source manifest to the prior 113 cases. The previous 311 assertions stand as historical evidence. No comparable Checkpoint 4 result exists.

This checkpoint added documentation and a static evidence inventory only. Package and source fingerprints matched the qualified inputs subject to the launcher change noted above. No tracked application/test source was changed, removed or executed. The historical receipt is labeled in its own evidence directory and cannot validate a CP4 run. No production or external financial operations occurred.

## Smallest required infrastructure correction

Add a fixed, reviewed baseline selection to the existing Sandbox launcher and receipt validator. Reuse the current stage, guest safety preflight and read-only input mapping. First run guest PHPUnit discovery against the existing XML, then consume an explicit reviewed per-profile batch manifest. Validate native exit, JUnit, test events and artifact hashes before disposing of each guest. Preserve the actual test outputs, including ordinary failures, and stop immediately on isolation failure. Keep guest browser and external integration paths subject to their existing prerequisites. No application or test assertion change is needed to add the selection.

[Failure register](baseline-failure-register.md) · [Functionality coverage](functionality-test-coverage-matrix.md) · [Browser assessment](browser-baseline-report.md)
