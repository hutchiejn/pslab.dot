# PineScriptLab — in-place local upgrade patch

**Purpose:** integrate the already-qualified Laravel 13.44.1 / PHP 8.5.13 / Carbon 3.15.1 source changes into your existing Windows working directory. This is not a new repository, staging project, or another framework migration. It does not deploy or run the application.

Default destination: `C:\ProgramData\envkit\projects\pscriptlab`.

## Contents and decisions

- 95 required files: 88 changed shared files (including application code, configurations, migration fixes, test compatibility and existing webserver rule changes), plus seven necessary files omitted from the working snapshot (Composer manifest and lock, Artisan, PHPUnit configuration, Sanctum migration and two compatibility test files).
- 12 optional files: missing-only development/configuration files and selected static assets. Existing local versions are never overwritten automatically.
- The five archive-only sanitized seeders are deliberately excluded. Your live `.env`, application key, database, uploads, existing images, local Git metadata, vendor and node_modules directories, root Composer graph and unrelated files are not copied, deleted or changed. No release evidence is placed in the webroot. The historical SQL import is not transferred. This does not clean up sensitive legacy files already present locally.
- The PHP target is declared in the candidate Composer manifest; PHP itself must be selected locally. The inherited host test launcher may still use earlier pins. Do not assume it runs the final PHP 8.5 environment.

`patch-manifest.json` records exact baseline (where available) and candidate hashes. `patch-files.tsv` is a readable file inventory. `verification-results.json` records checks of the Python script against disposable source fixtures on Linux, not Windows application runtime tests. Python 3.10+ is sufficient; no external Python dependencies.

## 1. Inspect only — safe to run now

Extract the integration patch ZIP **outside** the project directory, for example into `C:\PineScriptLab-Upgrade-Patch`. Open PowerShell in the extracted folder (the one containing `integrate.py`).

```powershell
python .\integrate.py plan --report .\local-plan.json
```

The script uses the default working directory above. For another location, add `--project 'C:\your\project'` to **every** command. It reads only the listed destination files; no PHP, Composer, Git, migrations, services or database operations run. The report must be a new file and outside your project. Exit 2 means conflicts need review; this is expected when application Composer manifests omitted from the ZIP already exist locally and differ from the candidate. Share `local-plan.json` with ChatGPT for review; it contains file paths and hashes, not source contents or credentials.

Statuses:

- `REPLACE`: current bytes match the uploaded starting snapshot; safe to transfer within the approved maintenance window.
- `ADD`: file is absent and the snapshot also lacked it.
- `ALREADY_TARGET`: current bytes already match the candidate; no write needed.
- `PRESERVE_LOCAL_OPTIONAL`: optional file exists locally with different bytes; left untouched.
- `CONFLICT`: local bytes differ from the baseline/target, or a previously existing source file is missing. No apply is allowed while any unresolved conflict remains. This also covers line-ending differences; do not assume they are harmless without checking.

## 2. Resolve conflicts before applying

