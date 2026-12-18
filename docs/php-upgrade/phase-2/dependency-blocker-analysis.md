# Dependency blocker analysis

## Verification method

Composer 2.8.9 ran `audit --locked`, `audit --locked --no-dev`, the installed audit, `show --direct`, `outdated --direct`, and installed/locked platform checks for both projects. Application commands used `Application/` with PHP 8.3.30. Root used compatible PHP 8.4.21. Plugins, scripts and persistent Composer caching were disabled. All six audit commands exited 1 due to findings. Both graphs passed platform checks on the chosen runtime. Locked and installed package versions match exactly. Direct outdated diagnostics returned 22 application entries and two root entries.

`composer why --locked` covered every vulnerable package. Named partial-resolution simulations used temporary manifest and lock copies with `--dry-run --no-install --minimal-changes`, leaving platform requirements and advisory checking in force. Both copied file hashes remained identical and no vendor directory was created. Targeted candidate feasibility is evidence from the solver. It does not establish runtime behavior. [Composer CLI](https://getcomposer.org/doc/03-cli.md)

## Application

| Package | Dependency edge | Current → simulated | Version and platform gate |
|---|---|---|---|
| Laravel Framework | Direct ^10.10 | 10.50.3 → 10.50.5 | 10.50.4 is the critical-fix floor. Both patch releases require PHP ^8.1. The complete app lock needs PHP 8.3+ x64. |
| CommonMark | Laravel ^2.2.1 | 2.10.0 → 2.10.2 | 2.10.2 fixes both notices. PHP ^7.4 or ^8.0. |
| PhpSpreadsheet | Direct ^5.4 | 5.9.0 → 5.10.0 | 5.10.0 covers all four notices, PHP ^8.2 plus workbook extensions. |
| phpseclib | Socialite ^3.0 | 3.0.56 → 3.0.58 | 3.0.57 fixes X25519 and 3.0.58 bounds password derivation. PHP >=5.6.1. Socialite currently excludes 4.x. |
| Symfony Filesystem | AWS SDK accepts ^7.1 among its supported branches | 7.4.17 → 7.4.23 | PHP >=8.2. |
| Symfony HttpFoundation | Laravel ^6.4, HttpKernel and CORS | 6.4.44 → 6.4.50 | PHP >=8.1. 6.4.46 covers the earlier header parser issue and 6.4.50 covers the others. |
| Symfony HttpKernel | Laravel ^6.2 | 6.4.44 → 6.4.50 | PHP >=8.1. |
| Symfony MIME | Laravel ^6.2 and Symfony Mailer ^6.2 or ^7 | 6.4.44 → 6.4.49 | PHP >=8.1. Use the publisher's corrected fix for CVE-2026-45070. |
| Symfony Routing | Laravel ^6.2 | 6.4.44 → 6.4.50 | PHP >=8.1. |
| Symfony YAML | Dev Laravel Sail permits ^6, ^7 or ^8 | 7.4.17 → 7.4.23 | PHP >=8.2. 7.4.18 covers the earlier recursion issue and 7.4.23 covers both. |

**Application solver exit 0**, ten updates, zero additions/removals, and **five remaining security advisories on one package**, Laravel. The current ranges identify the five as the framework's non-TokenGuard entries. No new lock or dependency set was installed. Verify proposed integration behavior via the [remediation report](security-remediation-report.md).

## Independent root project

| Package | Root dependency edge | Current → simulated |
|---|---|---|
| Laravel Framework | Telescope supports Laravel 8.37 through 13; Sluggable ^12 needs the Illuminate 12 components supplied by the framework | 12.67.0 → 12.74.0 |
| CommonMark | Laravel ^2.8.1 | 2.10.0 → 2.10.2 |
| Symfony HttpFoundation | Laravel ^7.2 and HttpKernel ^7.4 or ^8 | 7.4.17 → 7.4.23 |
| Symfony HttpKernel | Laravel ^7.2 | 7.4.17 → 7.4.23 |
| Symfony MIME | Laravel ^7.2 and Mailer ^7.2 or ^8 | 7.4.17 → 7.4.22 |
| Symfony Routing | Laravel ^7.2 | 7.4.17 → 7.4.23 |

**Root solver exit 0**, six updates, zero additions/removals, and **zero reported security advisories** for the candidate graph. Laravel 12 requires PHP ^8.2 and selected Symfony 7.4 patches require PHP >=8.2. The separate five unchanged Symfony 8.1 packages retain root's PHP >=8.4.1 floor. Retain the root lock pending consumer confirmation. [Root investigation](root-composer-investigation.md)

## Laravel major blockers

The first remote probes timed out; retried `composer prohibits laravel/framework TARGET --locked` completed for 12.74.0 and 13.44.1. Both are blocked by the application's Laravel ^10.10 requirement and by current Sluggable 10, Sanctum 3, Mollie 2, Sitemap 7, Collision 7, and related packages. Laravel 13 additionally conflicts with locked Tinker 2, Localization, Google2FA, SocialiteProviders Manager, Debugbar and Ignition constraints. Prompts/Termwind, Carbon 3, Symfony branch changes and Laravel 13 Brick Math require coordinated planning. No Laravel major was resolved or installed. [Framework upgrade strategy](framework-upgrade-strategy.md)

