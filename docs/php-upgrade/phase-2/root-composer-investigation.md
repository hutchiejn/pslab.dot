# Root Composer investigation

## Finding R-03

**Confirmed high severity for root-based installs on PHP 8.3. The checked-in app's entry points use a different dependency tree.** The root project's current purpose cannot be established beyond its manifest and history. The best-supported classification is an overlapping Composer installation with no consumer identified in the local source, not evidence that it can safely be removed.

## Provenance and use

- The root manifest and lock appear in the January 26, 2026 initial commit (`4c05ffc00cd`). At current HEAD the root manifest requires Sluggable `^12.0` alone. That committed lock contains 28 packages, Illuminate 12.46 components and Symfony Clock 7.4.0 (`php >=8.2`).
- The working root manifest adds Telescope `^5.22` under `require`. The working lock has 77 packages, including Laravel Framework 12.67.0, Carbon 3.13.2 and Symfony 8.1 components. The root manifest has no app PSR-4 mapping, scripts, local tool command or platform pin. Its `vendor` directory and package metadata exist. The package is a regular root requirement and cannot be classified as development-only from Composer metadata.
- Repository root `index.php:34,47` points at `Application/vendor/autoload.php` and `Application/bootstrap/app.php`. `Application/public/index.php:34,47`, `Application/artisan:18,20` and the test bootstrap point at the same app tree. The documented Composer install runs from `Application/` (`AGENTS.md:730–734)). Source searches found no app bootstrap or project tooling using the root vendor dir. Active production deploy scripts and any external automation consumption remain unverified.
- The application already has Sluggable 10.0.0 in its production graph, used by content models/controllers, and Telescope 5.22.1 in its dev graph. Telescope auto-discovery is disabled in the application manifest. The application's provider registers it conditionally for local execution when the class is available. Those actual features have their dependencies through the app tree.

## Why PHP 8.3 fails

`check-platform-reqs` reports Symfony Clock for both the installed and locked root graph. The fuller `prohibits php 8.3.30 --locked` and `prohibits php 8.3.37 --locked` checks enumerate **five** packages that require PHP **8.4.1 or later**.

| Root locked package | Version | A dependency edge in the current lock |
|---|---|---|
| `symfony/clock` | 8.1.0 | Carbon 3.13.2 permits Symfony Clock ^6.3.12, ^7 or ^8. Laravel 12.67.0 requires Carbon ^3.8.4. |
| `symfony/css-selector` | 8.1.5 | CSS-to-inline-styles 2.4.0 permits Symfony 5.4 through 8, including 7 and 8. |
| `symfony/event-dispatcher` | 8.1.5 | Symfony HTTP Kernel 7.4.17 and Mailer 7.4.17 allow both a compatible 7-series and the 8-series. |
| `symfony/string` | 8.1.2 | Symfony Console 7.4.17 allows ^7.2 or ^8.0. |
| `symfony/translation` | 8.1.5 | Carbon permits ^7 or ^8 among other branches. |

The graph records dependency versions selected in addition to Laravel 12's own PHP constraint of `^8.2`. Both root platform gates pass on the installed PHP 8.4.21 interpreter and both app gates pass on PHP 8.3.30. A change to Clock alone would leave four blockers. The Git comparison establishes which changes accompany the issue. It cannot determine who ran the original resolution or which PHP binary they used.

## Proposed corrective action

1. Make `Application/` and its locked PHP/runtime explicit in future application build, test and deployment commands. The only affected inputs would be any scripts or operator documentation that currently run Composer from the root. Verify these consumers before changing them. The first qualification gate is the app's installed and locked platform checks followed by isolated regressions.
2. Inspect the release pipeline and external automation records for root Composer use. Until then, retain the existing manifest, lock and installation. If a consumer exists and is permitted to use a newer PHP runtime, give it an explicit, separately managed runtime and document its build and security checks.
3. If a confirmed consumer needs PHP 8.3, propose a constrained resolution on the real PHP 8.3 binary in a disposable checkout. Review the full dependency and advisory impact of all five packages before proposing an approved lock change. If there is no consumer, submit retirement as its own reviewed change with a recoverable copy. Either alternative requires proof that app bootstrap and deployment behavior still use `Application/vendor`.

No dependency re-resolution was performed and the candidate actions remain unimplemented. [Composer check documentation](https://getcomposer.org/doc/03-cli.md#check-platform-reqs)
