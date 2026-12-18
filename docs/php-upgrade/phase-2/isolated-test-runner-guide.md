# Isolated test runner guide

**Supported execution boundary.** The fixed Windows Sandbox launcher is the supported entry point for synthetic isolation checks. The isolated guest is the primary control. Artisan, PHPUnit and the Laravel test factory provide additional refusal checks for accidental host launches. An independent plain PHPUnit fixture can run on the host with a custom configuration. That execution says nothing about the guest boundary. [Entry-point inventory](controlled-test-execution-boundary.md)

## Evidence procedure used

From PowerShell at the repository root, run the fixed safety checks with Windows Sandbox, EnvKit PHP 8.5.13, Laravel 13.44.1, PHPUnit 12.5.45, Python 3.11 or later, Node.js and Playwright Chromium headless shell revision 1169. Close other Sandbox sessions first. The default command accepts no test selectors.

```powershell
powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File Application/tests/Isolation/Run-SafetyChecks.ps1
```

The launcher prints the per-run `result.json` path. It returns 0 after the fixed checks pass, 1 for a failed argument-fixture assertion and 2 for a failed application boundary check or guest prerequisite. Host preflight failures and timeouts also return nonzero. The launcher creates a read-only staging mapping and a writable evidence mapping under a unique temporary directory. The guest extracts the sanitized archive into its disposable disk. No host repository directory, ordinary PHP INI or host browser profile is mapped. The application payload manifest is retained in the evidence directory.

The guest requires no active network adapter, no default route and no preferred non-loopback address. It verifies local loopback and requires a child process to get a Winsock unreachable/address error on the reserved documentation address `192.0.2.1`. It copies the pinned PHP binary, checks its hash, clears the child process environment, selects the minimal guest PHP configuration with `-n`, and supplies a synthetic key, array cache/mail/session, sync queue and in-memory SQLite. A disposable SQLite `SELECT 1` must succeed under the expected x64 version before the guest provisions its local run marker. [Network assessment](network-isolation-report.md)

## Pre-bootstrap protection

Before the guard, Artisan loaded Composer and Laravel, and the Console Kernel booted providers before dispatch to Collision. The guard now checks recognized test command forms before Composer. The shared test preflight requires the exact guest app and PHP paths, the matching guest-local marker, PHP 8.5.13, explicit testing and in-memory SQLite settings, and no ordinary `.env`, database URL or config-cache override. For normal commands Artisan continues to use the original bootstrap and original arguments.

PHPUnit with the project XML loads the test-only guard before executing tests. Laravel test classes that use `Tests\CreatesApplication` check again before requiring `bootstrap/app.php`, including runs with a custom or absent XML. The installed PHPUnit launcher loads Composer before the XML bootstrap. A plain standalone PHPUnit fixture can execute without that XML or Laravel's test factory. [Entry-point inventory](controlled-test-execution-boundary.md)

## Synthetic execution selection

The default selection runs the argument sentinels first, followed by fixed synthetic probes under `tests/Isolation`. It checks the Laravel harness with and without the project XML, launches a guest-local HTTP endpoint for cURL, Guzzle and Chromium, and verifies SQLite pre-provider safety. It stops on the first failed application boundary check.