Review the actual local file against the candidate under `payload\` and, for source changes, compare with your uploaded starting snapshot or Git history. Preserve unrelated local changes; if both versions contain necessary changes, merge deliberately instead of overwriting. For Composer files, inspect the local `Application/composer.json` and lock to confirm there are no new dependencies or requirements lost by replacement. The source ZIP omitted these files, so their starting local hashes cannot be independently established here. Do not share `.env` or credentials.

When a specific conflict is verified and replacement by the qualified candidate is intended, copy the plan to `approved-plan.json` and change only that entry's `approve_overwrite` from `false` to `true`. Repeat only for reviewed conflicts. Approval is bound to the exact current file hash, patch manifest and project path. A subsequent edit invalidates approval. If a merge is needed rather than replacement, stop and request an updated patch; do not authorize a blind overwrite.

```powershell
python .\integrate.py plan --approval .\approved-plan.json --report .\reviewed-plan.json
```

If there are no conflicts, no approval file is needed. The script does not merge arbitrary local edits or require creating Git branches.

## 3. Maintenance gate — before any write

Your working directory was used by the local web server and active queue/scheduler processes. Before applying, confirm that this development checkout has no running process that could execute trading/payment work or read code while it changes. If work is active, coordinate a safe maintenance window with the owner; do not force-stop workers, delete queued jobs, drain operational queues or clear locks. Pause incoming work safely, identify existing open operations and preserve them. Keep the app unavailable until code and dependencies are coherent.

Preserve your existing Git changes, secure database backup, environment configuration and encryption key, prior PHP/INI/runtime selection, Nginx/FastCGI configuration, current Application vendor directory and both Composer files. Store backups outside the document root in a private directory. The patch backs up **only the source files it replaces**; it cannot back up the database or vendor for you. Ensure adequate disk space and do not edit files during apply/rollback.

## 4. Apply to your actual working directory

Only after completing the previous maintenance and backup requirements:

```powershell
python .\integrate.py apply --backup 'C:\PineScriptLab-Backups\before-laravel13-20261201' --maintenance-confirmed
```

If reviewed conflicts were approved, append `--approval .\approved-plan.json` to the command. Choose a new backup directory if that name already exists. `--maintenance-confirmed` is your explicit operator attestation; the script cannot detect or stop active trading processes. The patch verifies all payload hashes and backs up all existing affected files before writing. It creates a recovery journal outside the project and verifies each write. No existing source file is deleted. If an error occurs after some writes, keep services stopped and use the recorded rollback command; do not run Composer on a partial source state.

```powershell
python .\integrate.py verify --report .\post-apply.json
```

A successful verify means every required file matches the candidate byte-for-byte. Optional existing local files can intentionally differ. It does not prove application functionality.

## 5. Select PHP 8.5 and install exactly the locked dependencies

Keep all app processes stopped or otherwise isolated during installation. Use the already-qualified PHP 8.5.13 and Composer 2.11.3 PHAR from your local upgrade workspace. Replace the example paths below with their actual paths. Preserve the old vendor installation separately before modifying it, and keep its original lock with it. Do not run Composer from the repository root.

```powershell
$php = 'C:\PATH\TO\php-8.5.13\php.exe'
$composer = 'C:\PATH\TO\composer.phar'
Set-Location 'C:\ProgramData\envkit\projects\pscriptlab\Application'
if ((& $php -r 'echo PHP_VERSION;') -ne '8.5.13') { throw 'Wrong PHP runtime' }
& $php --ini
& $php -m
& $php $composer --version
& $php $composer validate --no-check-publish
if ($LASTEXITCODE -ne 0) { throw 'Manifest validation failed' }
& $php $composer check-platform-reqs --lock
if ($LASTEXITCODE -ne 0) { throw 'PHP extension/platform requirements failed' }
& $php $composer audit --locked
if ($LASTEXITCODE -ne 0) { throw 'Security audit needs review' }
& $php $composer install --no-interaction --prefer-dist --no-scripts --no-plugins
if ($LASTEXITCODE -ne 0) { throw 'Locked installation failed; keep app stopped' }
& $php $composer check-platform-reqs
if ($LASTEXITCODE -ne 0) { throw 'Installed platform check failed' }
& $php $composer audit
if ($LASTEXITCODE -ne 0) { throw 'Installed dependency audit needs review' }
$expected = 'd68146d3f924a37d944bd68989d64c94bcdcaeb59e9bea1478b5b8712ce136a9'
if ((Get-FileHash composer.lock -Algorithm SHA256).Hash.ToLowerInvariant() -ne $expected) { throw 'Lockfile changed' }
```

Use `install`, not `update`; the application lock is already qualified. The first install uses `--no-scripts --no-plugins` to avoid automatic Artisan boot (the Composer scripts normally invoke package discovery). Advisory feed and package download access are required. Do not bypass security or platform requirements. If dependency installation fails, stop, preserve the error, and restore the old matched source/lock/vendor/runtime if needed.

## 6. Local application verification — only with verified safe resources

Your normal development checkout can be the primary source of truth, but its runtime must use isolated development database, Redis, queues, mail and provider credentials, not real trading resources. Preserve `.env`/APP_KEY and adjust only owner-approved environment settings. Verify inherited variables, database-backed settings and cached configuration before boot. Use the already-qualified isolated execution boundary for workflows that could access providers. Do not run stale host test launcher pins. The development instance must not process active trading queues. Configure CLI and Nginx FastCGI to the same verified PHP 8.5 binary; do not reload existing operational services without the approved safe-state procedure. Keep old caches backed up and address stale bootstrap/config artifacts locally; never flush shared Redis/cache.

Once safe app boot is established, run the following from Application using the explicit target PHP (do not run them against operational configuration):

```powershell
& $php artisan package:discover --ansi
& $php artisan --version
& $php artisan route:list
& $php artisan migrate:status
```

Expected Laravel: 13.44.1. Review the actual migration ledger, especially the Sanctum personal access tokens migration, existing schema and MariaDB/SQLite semantics. Rehearse pending migration(s) and recovery on a disposable representative database before applying any reviewed migration to the local development database. No automatic migration is included; do not run migrate:fresh or seed all historical seeders. Verify auth, subscription/entitlements, payments with local doubles, trading/webhooks with local doubles, workbook import, admin, storage, queues/scheduler and all 29 functionality groups. Keep Manual Multi-Coin unavailable. Full workflow and external provider acceptance remain open.

Review local Nginx access rules independently; Nginx ignores .htaccess. Prevent direct access to Application, configuration, SQL exports, private keys, backup/output, release evidence, and other internal paths; legacy sensitive files still exist in the original working tree. Serve only intended assets and the application front controller. Keep Git metadata and backups private. Review Git diff before committing; don't commit secrets, backups, vendor or generated files. No automatic git commit/push is included.

## 7. Rollback

Keep local web and workers safely stopped. To restore the source files recorded by the patch:

```powershell
python .\integrate.py rollback --backup 'C:\PineScriptLab-Backups\before-laravel13-20261201' --maintenance-confirmed
```

Rollback checks the journal and verifies all original bytes before restoring them; it refuses to overwrite post-apply edits and removes only files newly created by this patch, leaving directories intact. It supports a partially applied patch if each affected file still matches its original or target bytes. It is source-only: if Composer was installed, restore the preserved old vendor directory and its matching prior manifests, PHP runtime/INI and web/process configurations separately. Restore database from the rehearsed recovery plan only if database changes were made. Reconcile queues and event IDs before resuming any operational service. Never run blanket migrations or delete queued trading work to roll back.

## Status

This kit transfers the qualified candidate into the existing working repository without running local commands here. The script was tested on Linux against a disposable source subset with synthetic local configuration. Windows execution, actual Composer installation, local application boot, database migration and functionality acceptance remain pending. No live transaction, production deployment, worker restart or local Git modification has occurred.
