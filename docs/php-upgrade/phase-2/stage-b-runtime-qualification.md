# Stage B PHP 8.3.37 runtime qualification

**25 November 2026 · STAGE B — COMPLETE WITH LIMITATIONS · Stage C.1 ready for approval**

| Component | Before | After |
|---|---|---|
| PHP | 8.3.30, Windows x64 NTS VS16 | 8.3.37, Windows x64 NTS VS16 |
| Laravel | 10.50.5 | 10.50.5 |
| Installed application packages | 167 | Same 167 versions and source references |
| Application lock SHA-256 | `db55512c30902c70717ba003ba56d52396d5607c3e6a79407960f43d95aff3ef` | Same |
| Application advisory entries | 5, zero critical | Same five, zero critical |

Installed the official x64 NTS ZIP in a separate EnvKit version directory. The archive SHA-256 matched the published `38808a798485e1c0938dfcce7e942131415fc6c7834f83a5a85a4c4edb5539d6`. PHP 8.3.30, its INIs and its FastCGI listener remain available for rollback. The Windows build uses the same extension ABI. All six application and root Composer manifest, lock and installed metadata hashes were preserved. The source inventory's 1,565 file fingerprints also matched. [Runtime and dependency evidence](evidence/stage-b/runtime-results.json) [PHP release](https://www.php.net/releases/8_3_37.php) · [Official Windows binaries and checksums](https://www.php.net/downloads.php?version=8.3&os=windows) · [Stage A baseline](security-remediation-report.md#stage-a-implementation)

## PHP patch impact

| PHP changes in 8.3.31–8.3.37 | Current consumers | Disposition |
|---|---|---|
| Windows CGI path handling and Windows filesystem name validation | EnvKit Nginx forwards to NTS `php-cgi.exe`. Application upload and storage paths include `LocalController::upload/download`, the chunk-upload library and `ExcelFileParserService::parse`. | Runtime upgrade applies. Valid HTTPS FastCGI requests and local file/ZIP processing use the existing interfaces. No application change. |
| Date cache hardening, DatePeriod lifecycle and bundled timezone rules | `UserTimezoneService::formatDateForTimezone`, `Subscription::isAboutToExpire`, `StripeBillingService::timestampToCarbon`, scheduled actions and export dates use DateTime or Carbon. Timezone database moved from 2025.2 to 2026.1. | Synthetic New York DST and Singapore conversion matched the old runtime. Regional timezone rule updates follow the new bundled data. The separate Carbon 3 migration remains Stage C work. |
| OpenSSL and stream TLS/wrapper safety, Windows cURL compression capability | Guzzle exchange adapters, `StripeBillingService`, `MollieController::process/ipn`, bundled `PayPalHttpConnection::execute`, string encryption and stream consumers. OpenSSL 3.0.18 → 3.0.22 and cURL 8.16.0 → 8.23.0. | Both local profiles loaded cURL and OpenSSL. App encryption round-trip passed. Kept the tested build's Brotli DLLs together for the guest. Real external SSL endpoints remain unverified. |
| mysqlnd protocol safety and rebuilt SQLite/libzip libraries | `config/database.php`, Eloquent writes and transactions, Laravel database queue, PhpSpreadsheet XLSX and `TradingViewBotHistoryImportService`. SQLite 3.40.0 → 3.54.1 and libzip 1.7.1 → 1.12.1. | SQLite prepares and rollback passed, PDO MySQL and the TLS option loaded. Live DB TLS and production schema parity remain separate. |
| Native session serialization/shutdown fixes and core error cleanup | `config/session.php` and Laravel's file session via the HTTP kernel, web and admin guards. Laravel uses its own session store and does not directly call native session lifecycle functions in audited paths. | Runtime hardening applies below application contracts. No session data migration or PHP-side syntax change was identified. |
| Mbstring, filter, ctype and GD fixes | Laravel request validation, workbook header normalization, `ImageToWebp::convert` and image engines. | Core modules loaded and GD image creation passed. Keep existing validation and conversion logic. Provider-specific image behavior remains unverified. |
| Phar signature/archive fixes | Composer PHAR and local tooling. Workbook imports use PhpSpreadsheet readers and ZipArchive. | Composer diagnostics passed on the existing PHAR. No production code correction. |
| FPM, SOAP, PDO Firebird, native PGSQL and OPcache | This Windows site uses CGI, PDO MySQL and SQLite. Native SOAP, Firebird and pgsql were absent from the selected site profile. PDO PgSQL remains a CLI module inherited from EnvKit. The patch span lists no application-facing OPcache API change. | FPM/SOAP/Firebird/native PGSQL fixes have no confirmed local consumer. The target OPcache DLL loaded using its separate FastCGI cache directory. |

