# Security remediation report

## Stage A implementation

**25 November 2026 · STAGE A — COMPLETE WITH LIMITATIONS · Stage B ready for approval**

The starting commit was `fdb9beed6e78c0254c71739712946a492eda4ba4`. The worktree already contained 257 modified and eight deleted tracked files, plus untracked work. The exact status, prior dependency manifests and installed-version lists were saved before the update. [Measured dependency results](evidence/stage-a/dependency-results.json)

| Component | Before | After |
|---|---|---|
| PHP | 8.3.30 x64 | 8.3.30 x64 |
| Laravel | 10.50.3 | 10.50.5 |
| Application packages | 167 | 167 |
| Application advisory entries | 24 | 5 |
| Critical application entries | 1 | 0 |

Each batch used an exact, named partial Composer update after a matching dry run. Existing manifest constraints accepted every candidate. `Application/composer.json` and the independent root Composer files and installed metadata retained their original hashes. The only application dependency input changed was `Application/composer.lock`. All installed versions and source references match that lock. Both actual PHP checks passed all 25 requirements. Optimized autoload generation succeeded. Composer validation retained the existing Intervention Image exact-constraint warning. Composer hooks were skipped on the host so package discovery and asset publishing could not boot the ordinary application.

### Package changes and verification

| Batch and application package | Before → after | Application impact and verification | Resolved entries |
|---|---|---|---|
| 01 · Laravel Framework, direct | 10.50.3 → 10.50.5 | The official comparison covers the TokenGuard backport, Cloud exception reporting and scheduled-output integration. Local `config/auth.php`, `LoginController`, admin guard and the Sanctum route use session or Sanctum dispatch. Synthetic web/admin separation and normal string-token authentication passed while composer audit cleared the critical entry. [Laravel tag comparison](https://github.com/laravel/framework/compare/v10.50.3...v10.50.5) · [TokenGuard advisory](https://github.com/advisories/GHSA-f9x3-7vq9-cph6) | CP2-01 |
| 02 · PhpSpreadsheet, direct | 5.9.0 → 5.10.0 | `ExcelFileParserService::parse`, `ScriptMetricsUpdater`, `TradeAnalyzerService` and `TradingViewBotHistoryImportService` use the readers. Existing CSV test passed with three assertions. A local XLSX fixture preserved trade worksheet selection, exact P&L and timestamp. [PhpSpreadsheet release](https://github.com/PHPOffice/PhpSpreadsheet/releases/tag/5.10.0) | CP2-10–13 |
| 03 · Symfony HttpFoundation, transitive | 6.4.44 → 6.4.50 | `TrustProxies`, Laravel requests, webhook middleware, session cookies and streamed storage responses. Local request host, path and cookie smoke checks passed. | CP2-17–20 |
| 03 · Symfony HttpKernel, transitive | 6.4.44 → 6.4.50 | Laravel HTTP middleware and request lifecycle. Tested standard request, signed URL and routing behavior at the component boundary. | CP2-22 |
| 03 · Symfony Routing, transitive | 6.4.44 → 6.4.50 | App web, admin, API and webhook dispatch. A host-scoped route matched by host and method in the local smoke check. | CP2-24 |
| 03 · Symfony MIME, transitive | 6.4.44 → 6.4.49 | Mail and contact headers, Reply-To and attachments. In-memory compilation preserved the synthetic address and attachment filename. | CP2-23 |
| 03 · Symfony Filesystem, transitive | 7.4.17 → 7.4.23 | AWS SDK and support file operations. Temporary file creation, write, read and cleanup passed with no remote disk use. [Symfony 6.4.50 release](https://symfony.com/blog/symfony-6-4-50-released) · [Symfony 7.4.23 release](https://symfony.com/blog/symfony-7-4-23-released) | CP2-16 |
| 04 · CommonMark, transitive | 2.10.0 → 2.10.2 | Laravel Markdown mail/rendering path. A local table and strong-emphasis rendering check passed. [CommonMark release](https://github.com/thephpleague/commonmark/releases/tag/2.10.2) | CP2-08–09 |
| 04 · phpseclib, transitive | 3.0.56 → 3.0.58 | Socialite signing dependency behind `OAuthController::handleProviderCallback` and provider registration. Local RSA sign/verify passed. Provider callback exchanges remain unverified. [phpseclib release](https://github.com/phpseclib/phpseclib/releases/tag/3.0.58) | CP2-14–15 |
| 04 · Symfony YAML, dev transitive | 7.4.17 → 7.4.23 | Laravel Sail tooling. A normal trusted YAML document round-tripped in memory. | CP2-25–26 |

No production application method required a compatibility correction. The source fingerprints from the prior audit all matched. Two test-only files required their expected framework version to change to 10.50.5. The first Sandbox run booted the installed framework and failed on the stale fixture literal. The update in `Run-SafetyChecks.ps1` changes the installed-framework assertion. The update in `BoundaryProbeTest::test_guest_boots_the_actual_harness_with_the_synthetic_profile` changes the booted-version assertion. Both files passed syntax checks. The temporary fixed selection initially reached the installer redirect in the clean guest. The retry set `VR_COMPLETE=true` only in the selected guest test processes after verifying the existing offline boundary. It passed all 46 sentinel and 14 application check groups, including boot and transport doubles for Stripe, Telegram and all five exchange adapters. The selected feature tests passed with 8 TradingView import tests and 65 assertions, one TradingView request and dispatch test with 12 assertions, and 2 Stripe checkout and plan-change tests with 7 assertions. The tested archive fingerprints match the application dependency lock and installed metadata. Live providers, complete subscription lifecycle, the full suite, and production topology remain unverified. [Sandbox evidence](evidence/stage-a/sandbox-results.json)

### Security reconciliation and remaining gates

Installed, locked and production-only audits agreed on **five** Laravel entries. The batches reduced entries **24 → 23 → 19 → 11 → 5**. Composer reported zero newly introduced advisories and zero remaining critical advisories. All 19 resolved entries and the five open ones are listed by ID in the [advisory reconciliation](evidence/stage-a/advisory-reconciliation.tsv).

All five remaining entries require a supported Laravel migration. Two entries represent the same reachable email validation issue. The others concern framework concurrency output, development error rendering, and signed URL behavior. Their affected paths and planned mitigations remain in the prior assessment. The app remains unsuitable for production promotion while the security and runtime release gates are open. Root advisories are out of Stage A scope. [Exposure analysis](security-exposure-analysis.md#framework-other-findings) · [Email validation advisory](https://github.com/advisories/GHSA-5vg9-5847-vvmq)

- **Stage B** starts with actual PHP 8.3.37 x64 and the fixed Stage A lock. Verify its CLI/web and worker/scheduler profiles, extensions and TLS.
- **Stage C** qualifies Laravel 11, 12 and 13 independently. Sanctum migration, replacement of the Carbon 2-only date integration, preservation of date semantics, and Mollie call-site compatibility remain open.
- **Stage D** qualifies the Laravel 13 artifact on real PHP 8.5.13 with extension and SAPI parity. Symfony major changes require their own decision. [Prioritized implementation plan](revised-checkpoint-4-compatibility.md#prioritized-implementation-and-rollback)

### Stage A local rollback

The batch snapshots and raw audit reports are under `%LOCALAPPDATA%\Codex\pslab-stage-a-20261125`. Each numbered directory keeps the exact manifest, lock and installed-package inventory for that stage. `00-before` also contains the original isolation fixtures, PHP identification and bootstrap PHP cache copies. The Composer install recreated generated autoload files after each batch. A restore dry run from the original lock selected all 167 baseline packages on PHP 8.3.30.

1. Choose the snapshot immediately before the batch being reverted. Use `00-before` only for a full Stage A rollback. Preserve any later user changes to the manifest, lock and fixtures before replacing those files.
2. Restore the selected `composer.json` and `composer.lock` to the application directory. From that directory run Composer 2.8.9 with the same PHP 8.3.30 executable using `--no-plugins --no-scripts install --prefer-dist`. Verify package versions and source references against the snapshot `installed.json`, then run Composer validation, platform checks and the audit.
3. For a rollback to Laravel 10.50.3, restore only the two saved fixture version literals. The original host bootstrap cache PHP files were preserved because the update skipped the Composer application hooks. If generated package/service caches have since been rebuilt for a different artifact, restore the matching copies or regenerate them through the established isolated process. Preserve any unrelated cache or configuration work.
4. Re-run the targeted verification with the selected artifact. A rollback to 10.50.3 restores the critical advisory and requires explicit exposure review before any release. Production topology and rollback rehearsal remain separate release gates.

## Checkpoint 2 assessment record

**Prepare a time-bounded Laravel 10 patch bridge and accelerate qualification of Laravel 13.** Laravel 10.50.4 fixes the critical TokenGuard issue, and 10.50.5 inherits the fix. The reviewed GitHub advisory lists minimum fixes **10.50.4, 11.56.1, 12.68.0 and 13.27.0**. The original Laravel repository advisory omits the 10/11 backports and lists a later 13.x version. The reviewed record, Packagist and the release comparisons establish the backport and earlier 13.x fix. Laravel 10 regular security support remains ended. [Reviewed advisory](https://github.com/advisories/GHSA-f9x3-7vq9-cph6) · [Repository advisory](https://github.com/laravel/framework/security/advisories/GHSA-f9x3-7vq9-cph6) · [10.50.4 comparison](https://github.com/laravel/framework/compare/v10.50.3...v10.50.4) · [10.50.5 release](https://github.com/laravel/framework/releases/tag/v10.50.5)

- **Application.** The within-major simulation reduces 24 entries to five. The 19 addressable entries comprise 15 patch-sized fixes (A) and four addressed by the same PhpSpreadsheet minor release (B). The residual five framework entries are four underlying issues (D) because the email advisory is duplicated. No application advisory reviewed requires raising PHP above 8.3 or replacing a dependency to obtain its fixed branch. PHP 8.3.37 is a separate PHP security release qualification.
- **Residual priority.** The default mail validation rule is reachable, including contact Reply-To when SMTP is enabled. It lacks a verified Laravel 10 backport. The other three framework issues match broad ranges while their specific implementations were not found locally. Keep all notices open until resolved or formally dispositioned. [Exposure analysis](security-exposure-analysis.md)
- **Root project.** The independent root simulation addresses its 14 entries within the current framework major. Root still requires its own compatible runtime. Confirm consumer and release ownership before changing it. [Solver results](dependency-blocker-analysis.md)

## Proposed batches

| Future implementation gate | Minimum and recommended qualification version | Impact and tests | Rollback and risk |
|---|---|---|---|
| Framework security bridge after an isolated baseline | 10.50.4 minimum; qualify **10.50.5** | Web/admin session separation, Sanctum authorization, signed tools and email routes, webhook validation, framework boot and caches. | High. Preserve matching lock/vendor and release. Approve containment before reopening an earlier affected artifact. |
| Workbook parsing | **5.10.0** minimum and dry-run candidate | Analyze/upload/import, reader selection, corrupt and bounded inputs, no external fetch, exact existing P&L and real/imported projection. | High. Preserve previous artifact. Use approved restricted ingress if a rollback reintroduces parser exposure. |
| HTTP, routing, mail and file components | Foundation, Kernel and Routing **6.4.50**, MIME **6.4.49**, Filesystem **7.4.23** | Cached routing and access, trusted proxy/canonical origin, request headers, signed URLs, mail attachment formatting, storage and protected file paths. | High. Restore a matched vendor/lock, and verify edge rules, worker restart and framework caches. |
| Smaller compatible packages | CommonMark **2.10.2**, phpseclib **3.0.58**, dev YAML **7.4.23** | Mail Markdown, OAuth and signature paths, trusted YAML tooling, separation of production and dev artifact. | Medium. Restore exact previous dependency artifact with its lock. |
| Supported framework cutover | **12.71.0** or **13.40.0** floor for listed framework issues. Prefer **13.44.1**; **12.74.0** is a short bridge only if approved. | Coordinate dependency graph, PHP and framework changes. Verify all auth, address validation, billing, order/accounting, webhook, queue and scheduler invariants. | Critical. Maintain previous app/runtime artifacts, operational reconciliation and tested restore procedure. |
| Independent root remediation if required | Laravel **12.71.0** floor for its framework matches; six-package tested candidate uses **12.74.0** | Verify actual consumer scope, own auth/proxy/staging and PHP >=8.4.1. | Conditional. Keep root and app release artifacts and checks independent. |

Recheck current release and advisory feeds immediately before selecting candidate versions. Verify platform, audit and tests for each separately approved package batch. [Dependency and solver evidence](dependency-blocker-analysis.md) · [Phase 1 rollback plan](../upgrade-roadmap.md#backup-release-and-rollback)

## Temporary controls for evaluation

- Verify effective production guard and route configuration. If a confirmed consumer uses TokenGuard, consider restricting that entry point until the patch is qualified, subject to owner approval and integration impact.
- Verify debug is off and trusted proxy and canonical-host controls are explicit. Compare path normalization across web edge and PHP.
- Evaluate a narrow validated-address control at identified mail ingress if a framework migration will be delayed. Preserve valid addresses and intended signup, profile and contact behavior. Use an isolated mail transport for validation.
- Keep external workbook images disabled. Evaluate controlled egress and resource limits during preparation. If an operational exception is needed, assess the impact of an approved temporary upload restriction on analyzer and admin workflows.

These are conditional category G controls. No infrastructure or business logic changes were applied. The remaining categories C, E and F are not required for the documented application fixes. Deferred reachability or ownership evidence remains category H.