`-VerifyMariaDb` is the separate fixed MariaDB selection. It requires pinned MariaDB 11.8.2. Both profiles produce a validated receipt and select only synthetic isolation checks. [MariaDB profile](database-profile-guide.md#cp3b3-mariadb-provisioner)

## Admin plan visibility

From the repository root on Windows, run the test directly with installed Chrome and EnvKit PHP 8.5.13:

```powershell
node Application/tests/Browser/AdminPlanVisibilityTest.mjs --local
```

Playwright sends browser requests to the real Laravel HTTP kernel through a local PHP process. The process uses a temporary SQLite database, an empty environment-file directory, and temporary session and cache files. The runner blocks external browser requests and removes the test data when it finishes. Set `PSLAB_QA_PHP` to the full path to a different PHP executable if needed.

The same check is available through Windows Sandbox:

```powershell
powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File Application/tests/Isolation/Run-SafetyChecks.ps1 -VerifyAdminForms
```

The test signs in with a temporary admin account, hides and restores a plan through the edit form, and reopens the form after each save. A separate guest browser context checks the homepage and pricing cards. The test compares the seeded subscription record after each change. The Windows Sandbox receipt includes the browser check and its output.

## Admin Marketplace availability

```powershell
node Application/tests/Browser/AdminPlanVisibilityTest.mjs --local --marketplace
```

This local check saves both states of the Marketplace switch in Admin → Settings → General. It verifies the setting after reopening the form and checks guest navigation, the homepage button, and the Marketplace listing and bot detail URLs. The General Settings form writes its environment file and generated stylesheet in the temporary test directory.

## Admin Public Bot listing

From the `Application` directory:

```powershell
node .\tests\Browser\AdminPlanVisibilityTest.mjs --local --public-bot
```

The browser submits the Public Bot edit form with a missing title, publishes the bot with a valid title, edits its public title and short description, and uses the admin Unlist action. A guest session verifies the Marketplace card and detail page during the workflow.

## Admin TradingView history import

From the `Application` directory:

```powershell
node .\tests\Browser\AdminPlanVisibilityTest.mjs --local --tradingview-history
```

The test submits synthetic XLSX workbooks through the Public Bot edit page. It checks that imports exclude trades overlapping the first real position, re-uploads replace the previous history, and a workbook for another symbol leaves the current import intact. A separate guest browser session checks the resulting trade counts and P&L. Clearing the import restores the pre-import totals and preserves the seeded execution record.

## Marketplace sign-in and selected-plan access

From the `Application` directory:

```powershell
node .\tests\Browser\AdminPlanVisibilityTest.mjs --local --marketplace-access
```

The test uses the admin controls for metrics visibility and plan access. It verifies what guests and subscribers on two different plans can see in the Marketplace and on the bot detail page. The browser signs in through the login form and submits the existing logout form to verify access after sign-out.

## Marketplace sign-in and plan access

From the `Application` directory:

```powershell
node .\tests\Browser\AdminPlanVisibilityTest.mjs --local --marketplace-access
```

The admin requires sign-in for a Public Bot's performance metrics and then restricts its listing to one plan. The test signs in with disposable subscriber accounts and checks the listing and detail page as a guest, an eligible subscriber, and a subscriber on another plan. It also checks that signing out removes access.

Rollback details are in the implementation report. [Rollback](isolation-implementation-report.md#cp3b1-rollback)

## Receipt handoff

The guest captures the subprocess exit before waiting for output streams to finish. For MariaDB, PHPUnit writes its event log and JUnit XML, and the launcher saves its output. The guest gets the test counts from JUnit and stops its database process. The receipt records test and cleanup outcomes separately. It is serialized before the temporary file is opened and published by a same-directory rename. The host waits for the final name in the fresh run directory, validates run identity, profile, timestamps and exit status, and checks the reported counts and exit against the hashed test artifacts. It closes its own Sandbox after validation or a bounded failure.

```powershell
powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File Application/tests/Isolation/Test-ResultHandoff.ps1
powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File Application/tests/Isolation/Run-SafetyChecks.ps1 -VerifyMariaDb
```

Review `result.json`, `maria-phpunit.log`, `maria-junit.xml`, `maria-events.txt` and `database-stage.txt` in the run's evidence directory. A missing or invalid final receipt is an infrastructure failure even when earlier artifacts show PHPUnit passed.

## Later synthetic selections

The launcher accepts at most one fixed selection. With no switch, it runs the default SQLite boundary checks. `-VerifyQueue` adds the SQL/Redis queue, cache and scheduler checks using EnvKit Redis 8.8.0 and the PHP 8.5 NTS x64 PhpRedis DLL installed in the pinned runtime. The DLL is copied into the guest and fingerprinted in the payload manifest. `-VerifyExternal` selects transport doubles, `-VerifyNetwork` selects extended process and browser-worker egress, and `-VerifyStorage` selects credentials, storage and delivery checks. Every selection uses the same offline guest and result validation. No switch selects the full baseline. [Official PhpRedis package](https://pecl.php.net/package/redis/6.3.0/windows)

