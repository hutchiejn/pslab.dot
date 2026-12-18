# Repository and environment revalidation

## Checkout and assessment inputs

`C:\ProgramData\envkit\projects\pscriptlab` is on `main` at `fdb9beed6e78c0254c71739712946a492eda4ba4`, two commits ahead of the local `origin/main` tracking ref. Before Checkpoint 1 documentation, porcelain status showed 256 tracked modifications, 8 tracked deletions and 8,371 untracked paths. The counts include the previously added Phase 1 documents, local source and test changes, and generated artifacts. Both Composer manifests, both lockfiles, `Application/phpunit.xml`, and `Application/tests/CreatesApplication.php` already differed from HEAD. Use the working tree for qualification and preserve that state before assembling a releasable baseline. The committed app lock lists Laravel 10.50.0 and PHPUnit 10.5.60. The working app lock and installed graph list Laravel 10.50.3 and PHPUnit 10.5.64.

Reviewed all ordered Phase 1 inputs: the [assessment](../phase-1-assessment.md), [dependency matrix](../dependency-compatibility.md), [source compatibility](../source-code-compatibility.md), [functionality inventory](../functionality-inventory.md), [test baseline](../baseline-test-report.md), [regression checklist](../regression-testing-checklist.md), [risk register](../risk-register.md), and [roadmap](../upgrade-roadmap.md).

## PHP, Composer and local services

| Surface | Observed evidence |
|---|---|
| Shell PHP | `C:\ProgramData\envkit\bin\php.bat` resolves in the project to `C:\ProgramData\envkit\services\php\8.3.30\php.exe`. PHP 8.3.30 CLI NTS x64 loads the matching `php.ini`, with no extra INI reported. |
| Alternate EnvKit binaries | Explicit version checks for 8.1.34, 8.2.32, 8.3.30, 8.3.32 and 8.4.21 in `C:\ProgramData\envkit\services\php`. |
| System PATH | Naked `php.exe` candidates include EnvKit 8.4.21 and `C:\Program Files\PHP\current\php.exe` (8.4.23 ZTS x64; a junction). Pin the absolute executable for baseline runs and deployment tooling to avoid shim or PATH drift. |
| Web runtime | nginx 1.28.0, generated vhost document root is the repository root. FastCGI port 9004 was listening and its owner resolved to EnvKit PHP 8.3.30 `php-cgi.exe`. Other local CGI pools are also active. No web request was sent to exercise the application. |
| Composer | 2.8.9 through `C:\ProgramData\ComposerSetup\bin\composer.bat`; the invocation in this checkout reported PHP 8.3.30. Neither `COMPOSER` nor `COMPOSER_VENDOR_DIR` was set in the checked process. |
| Local services and selectors | MariaDB 11.8.2 service binary running; app selects MySQL, file cache/session, database queue, and SMTP. CLI OpenSSL 3.0.18. Production equivalents, actual app DB connection, worker and scheduler runtime remain unverified. |

Loaded PHP 8.3.30 modules: bcmath, calendar, Core, ctype, curl, date, dom, exif, fileinfo, filter, gd, hash, iconv, intl, json, libxml, mbstring, mysqli, mysqlnd, openssl, pcre, PDO, pdo_mysql, pdo_pgsql, pdo_sqlite, Phar, random, readline, Reflection, session, SimpleXML, SPL, sqlite3, standard, tokenizer, xml, xmlreader, xmlwriter, Zend OPcache, zip and zlib.

## Composer projects and real platform checks

A hidden-file search for exact `composer.json` and `composer.lock` names, excluding vendor, generated cache/build/storage, and dependency trees, yielded two file pairs. The installed package name/version map matched the corresponding working lock **in full** for both trees. The Phase 1 [complete package inventory](../dependency-compatibility.md#package-matrices) remains valid for these package versions.

| Project | Purpose and runtime | Root requirement / platform | Working installed versions | PHP 8.3.30 locked and installed | PHP 8.4.21 locked and installed |
|---|---|---|---|---|---|
| `Application/` | Actual Laravel application, using the same dependency boundary for web, Artisan and PHPUnit. It contains both production packages and dev tooling. | PHP `^8.1`; resolution pin `8.3.30` in manifest and lock. | 125 production + 42 development. Laravel 10.50.3, Carbon 2.73.0, Sanctum 3.3.3, PhpSpreadsheet 5.9.0, Sluggable 10.0.0, dev Telescope 5.22.1 and PHPUnit 10.5.64. | Pass/pass, exit 0 | Pass/pass, exit 0 |
| Repository root | Separate dependency graph for overlapping packages, with no local app bootstrap or named tooling entry point found. External usage remains unverified. | No direct PHP requirement or resolution pin. Effective minimum at least 8.4.1 for this lock. | 77 production, 0 development. Sluggable 12.0.0 and Telescope 5.22.1 direct; Laravel 12.67.0, Carbon 3.13.2 and Symfony Clock 8.1.0 transitive. | Fail/fail, exit 1 | Pass/pass, exit 0 |

Application `composer validate` passes with an Intervention 2.7 exact-version warning. Root validation reports package publishing metadata issues. The app's PHP 8.1.34 constraint check lists 14 incompatible packages. On 8.2.32, the plain PHP constraint check flags dev Pint 1.30.5 and the actual production-only platform check reports another blocker, `maennchen/zipstream-php` 3.2.2 requiring `php-64bit ^8.3`. For the current lock, use **64-bit PHP 8.3** as the minimum baseline. The `8.3.37` and `8.5.13` plain PHP probes list no application lock constraints blocking them. That result covers declared PHP constraints. Test results and framework support are separate gates. [Composer platform checks](https://getcomposer.org/doc/03-cli.md#check-platform-reqs) · [Laravel support policy](https://laravel.com/framework/docs/13.x/releases#support-policy)

## Test configuration

`Application/phpunit.xml` defines Unit and Feature and bootstraps the application vendor tree. It selects testing mode, array cache/session/mail and a sync queue, with Telescope disabled. Its SQLite settings are commented. There was no separate `phpunit.xml.dist` or `.env.testing` in the inspected source. Extra Browser and Performance directories exist outside the configured default suites.

`CreatesApplication` checks the database after Laravel bootstraps. It allows in-memory SQLite or a name matching a test pattern. The local environment still selects MySQL and that guard cannot establish absence of production network access. Test code includes migration/database references. Use this evidence for Checkpoint 3 before running the full baseline. PHP and PHPUnit version checks and Composer diagnostics were run. No test suite was executed.