Reviewed the other functionality inventory entries through the same runtime boundaries. Exchange signing and order precision remain in adapter and order-rule code. The pure accounting fixture passed 11 tests and 19 assertions under each interpreter. Laravel, Carbon, Mollie and all other package versions remain pinned to the Stage A lock. No production application method needed a compatibility correction. [PHP 8.3 branch changes](https://www.php.net/ChangeLog-8.php#8.3.37) · [Functionality impact inventory](functionality-test-coverage-matrix.md#revised-checkpoint-4-compatibility-impact)

## Extensions and verification

| Extension or group | 8.3.30 CLI / CGI | 8.3.37 CLI / CGI | Consumer and result |
|---|---|---|---|
| PDO, PDO MySQL, PDO SQLite, SQLite3 and mysqlnd | Loaded / loaded | Loaded / loaded | Eloquent and database jobs. SQLite prepared write and rollback verified. |
| OpenSSL, hash and cURL | Loaded / loaded | Loaded / loaded | Encryption, request signing and HTTPS have the expected modules. The local encryption/cURL smoke passed. |
| BCMath | Loaded / loaded | Loaded / loaded | Exact decimal test passed. |
| Mbstring, Intl, iconv and ctype | Loaded / loaded | Loaded / loaded | Validation, localization and spreadsheet reader dependencies passed Composer checks. |
| Fileinfo, GD and Exif | Loaded / loaded | Loaded / loaded | Upload identification and image processing. GD resource creation passed. |
| ZIP, zlib, DOM, libxml, SimpleXML, XML, XMLReader and XMLWriter | Loaded / loaded | Loaded / loaded | Workbook/archives and XML requirements satisfied. |
| Date, JSON, filter, session, tokenizer, PCRE and Phar | Loaded / loaded | Loaded / loaded | PHP core features; app autoload, date and Composer probes passed. |
| OPcache | Loaded / loaded | Loaded / loaded | CLI cache policy preserved; verified Nginx reached target FastCGI. |
| Sodium and sockets | Disabled / loaded | Disabled / loaded | Existing CGI-only profile. Sodium round trip passed under that INI. |
| PDO PgSQL | Loaded / disabled | Loaded / disabled | Existing CLI-only module; no confirmed Stage B workflow. |
| Redis | Disabled / disabled | Disabled / disabled | Current local cache and session use files and queue uses the database. Optional PhpRedis is still required if a Redis-backed profile is selected. |

The reviewed EnvKit CLI and CGI INIs retain their separate settings and use the new runtime's extension, OPcache and log paths. The target INI and DLL directory were tested together. CLI and CGI `-v`, INI resolution and module loads emitted no startup warnings. Composer passed validation, both actual platform checks (25 requirements each), locked listing and application autoload. The existing Intervention Image exact-constraint warning remains. All 1,198 non-Blade inventory files linted with zero syntax errors. The 29 optional-before-required diagnostics matched the 8.3.30 run. [Lint evidence](evidence/stage-b/php-8.3.37-lint.txt)

Stage B changed the exact PHP pin in `Run-SafetyChecks.ps1`, `Verify-Sandbox.ps1`, `preflight.php`, `ResultReceipt.ps1` and its `Test-ResultHandoff.ps1` fixture. The stager adds the two verified Brotli DLL dependencies from the same PHP build. The receipt self-check passed all nine cases. No business assertions or production PHP files changed.

The offline Sandbox passed the Stage A replay on PHP 8.3.37 with **11 tests and 84 assertions**. That covers eight TradingView workbook import tests (65 assertions), one synthetic webhook dispatch test (12 assertions), and two synthetic Stripe checkout and plan-change tests (seven assertions). The verified receipt includes 46 sentinel groups and 23 application groups. It includes application and Artisan boot, Blade compilation, the disposable MariaDB probe (nine assertions), local transport doubles (24 assertions), and existing synthetic database queue and scheduler mutex coverage (20 assertions). The first optional scheduler listing reached the database cache mutex before its tables existed. The retry ran the existing cache migration against in-memory SQLite in the isolated listing process and then passed. No business tests failed in either PHP 8.3.37 guest run. [Sandbox evidence](evidence/stage-b/sandbox-results.json)

## Local selection and rollback

- `pscriptlab` is pinned to PHP 8.3.37 in EnvKit. Both PHP shims and the site's terminal launcher resolve the new CLI and INI. Composer 2.8.9 reports PHP 8.3.37 when invoked from the site. No pinned PHP executable was found in the repository IDE settings. The global EnvKit default is separate.
- The active Nginx config points this site's local and share vhosts at the new loopback FastCGI port. A temporary loopback-only script proved PHP 8.3.37 over the local HTTPS route. The probe trusted the EnvKit CA and kept hostname verification, using its legacy certificate mode because the local leaf lacks an Authority Key Identifier. It was removed after the check. No live provider or financial operation was invoked.
- The existing local scheduler and queue commands use a PHP name plus the site's application working directory. Their already-running processes still report 8.3.30. Stage B left them running because restarting trade-capable commands could process ordinary local work. Their live cutover remains open. The final offline check listed the schedule without executing due tasks.
- To roll back the runtime, select PHP 8.3.30 for `pscriptlab` in EnvKit, restore the site's PHP shim and terminal entries from the saved copies, and restore the six saved isolation files if the Sandbox also needs to run on 8.3.30. The original PHP executable, both INIs and both local runtime selections are preserved. PHP/Composer manifests and vendor remain on Stage A. The web roll-back and re-selection were exercised over HTTPS (8.3.37 → 8.3.30 → 8.3.37) and Laravel 10.50.5 autoloaded on the restored PHP 8.3.30 CLI.
- Evidence and original files are under `%LOCALAPPDATA%\Codex\pslab-stage-b-20261125`. Keep the pending background-process and production parity checks separate. Stage C.1 requires approval and still carries Sanctum, schema and Mollie checks. The Carbon 3 changes remain with the Laravel 12 migration. [Framework migration sequence](revised-checkpoint-4-compatibility.md#prioritized-implementation-and-rollback)
