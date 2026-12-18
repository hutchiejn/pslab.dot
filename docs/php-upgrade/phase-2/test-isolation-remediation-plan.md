# Test isolation remediation plan

**Approval required before implementation.** Scope is test configuration, a bounded runner, pre-boot assertions and required test-only fixture changes. No business logic change is proposed. The fastest safe result is a sealed SQLite runner plus narrowly scoped fakes for ordinary lanes. Production-family DB and any Redis/browser profiles remain separately verified.

## CP3B implementation gate

Test-only changes were authorized. The offline guest preflight passed. CP3B.1 cannot satisfy the direct Artisan rejection check within test-only files. The ordinary CLI loads/boots the app before the test command launches PHPUnit. Separate approval is required for a narrowly scoped early guard in `Application/artisan`, or for a change to the direct Artisan acceptance scope. The earlier proposal otherwise remains unchanged. [Gate evidence](isolation-implementation-report.md)

## Test configuration

| IDs | Affected files | Current behavior → proposed behavior | Verification / rollback |
|---|---|---|---|
| I-01, I-03, I-10, I-14 | `Application/phpunit.xml` and test-only environment template if needed | Array defaults and commented DB overrides → explicit testing, SQLite memory default, synthetic key and app URL, array mail/session/cache, controlled queue and failed jobs, null broadcast and stderr/scratch logs. Do not use ordinary `.env` values. Dedicated MariaDB profile supplied explicitly by the launcher. | Verify actual Laravel config and direct environment agreement. Revert only the approved test configuration commit if needed. Never run using an older unqualified profile. |
| I-08, I-09, I-16 | Test launcher settings and named connection configuration for each run | Defaults do not control named DB queues, paths or optional Redis/cache → explicitly configure all necessary test connections/stores and reject unapproved ones; build with empty cache paths, allowlist env vars and pin PHP 8.3.30. | Validate effective state for worker/browser child processes. Revert the launcher profile and discard the specific run directory. |

## Test infrastructure

| IDs | Affected files / resources | Current behavior → proposed behavior | Verification / rollback |
|---|---|---|---|
| I-05–I-08, I-11, I-13–I-16 | A test-only launcher under `Application/scripts/testing/`, private runner and scratch directory | Ordinary workspace can see existing config/files/loopback → isolated process tree or offline/egress-restricted VM/container with workspace copy or controlled read-only mounts, no host service sockets, only synthetic files, no inherited DB/HTTP/cloud/provider credentials. Included child processes inherit the same boundary. | Passive connection audit and synthetic canaries for HTTP SDK/stream/cURL/child/browser traffic. Stop the isolated runner and discard only its verified owned directory/resources. |
| I-03, I-04, I-08, I-09, I-15 | Private database profile and synthetic test fixtures | Shared host MariaDB exists with unverified grants → separate disposable MariaDB instance/socket as required, random run schema, explicit grants. Redis only for dedicated Redis tests. | Verify server/schema/account identity and bounded grants before approved schema setup. Use approved cleanup within the private owner boundary. |
| I-11, I-13, I-18 | Browser fixture scripts and per-run destinations | Some scripts can accept wider targets, some output storage resolves from app → approved fixture origin in sealed browser profile, scratch root/compiled views/session uploads/exports, local artifacts and synthetic browser state. | Assert URLs and resolved paths, including symlinks/junctions, and verify all touched paths stay in the test copy. Preserve reports before dismantling scratch. |

## New test-only safeguards

| IDs | Affected files | Current behavior → proposed behavior | Verification / rollback |
|---|---|---|---|
| I-01–I-03, I-16, I-17 | `Application/tests/CreatesApplication.php` and launcher; a minimal PHPUnit bootstrap only if raw invocation needs the same check | Existing guard checks selected database after boot → reject unapproved launch inputs before Composer/test bootstrap where possible, reject cached/unsafe paths and run exact effective config assertions after LoadConfiguration and before RegisterProviders. Keep the existing refusal semantics until replacement proof. Cover `DATABASE_URL`, named DB connections, URL parsing and driver/socket identity. | Synthetic rejected cases for unsafe env, cache, DB URL and DB targets; demonstrate zero connections/provider boot before refusal via instrumentation. Restore previous test helper only with a qualified runner retained. |
| I-05–I-10, I-12 | Existing exchange/Stripe/notification/test helpers and only affected test classes | Fakes vary per class → ensure mock transport is installed before any relevant client is resolved. Add a fail-closed Laravel HTTP default, independent Guzzle/SDK fakes and bounded fixtures, with runner network enforcement as backstop. Keep actual handler tests with fakes rather than globally skipping behavior. | In-sandbox positive fake responses plus negative unexpected transport assertions. Restore scoped helper/test patches via versioned revert and rerun safety checks. |
| I-03, I-09, I-11, I-15 | `tests/Concerns/`, fixture and manual reset paths if evidence requires a change | Some concerns reconfigure DB or flush cache → route them through the chosen verified allocation and assert the target before every destructive reset or named-store flush. Never repeatedly use shared local caches. | Synthetic cleanup and DB/Redis isolation proofs; revert fixture changes in isolation only. |

**Complexity:** low for XML/defaults and evidence output, moderate for the runner and pre-provider guard, and moderate to high for DB/worker/browser parity and test-specific transport coverage. Default PHP test preparation can start with SQLite and existing helpers. The SQL parity lane is required before qualifying financially sensitive migrations or concurrency behavior. The runner must provide independently verifiable protections before any suite selection or runtime discovery. Proven fixture and client gaps determine exact edits.

## Application code

None proposed. Use existing transport/dependency seams and test-only provider/callback wiring. If a real client cannot be replaced through existing seams, document the precise gap and request separate approval for a minimal testability change. Keep runtime, billing, trading and production route behavior unchanged.

After implementation approval, review the precise changes and [verify isolation](isolation-verification-checklist.md) using synthetic resources. Full baseline remains a subsequent explicitly approved checkpoint.
