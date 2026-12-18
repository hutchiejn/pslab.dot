# First-party PHP source compatibility

Scope is the current repository. The corpus contains **1,934 files**, split into 1,564 non-Blade PHP inputs including Artisan and 370 Blade templates. Every file in the corpus received text scanning. Native PHP 8.3.30 and 8.4.21 lint passed all 1,564 non-Blade files for syntax with `E_ALL` enabled. The 8.3 compiler emitted 29 deprecations and the 8.4 compiler emitted 35, counted as distinct diagnostic messages in each runtime. The test runner separately reproduced one vendor deprecation on 8.4. The Blade compiler with only Laravel's events and view providers registered produced parseable PHP for 369 templates. The detached `item_details_only/views/layout.blade.php` copy references an unresolved `x-ad` component in that harness. Live rendering, application-provider boot in the harness, and PHP 8.5 execution remain unverified.

## Migration guide review

- **PHP 8.3 baseline.** Existing optional-before-required signatures already emit warnings and act as required. The older PHP 8.1 null-to-internal-function and PHP 8.2 dynamic property deprecations still matter on new call paths or new Laravel data coercion. Text hits were examined for guards, explicit casts, magic properties and Eloquent attributes. Automated property conformance is intentionally limited to patterns and the executed subset. [PHP 8.0 signatures](https://www.php.net/manual/en/migration80.deprecated.php) · [PHP 8.1 deprecations](https://www.php.net/manual/en/migration81.deprecated.php) · [PHP 8.2 deprecations](https://www.php.net/manual/en/migration82.deprecated.php)
- **PHP 8.4.** Important changes cover typed parameters implicitly accepting null, CSV implicit escape, user fatal error signaling, more precise and stricter rounding, stricter GD/XML/PDO paths and session behavior. There are no first-party calls matching the CSV function regex in the corpus. PhpSpreadsheet readers should still be tested with delimiter, escaping and encoding fixtures. [PHP 8.4 migration](https://www.php.net/manual/en/migration84.php) · [Incompatible changes](https://www.php.net/manual/en/migration84.incompatible.php) · [Deprecations](https://www.php.net/manual/en/migration84.deprecated.php) · [Other changes](https://www.php.net/manual/en/migration84.other-changes.php)
- **PHP 8.5.** Important changes include PDO driver-specific constants, cleanup calls for object-based cURL handles, reflection accessibility methods, array destructuring on non-arrays, cast warnings for invalid values, and OPcache packaging. Match old/new JSON and serialization behavior for queued jobs and signed provider payloads. PHP 8.6 is outside the selected upgrade path. [PHP 8.5 migration](https://www.php.net/manual/en/migration85.php) · [Incompatible changes](https://www.php.net/manual/en/migration85.incompatible.php) · [Deprecations](https://www.php.net/manual/en/migration85.deprecated.php)

## Findings

Paths below are relative to `Application/` except where indicated.

| ID | File and method | Existing implementation and PHP change | Impact, severity and verification | Proposed change and regression test |
|---|---|---|---|---|
| S-01 | `app/Models/BrowserFingerprint.php:48`, `BrowserFingerprint::block()` | `string $reason = null` relies on implicit nullability, deprecated in 8.4. | Medium. Native 8.4 lint reproduces warning. Background/model loading can surface it. | Use explicit nullable type and preserve default. Verify block/unblock with null and non-null reason, access enforcement and fingerprint record. [8.4 deprecations](https://www.php.net/manual/en/migration84.deprecated.php) |
| S-02 | `vironeer/chunk-upload/Exceptions/{ChunkInvalidValueException:20,ContentRangeValueToLargeException:10,MissingChunkFilesException:10,UploadFailedException:10,UploadMissingFileException:21}.php`, constructors | Typed previous-exception parameters default to null implicitly. PHP 8.4 deprecates the signature. | Medium. Five native 8.4 warnings. Affects failed or interrupted upload paths. | Make types explicitly nullable, preserve exception chaining and HTTP mapping. Exercise size, missing chunk, retry and missing-file fixtures. [8.4 deprecations](https://www.php.net/manual/en/migration84.deprecated.php) |
| S-03 | `app/Services/Trading/DTOs/PerformanceMetrics.php:7`, constructor; caller `PerformanceMetricsCalculatorService.php:176` | Ten initialized parameters precede required `$longestProfitStreak`. The active calculator uses named construction. PHP 8.0 deprecated optional-before-required parameters, with the required treatment already visible in current runtimes. | Medium. Ten native warnings on 8.3 and 8.4. Rearranging arguments can affect positional callers or output defaults. | Audit every caller, then align signature with effective required behavior or reorder safely. Assert named construction, empty data, populated streak/range metrics, and exact array/Blade output. [PHP 8.0 migration](https://www.php.net/manual/en/migration80.deprecated.php) |
| S-04 | `app/Engines/ModelsLabSDEngine.php:25,40` and seven other engines in the ledger below, `process()` and `generate()` | Optional negative prompt appears before required size/samples/storage data. PHP 8.0 signature deprecation. | Medium. 16 warnings on both runtimes. Autoload or engine call diagnostics may pollute output or error logs. | Audit common call sites and preserve prompt values and arguments. Test enabled engines with fake response and error handling, including null negative prompt and a file write to fake storage. [PHP 8.0 migration](https://www.php.net/manual/en/migration80.deprecated.php) |
| S-05 | `vironeer/Paypal/Cache/AuthorizationCache.php:56::push()`, `Core/PayPalHttpConfig.php:286::getHttpConstantsFromConfigs()`, `Transport/PayPalRestCall.php:53::execute()` | Three optional-before-required signatures in bundled SDK. | Medium. Three warnings on both runtimes. Local forks need an upgrade path with payment behavior preserved. | Audit local vs packaged SDK before a minimal signature correction or migration. Fake auth token cache, request configuration and successful/error callbacks. [PHP 8.0 migration](https://www.php.net/manual/en/migration80.deprecated.php) |
| S-06 | `vironeer/Paypal/Core/PayPalConfigManager.php:157` and `PayPalCredentialManager.php:164`, `__clone()` | Clone guard uses `trigger_error(..., E_USER_ERROR)`, deprecated in 8.4. | Medium. Static confirmed, special error branch unexecuted. | Preserve the prohibition through an explicit exception if API behavior allows. Verify cloning fails and normal singleton/credential initialization succeeds. [8.4 deprecations](https://www.php.net/manual/en/migration84.deprecated.php) |
| S-07 | `app/Helpers/Helper.php:1152`, `curl_get_file_contents()`; `vironeer/Paypal/Core/PayPalHttpConnection.php:191,203`, `execute()` | Manual cURL close on CurlHandle, deprecated in 8.5. Additional occurrences in `scratch/` and `test-spot-api.php`. | Medium. Static confirmed. IP lookup and PayPal HTTP cleanup/error paths; operational scripts may contain external-call paths and were never run. | Let handle lifetime manage cleanup on PHP 8+. Retest IP lookup defaults, timeout and provider errors using fixtures. [8.5 deprecations](https://www.php.net/manual/en/migration85.deprecated.php) |
| S-08 | `config/database.php:62`, MySQL TLS option construction | Uses `PDO::MYSQL_ATTR_SSL_CA`, superseded by `Pdo\Mysql::ATTR_SSL_CA` and deprecated in 8.5. | High. Static confirmed; TLS effectiveness and warning handling are deployment-specific. | Use version-compatible option selection while 8.3 is supported and retain CA verification. Test config cache and MySQL/MariaDB TLS on both PHP versions. [8.5 deprecations](https://www.php.net/manual/en/migration85.deprecated.php) |
| S-09 | `tests/Unit/TradingBots/BotScheduledActionTimezoneTest.php:20,24,40,44` and related test/support locations in the diagnostic ledger | Reflection `setAccessible()` is unnecessary since PHP 8.1 and deprecated in 8.5. | Low. Static confirmed. Can change test exit or deprecation budget. | Remove unnecessary calls with the same reflected access, then rerun timezone, idempotency, scale-in and scheduling tests with PHP 8.5. [8.5 deprecations](https://www.php.net/manual/en/migration85.deprecated.php) |
| S-10 | `app/Models/Subscription.php:245`, `isAboutToExpire()`; `app/Services/StripeBillingService.php:2130` and `app/Services/System/SystemOperationsMonitorService.php:1309` | Carbon 2 dates use `diffInDays` and default-zone timestamps. Carbon 3 required by Laravel 12 changes default sign/precision and timestamp timezone. | High. Source and upstream behavior verified. Far-future expiration could qualify for an early reminder and date reports could shift. No Carbon 3 runtime verification. | Preserve positive whole-day threshold semantics, make timestamp zone explicit where business behavior needs it. Compare threshold, far-future, grace, midnight and DST cases. [Carbon 3 migration](https://carbon.nesbot.com/guide/getting-started/migration.html) |
| S-11 | `app/Services/Exchanges/ExchangeOrderRulesService.php:170,181`, `formatPrice()`; `app/Services/Trading/PerformanceMetricsCalculatorService.php:643,744`, recalculation and raw-return methods | Float/tick rounding and preferred raw-return arithmetic. PHP 8.4 rounding changed at boundary values, and invalid rounding mode handling is stricter. | Critical if persisted price, P&L or quantity diverges. Potential. Native lints and passing selected tests lack complete signed half-unit fixtures. | Preserve current verified financial output. Compare positive/negative sample snapshots, non-decimal ticks, min-notional, omitted or malformed strings, and raw versus exported return. [8.4 changes](https://www.php.net/manual/en/migration84.other-changes.php) |
| S-12 | `app/Services/TradingBots/BotManualCoinLinearAccountingMath.php:93`, `units()`; `app/Services/Exchanges/Support/NormalizedExchangeData.php` quantity normalization | Exact-decimal validation and numeric conversion boundaries. PHP 8.5 warns on some unsafe casts and non-array destructuring. | Critical if unknown data becomes flat or enters accounting. Potential. Sampled current and 8.4 test proofs passed. | Preserve rejection and unknown-state handling. Add overflow, NaN, infinity, scientific notation, wrong types and partial venue responses. [8.5 changes](https://www.php.net/manual/en/migration85.incompatible.php) |
| S-13 | Repository root `item_details_only/views/layout.blade.php:14` (also 795 and 882) | Archived/item-only layout calls `x-ad`; view-only compiler did not resolve it. | Low. Reproduced harness exception. Active application Blade compile passed. Route reachability of item-only copy was not demonstrated. | If this detached copy ships, identify the supplying component and verify layout output in its actual host. |
| S-14 | `app/Services/Trading/ExcelFileParserService.php`, spreadsheet readers; `app/Engines/`, image processing; import routes | Lock owns PhpSpreadsheet parsing and Intervention owns part of image handling. PHP 8.4 tightened native rounding/file/extension behavior and deprecated implicit CSV escape. | High. Potential for malformed input and uploads. No direct first-party CSV calls were found. | Capture quotes, trailing escapes, Unicode, malformed dimensions, and invalid image inputs. Test size ceilings with production extension/INI. [8.4 migration](https://www.php.net/manual/en/migration84.php) |

For S-04 exact declaration lines and other compile findings, use the diagnostic ledger below. The impact proposals are for a later phase.

## Boundaries requiring runtime evidence

- **Types, arrays and object behavior.** Scan covered typed and strict declarations, inheritance, trait/interface usage, magic methods, potential direct/dynamic assignment, parameter/default checks, and null coercions. The reviewed PayPal utility `PayPalModel::assignValue()` uses its declared `__set()` for dynamic payload keys. Text matching cannot establish all callers, inherited signature compatibility or field types at runtime.
- **JSON, signature, encryption and serialization.** Review prioritized request signing, `hash_equals`, encrypted account/session values, trusted URLs, date normalization, scheduled/queued payloads and errors. Use synthetic byte-level snapshots and malformed-input fixtures. Eloquent and Laravel may perform serialization independently of direct first-party uses.
- **Date, math, DB and filesystem.** Review covers parser and calculator, order rules, accounting boundaries, Stripe dates, cache metrics/upserts, queue claims, lock/retry logic, transaction usage, file uploads and storage. Confirm MySQL/MariaDB semantics and cross-release payloads under actual workers. Browse and render light/dark pages under target runtime.
- **Exclusions and limitations.** Vendor, node modules, compiled/build, storage/cache, uploaded, backup and duplicate `Application/Application` trees are excluded from authoritative first-party source checks. Local diagnostics, tests, scripts, app-embedded legacy libraries and detached item-only sources are included. Excluded backups/generated code were never executed. PHPStan, PHPCompatibility, Psalm and Rector were not present under the application vendor bin. Pint was present but does formatting. No tools were installed.

## Coverage ledger

| Source area | Non-Blade PHP | Blade |
|---|---:|---:|
| `(repository root)` | 1 | 0 |
| `Application` | 8 | 0 |
| `Application/app/Console` | 58 | 0 |
| `Application/app/Engines` | 8 | 0 |
| `Application/app/Events` | 4 | 0 |
| `Application/app/Exceptions` | 1 | 0 |
| `Application/app/Helpers` | 3 | 0 |
| `Application/app/Http` | 148 | 0 |
| `Application/app/Jobs` | 14 | 0 |
| `Application/app/Listeners` | 2 | 0 |
| `Application/app/Methods` | 6 | 0 |
| `Application/app/Models` | 86 | 0 |
| `Application/app/Notifications` | 17 | 0 |
| `Application/app/Policies` | 1 | 0 |
| `Application/app/Providers` | 7 | 0 |
| `Application/app/Rules` | 2 | 0 |
| `Application/app/Services` | 256 | 0 |
| `Application/app/Support` | 1 | 0 |
| `Application/app/Traits` | 2 | 0 |
| `Application/app/View` | 5 | 0 |
| `Application/bootstrap` | 1 | 0 |
| `Application/config` | 27 | 0 |
| `Application/database/factories` | 5 | 0 |
| `Application/database/migrations` | 222 | 0 |
| `Application/database/seeders` | 35 | 0 |
| `Application/lang` | 38 | 0 |
| `Application/public` | 2 | 0 |
| `Application/resources/views` | 0 | 348 |
| `Application/routes` | 5 | 0 |
| `Application/scratch` | 3 | 0 |
| `Application/scripts` | 17 | 0 |
| `Application/tests` | 2 | 0 |
| `Application/tests/Browser` | 2 | 0 |
| `Application/tests/Concerns` | 8 | 0 |
| `Application/tests/Feature` | 188 | 0 |
| `Application/tests/Performance` | 1 | 0 |
| `Application/tests/Unit` | 156 | 0 |
| `Application/tools` | 2 | 0 |
| `Application/vironeer` | 3 | 0 |
| `Application/vironeer/Installer` | 7 | 7 |
| `Application/vironeer/Paypal` | 167 | 0 |
| `Application/vironeer/chunk-upload` | 28 | 0 |
| `item_details_only/controllers` | 1 | 0 |
| `item_details_only/helpers` | 1 | 0 |
| `item_details_only/models` | 7 | 0 |
| `item_details_only/views` | 0 | 2 |
| `item_details_only/views/partials` | 0 | 13 |
| `output` | 2 | 0 |
| `output/diagnostics` | 1 | 0 |
| `output/playwright` | 3 | 0 |

All **1564** non-Blade inputs were linted on both versions and all **370** Blade inputs were scanned. The lone Blade compile limitation is recorded in S-13. Each included file is accounted for in exactly one directory group.

### Text scan probes

Hits are matched lines, including comments and guarded expressions. They are triage counts.

| Probe | Lines |
|---|---:|
| Legacy removed functions | 0 |
| 8.1 legacy string-date helpers | 0 |
| 8.2 legacy encoding / interpolation | 0 |
| 8.4 CSV | 0 |
| 8.4 error / session / XML / database | 3 |
| 8.4 unserialize | 2 |
| 8.5 resource-only cleanup | 10 |
| 8.5 reflection / casts / switch | 25 |
| 8.5 constant / config | 0 |
| 8.5 autoload / strings / persistence | 834 |
| Date and numeric boundaries | 810 |
| Possible dynamic writes | 14 |
| Null to native probes | 34 |
| Type and inheritance boundaries | 1502 |
| Regex, filesystem, HTTP and database | 1963 |

### Native lint diagnostics

PHP 8.4.21 diagnostics below include the complete set of already-present signatures plus six 8.4-specific implicit-nullability notices. PHP 8.3.30 produced the same 29 existing deprecated signature notices, with different diagnostic prefixes.

- `App\Engines\ModelsLabSDEngine::generate(): Optional parameter $negative_prompt declared before required parameter $samples is implicitly treated as a required parameter in Application/app/Engines/ModelsLabSDEngine.php on line 40`
- `App\Engines\ModelsLabSDEngine::process(): Optional parameter $negative_prompt declared before required parameter $storageProvider is implicitly treated as a required parameter in Application/app/Engines/ModelsLabSDEngine.php on line 25`
- `App\Engines\OpenAIDalle2Engine::generate(): Optional parameter $negative_prompt declared before required parameter $samples is implicitly treated as a required parameter in Application/app/Engines/OpenAIDalle2Engine.php on line 28`
- `App\Engines\OpenAIDalle2Engine::process(): Optional parameter $negative_prompt declared before required parameter $storageProvider is implicitly treated as a required parameter in Application/app/Engines/OpenAIDalle2Engine.php on line 13`
- `App\Engines\OpenAIDalle3Engine::generate(): Optional parameter $negative_prompt declared before required parameter $samples is implicitly treated as a required parameter in Application/app/Engines/OpenAIDalle3Engine.php on line 28`
- `App\Engines\OpenAIDalle3Engine::process(): Optional parameter $negative_prompt declared before required parameter $storageProvider is implicitly treated as a required parameter in Application/app/Engines/OpenAIDalle3Engine.php on line 13`
- `App\Engines\ReplicateFluxEngine::generate(): Optional parameter $negative_prompt declared before required parameter $samples is implicitly treated as a required parameter in Application/app/Engines/ReplicateFluxEngine.php on line 33`
- `App\Engines\ReplicateFluxEngine::process(): Optional parameter $negative_prompt declared before required parameter $storageProvider is implicitly treated as a required parameter in Application/app/Engines/ReplicateFluxEngine.php on line 13`
- `App\Engines\StabilityAiEngine::generate(): Optional parameter $negative_prompt declared before required parameter $samples is implicitly treated as a required parameter in Application/app/Engines/StabilityAiEngine.php on line 27`
- `App\Engines\StabilityAiEngine::process(): Optional parameter $negative_prompt declared before required parameter $storageProvider is implicitly treated as a required parameter in Application/app/Engines/StabilityAiEngine.php on line 13`
- `App\Engines\StableImageCoreEngine::generate(): Optional parameter $negative_prompt declared before required parameter $samples is implicitly treated as a required parameter in Application/app/Engines/StableImageCoreEngine.php on line 24`
- `App\Engines\StableImageCoreEngine::process(): Optional parameter $negative_prompt declared before required parameter $storageProvider is implicitly treated as a required parameter in Application/app/Engines/StableImageCoreEngine.php on line 13`
- `App\Engines\StableImageSD3Engine::generate(): Optional parameter $negative_prompt declared before required parameter $samples is implicitly treated as a required parameter in Application/app/Engines/StableImageSD3Engine.php on line 24`
- `App\Engines\StableImageSD3Engine::process(): Optional parameter $negative_prompt declared before required parameter $storageProvider is implicitly treated as a required parameter in Application/app/Engines/StableImageSD3Engine.php on line 13`
- `App\Engines\StableImageUltraEngine::generate(): Optional parameter $negative_prompt declared before required parameter $samples is implicitly treated as a required parameter in Application/app/Engines/StableImageUltraEngine.php on line 24`
- `App\Engines\StableImageUltraEngine::process(): Optional parameter $negative_prompt declared before required parameter $storageProvider is implicitly treated as a required parameter in Application/app/Engines/StableImageUltraEngine.php on line 13`
- `App\Models\BrowserFingerprint::block(): Implicitly marking parameter $reason as nullable is deprecated, the explicit nullable type must be used instead in Application/app/Models/BrowserFingerprint.php on line 48`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $allTimeHighDate declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $avgTradeDuration declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $backtestFromDate declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $backtestToDate declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $highestProfitAtNewPeakDate declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $longestHoldingDuration declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $longestHoldingDurationRange declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $longestNoProfitStreakRange declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $shortestHoldingDuration declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `App\Services\Trading\DTOs\PerformanceMetrics::__construct(): Optional parameter $shortestHoldingDurationRange declared before required parameter $longestProfitStreak is implicitly treated as a required parameter in Application/app/Services/Trading/DTOs/PerformanceMetrics.php on line 7`
- `PayPal\Cache\AuthorizationCache::push(): Optional parameter $config declared before required parameter $tokenExpiresIn is implicitly treated as a required parameter in Application/vironeer/Paypal/Cache/AuthorizationCache.php on line 56`
- `PayPal\Core\PayPalHttpConfig::getHttpConstantsFromConfigs(): Optional parameter $configs declared before required parameter $prefix is implicitly treated as a required parameter in Application/vironeer/Paypal/Core/PayPalHttpConfig.php on line 286`
- `PayPal\Transport\PayPalRestCall::execute(): Optional parameter $handlers declared before required parameter $method is implicitly treated as a required parameter in Application/vironeer/Paypal/Transport/PayPalRestCall.php on line 53`
- `Vironeer\ChunkUpload\Exceptions\ChunkInvalidValueException::__construct(): Implicitly marking parameter $previous as nullable is deprecated, the explicit nullable type must be used instead in Application/vironeer/chunk-upload/Exceptions/ChunkInvalidValueException.php on line 20`
- `Vironeer\ChunkUpload\Exceptions\ContentRangeValueToLargeException::__construct(): Implicitly marking parameter $previous as nullable is deprecated, the explicit nullable type must be used instead in Application/vironeer/chunk-upload/Exceptions/ContentRangeValueToLargeException.php on line 10`
- `Vironeer\ChunkUpload\Exceptions\MissingChunkFilesException::__construct(): Implicitly marking parameter $previous as nullable is deprecated, the explicit nullable type must be used instead in Application/vironeer/chunk-upload/Exceptions/MissingChunkFilesException.php on line 10`
- `Vironeer\ChunkUpload\Exceptions\UploadFailedException::__construct(): Implicitly marking parameter $previous as nullable is deprecated, the explicit nullable type must be used instead in Application/vironeer/chunk-upload/Exceptions/UploadFailedException.php on line 10`
- `Vironeer\ChunkUpload\Exceptions\UploadMissingFileException::__construct(): Implicitly marking parameter $previous as nullable is deprecated, the explicit nullable type must be used instead in Application/vironeer/chunk-upload/Exceptions/UploadMissingFileException.php on line 21`

### Additional PHP 8.5 reflection call sites

Pattern-matched locations with actual \`setAccessible()\` calls.

- `Application/tests/Concerns/UsesMinimalTradingBotSchema.php:825`
- `Application/tests/Concerns/UsesMinimalTradingBotSchema.php:829`
- `Application/tests/Feature/TradingBots/Phase13MultiExchangeExecutionTest.php:2354`
- `Application/tests/Feature/TradingBots/Phase13MultiExchangeExecutionTest.php:2689`
- `Application/tests/Unit/Services/SubscriptionLifecycleReminderServiceTest.php:281`
- `Application/tests/Unit/TradingBots/BotCloseOrderIdempotencyTest.php:739`
- `Application/tests/Unit/TradingBots/BotCloseOrderIdempotencyTest.php:795`
- `Application/tests/Unit/TradingBots/BotOpenOrderIdempotencyTest.php:416`
- `Application/tests/Unit/TradingBots/BotOpenOrderIdempotencyTest.php:462`
- `Application/tests/Unit/TradingBots/BotScheduledActionCloseSchedulingTest.php:18`
- `Application/tests/Unit/TradingBots/BotScheduledActionCloseSchedulingTest.php:30`
- `Application/tests/Unit/TradingBots/BotScheduledActionCopyTradingCompatibilityTest.php:48`
- `Application/tests/Unit/TradingBots/BotScheduledActionCopyTradingCompatibilityTest.php:61`
- `Application/tests/Unit/TradingBots/BotScheduledActionTimezoneTest.php:20`
- `Application/tests/Unit/TradingBots/BotScheduledActionTimezoneTest.php:24`
- `Application/tests/Unit/TradingBots/BotScheduledActionTimezoneTest.php:40`
- `Application/tests/Unit/TradingBots/BotScheduledActionTimezoneTest.php:44`
- `Application/tests/Unit/TradingBots/BotScheduledActionTriggerBindingTest.php:19`
- `Application/tests/Unit/TradingBots/BotScheduledActionTriggerBindingTest.php:38`
- `Application/tests/Unit/TradingBots/BotScheduledActionTriggerBindingTest.php:54`
- `Application/tests/Unit/TradingBots/ScaleInProtectionRecoveryTest.php:140`
