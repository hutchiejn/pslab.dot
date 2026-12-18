# Phase 2 readiness report

**25 November 2026 · STAGE B — COMPLETE WITH LIMITATIONS · STAGE C.1 READY FOR APPROVAL**

The revised checkpoint prioritizes code and package compatibility and retains the qualified synthetic isolation infrastructure. Current audit work matched all 167 installed application packages, rechecked 24 application and 14 root advisories, and resolved Laravel 12/13 feasibility graphs after identifying the active Carbon 2-only date dependency. That audit preceded Stage A. The current [Stage A implementation record](security-remediation-report.md#stage-a-implementation) supersedes the dependency status. [Compatibility audit](revised-checkpoint-4-compatibility.md) · [Current gates](remaining-blockers.md#current-compatibility-and-implementation-gates)

Stage A installed Laravel 10.50.5 and nine compatible security updates on PHP 8.3.30. Actual Composer audits report five remaining framework entries and zero critical app entries. Lock, installed platform checks and targeted offline application checks passed. The production release gate remains open. [Stage A results](security-remediation-report.md#stage-a-implementation)

Stage B qualified PHP 8.3.37 for the local CLI, Composer, Nginx FastCGI and offline Sandbox using the Stage A lock. The 11-feature replay and local runtime rollback passed. Existing local background jobs still run PHP 8.3.30. The five framework advisories and release gates remain open. [Stage B record](stage-b-runtime-qualification.md)

## Initial CP3B.1 assessment

The CP3B.1 Windows Sandbox probe passed with networking disabled, local loopback available and no default route in a child process. The required direct Artisan safeguard is the blocker. The ordinary CLI loads and boots Laravel before Collision starts PHPUnit, so a PHPUnit or test-setup guard arrives too late. Protecting that entry point requires separate scope approval. No test runner or app controls were installed. Both DB profiles and all 20 application resource gates remain unqualified. Checkpoint 4 is held.

- [Implementation report](isolation-implementation-report.md)
- [Runner guide](isolated-test-runner-guide.md)
- [DB profiles](database-profile-guide.md)
- [Network evidence](network-isolation-report.md)
- [Synthetic check results](synthetic-safety-check-results.md)

## Checkpoint 3 assessment record

Static assessment found **8 Critical, 7 High, 2 Medium and 1 Low** isolation risks. Of 20 resource gates, **10 Fail, 10 are Unverified, and 0 are operationally verified as isolated**. PHPUnit selects some safe defaults and individual tests use fakes. The DB guard runs after providers can query the configured DB. Named DB queues, scheduler locks, independent clients, ordinary environment values and direct file paths remain outside the verified boundary.

Proposed remediation uses a sealed test runner, exact database checks before provider registration, disposable SQLite and MariaDB profiles, and fake clients backed by network restrictions. The read-only assessment is complete. Implementation and reviewed synthetic safety probes require explicit approval. Checkpoint 4 stays held until operational qualification and separate approval.

- [Test resource matrix](test-environment-isolation.md)
- [Test infrastructure inventory](test-infrastructure-inventory.md)
- [Database isolation](database-isolation-report.md)
- [External service isolation](external-service-isolation.md)
- [Queue, cache and Redis](queue-cache-redis-isolation.md)
- [Isolation risk register](test-isolation-risk-register.md)
- [Remediation plan](test-isolation-remediation-plan.md)
- [Verification checklist](isolation-verification-checklist.md)

## Checkpoint 2 record

The application audit remains at **24 entries across 10 packages** (22 production, two development-only). Composer classifies them as one critical, seven high, five medium, two low and nine unknown. The independent root audit remains at 14 entries across six packages. Locked and installed results agree. The app's current critical TokenGuard finding has a verified Laravel 10 fix starting at 10.50.4; the branch's current 10.50.5 patch inherits it. The inspected app uses session guards and Sanctum, so the affected TokenGuard path was not found. Production guard and route configurations remain unverified.

The app candidate dry run reduced findings from 24 to five, all on Laravel. The default email validation issue remains reachable and has no verified Laravel 10 fix. The separate root candidate reduced 14 to zero in simulation; root consumer ownership and PHP requirements remain open. Both simulations preserved manifests and locks and installed nothing. The next gated work is test isolation before full baseline execution and any separately approved remediation.

- [Security advisory matrix](security-advisory-matrix.md)
- [Application exposure analysis](security-exposure-analysis.md)
- [Dependency and solver evidence](dependency-blocker-analysis.md)
- [Security remediation report](security-remediation-report.md)
- [Framework upgrade strategy](framework-upgrade-strategy.md)

## Checkpoint 1 record

The local application still runs PHP **8.3.30** with Laravel **10.50.3**. Its installed dependencies match its lockfile and pass Composer's actual-platform check. The root Composer project has a separate 77-package graph. It fails on PHP 8.3.30 and the same five locked constraints reject the proposed PHP 8.3.37 patch. The current web and Artisan entry points explicitly load the application dependency tree.

The root graph is a **separate, overlapping Composer installation with no identified in-repository runtime consumer**. Git history establishes that it predates the local Telescope addition. External deployment or developer tooling could still consume it. Use `Application/` as the explicit working directory for the application's Composer commands, preserve the root project pending consumer confirmation, and make any root graph change an independent approval decision. If the root graph needs to support PHP 8.3, qualification must cover five locked Symfony packages. [Root Composer investigation](root-composer-investigation.md)

| Measure | Phase 1 | Checkpoint 1 |
|---|---|---|
| Main application PHP and Laravel | 8.3.30 / 10.50.3 | Reconfirmed. |
| Application PHP floor | 8.1 incompatible with lock | Confirmed a stronger result. The production-only platform check also fails on 8.2 because ZipStream requires 64-bit PHP ^8.3. |
| Root Composer | Actual PHP 8.3 check reported Symfony Clock | Confirmed both installed and locked checks; the complete dependency constraint probe found five blockers. |
| Application security advisories | 24 across 10 packages, including one critical | Historical numbers only. Refresh, reachability review, and remediation assessment belong to Checkpoint 2. |
| Selected baseline | 113 passed, 0 failures, 311 assertions on each runtime; 0 PHP 8.3 and 1 PHP 8.4 deprecations | Historical results only. PHPUnit 10.5.64 and the test configuration were revalidated. No new suite result. |
| Full baseline, regression coverage and rollback | Open | Open and tracked. |
| Source, packages, tests and infrastructure changed | Phase 1 documents | Only Checkpoint 1 documentation was added. |

PHP published **8.3.37** and **8.5.13** as security releases on 19 November. Laravel 10's regular security window ended on 4 February 2025, and its official PHP range ends at 8.3. Laravel 13 lists PHP 8.3–8.5. This supports retaining the Phase 1 plan of a qualified PHP 8.3 patch bridge, followed by a framework migration and, later, PHP 8.5 qualification. Neither candidate executable was found in the inspected local runtime inventory. [PHP release archive](https://www.php.net/archive/2026.php) · [PHP support lifecycle](https://www.php.net/supported-versions.php) · [Laravel support policy](https://laravel.com/framework/docs/13.x/releases#support-policy)

Checkpoint 1 closes the local repository and Composer boundary investigation. Root consumer confirmation, dependency risk, complete test isolation and baseline, production runtime parity, and rollback remain release gates. Readiness for an isolated upgrade and readiness for deployment both remain unqualified. [Environment evidence](environment-revalidation.md) · [Remaining blockers](remaining-blockers.md) · [Checkpoint progress](checkpoint-progress.md)
