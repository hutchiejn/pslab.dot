# Synthetic safety check results

These are the actual observations and the unrun acceptance cases from Checkpoint 3B. Status `PASS` applies only to the listed individual observation. There was no app-level smoke or suite run.

| Check ID | Resource | Test scenario | Expected result | Actual result | Evidence type and reference | Status |
|---|---|---|---|---|---|---|
| B01 | PHP binary | Read approved host executable version with `-n -v` | 8.3.30 and no app boot | 8.3.30 observed | Configuration/version check | PASS |
| B02 | VM egress | Guest with networking disabled | No active NIC, default route or non-loopback address | All three counts zero | Infrastructure, mapped JSON | PASS |
| B03 | VM local doubles | Connect to synthetic guest TCP listener | Guest local loopback succeeds | Connected | Infrastructure, mapped JSON | PASS |
| B04 | Child process | Guest starts unprofiled PowerShell child | Child discovers no default route | Exit 0 | Process/network, mapped JSON | PASS |
| B05 | Direct Artisan gate | Inspect order of host CLI bootstrap and test selection | Unsafe test invocation can stop before providers from approved test-only files | Parent boots Laravel before Collision/PHPUnit | Failed pre-bootstrap design gate, verified by source; never invoked | FAIL |
| B06 | Runner entry | Start application runner in guest | Starts only with verified inputs | Runner not implemented | Blocked by B05 | BLOCKED |
| B07 | Environment/credentials | Effective app values and synthetic keys | Testing context with no ordinary credential sources | Not run | Blocked by B05 | BLOCKED |
| B08 | DB config rejection | Missing config, unexpected driver/URL/host/name | Fail before provider boot | Not run | Blocked by B05 | BLOCKED |
| B09 | DB secondary and cache | Synthetic unsafe secondary connection or config cache | Reject before access | Not run | Blocked by B05 | BLOCKED |
| B10 | Direct PHPUnit | Normal XML and explicit failure from unsafe path | Refusal before application load | Not run | Blocked by B05 | BLOCKED |
| B11 | SQLite | Initialize and read disposable DB | Expected driver/path, fixture read | Not run | Blocked by B05 | BLOCKED |
| B12 | MariaDB | Initialize isolated instance/schema | Verified loopback and restricted account | Not run | Blocked by B05 | BLOCKED |
| B13 | Queue/failed jobs | Explicit database queue and unsafe named target | Writes remain private, invalid target denied | Not run | Blocked by B05 | BLOCKED |
| B14 | Scheduler, cache, Redis | Fake clock, locks, named stores and safe flush | Private intended resources only | Not run | Blocked by B05 | BLOCKED |
| B15 | Exchange | Deterministic fixture through fake adapter | Synthetic response, no outbound connection | Not run | Blocked by B05 | BLOCKED |
| B16 | Stripe | Synthetic event and substituted client | Deterministic result, network denied | Not run | Blocked by B05 | BLOCKED |
| B17 | HTTP fakes | Expected response and unmatched call | Expected result and explicit local failure | Not run | Blocked by B05 | BLOCKED |
| B18 | Independent clients | Synthetic SDK/cURL/streams and child egress checks | Unexpected network access fails | Not run | Blocked by B05 | BLOCKED |
| B19 | Browser | Guest-only local synthetic URL and outside-origin denial | Local success and failed unexpected destination | Not run | Blocked by B05 | BLOCKED |
| B20 | Filesystem and sessions | Expected scratch activity and invalid target | Reject unapproved destinations | Not run | Blocked by B05 | BLOCKED |
| B21 | Mail and broadcast | Local fake and unexpected outbound notification | No external recipients/transport | Not run | Blocked by B05 | BLOCKED |
| B22 | Egress edge cases | DNS, IPv6 canary, redirect/proxy and browser worker | Denied outside allowlist | Not reached. B02 checks route presence only. | Full enforcement evidence pending | UNVERIFIED |

**22 checks or acceptance cases:** 4 PASS, 1 FAIL, 16 BLOCKED, 1 UNVERIFIED. Four observations passed in the host/guest probe. The failed gate is a source-verified ordering conflict rather than a runtime test against a potentially unsafe target. The guest probe took about **87.1 seconds** from config write to evidence. No database profile or app-level resource was verified. [Network evidence](network-isolation-report.md)

## Artisan guard retest

B05 was retested after approval using PHP 8.3.30 with `-n` and a temporary copy of `Application/artisan`. The copy's only autoload file printed a sentinel and exited 42. There was no app bootstrap or real vendor autoload.

| Check | Cases | Expected | Actual | Status |
|---|---:|---|---|---|
| B05-R1, direct test rejection | 16 | Exit 1 with refusal and without reaching the sentinel | All 16 met both conditions | PASS |
| B05-R2, ordinary passthrough | 10 | Reach stub autoload and exit 42 | All 10 reached the sentinel and exited 42 | PASS |

Rejected cases covered the ordinary command, case and prefix variants, PHPUnit-style arguments, leading global flags, separated/inline/duplicate environment options and an option delimiter. Passthrough included ordinary commands, `test` used as a later argument and a non-test command selecting an environment named `test`. The 26 synthetic processes took about 1.4 seconds. No app or PHPUnit suite was run.

## CP3B.1 Sandbox retest

The verification launcher stages only the pinned PHP binary, limited runtime libraries and the checked-in test entry points. It uses `-n`, a clean synthetic environment, an in-memory SQLite database and distinct sentinels for Composer and application boot. `Verify-Sandbox.ps1` defines the expected exit and output for each test and records the exact invocation and result in the generated JSON. [Reproduction](isolated-test-runner-guide.md#evidence-procedure-used)

The first guest run returned launcher exit 1 with 44 passing assertions and one incorrect fixture expectation. The installed Symfony parser showed that `--env= testing test` selects `testing` as the first command. `--env= test` selects `test`. The runner now checks both cases with their actual classifications. The next launch timed out while the first Sandbox remote session was still attached. The host launcher was updated to detect an existing session and close only the remote session it started.

| Check ID | Scenario | Expected | Actual | Status |
|---|---|---|---|---|
| B01–B04-S1 | Actual guest network and PHP process prerequisites | No active network adapter, default route or preferred non-loopback address. Local loopback available, reserved-address attempt denied from a PowerShell child. Pinned x64 PHP with no INI and disposable SQLite read. | All conditions met. Guest executable hash matched the host pin. SQLite returned `1`. | PASS |
| B05-S1 | 27 refused invocations, including 17 Artisan argument forms, a flag-only launch, invalid IDs and profiles, cached config, and three guarded test entry points | Exit 1 before either sentinel | All 27 met both conditions | PASS |
| B05-S3 | 17 ordinary Artisan argument lists and 2 approved guest bootstraps | Reach both sentinels, preserve arguments and return the fixture exit 42 | All 19 matched | PASS |
| B05-S2 | Explicit PHP and Artisan paths, alternate host working directory, `--env testing tes` | Exit 1 before autoload | Exit 1 with the isolation refusal from the temporary copy | PASS |
| B10-S1 | Actual PHPUnit 10.5.64 using the project XML with an inert plain `TestCase` and synthetic flag | Refuse before the fixture writes its marker | Exit 1 and absent marker | PASS |
| B10-S2 | Actual PHPUnit 10.5.64 without configuration using the same harmless fixture | Refuse the unsafe alternate entry | Exit 0, one assertion and a marker written only inside the temporary directory | FAIL |
| B12 | Effective Laravel MariaDB profile | Disposable database identity and boot validated | No MariaDB launch | BLOCKED |
| B18–B19 | Independent application SDKs and actual browsers | Runtime outbound denial on every path | No SDK or browser used | UNVERIFIED |

The PHPUnit probe directory was `%TEMP%\pslab-phpunit-probe-3a0e327a1d0a4eaa9311fcdb41c5ddbf`. It used the installed PHPUnit executable, a copy of the project XML and an inert test body. The full suite, real application providers, live integrations and production resources were outside the probe.

The final guest launcher exited 0 after **46 of 46** fixture assertions in 16.0 seconds of guest verification and about 34.7 seconds from staging to evidence. The three host fixture invocations add two passes and one failed gate, for **48 passes and 1 failure** across 49 targeted invocations. The prerequisite probes, lint and historical attempts are recorded separately. Both application database profiles remain unqualified. Evidence is in `%TEMP%\pslab-safety-d21c1bf9a715434a844201ba7279cc2c\evidence\result.json` with SHA-256 `CB45C0BD5F906E03331409385E2EE8E4A3674FA3C8AFCE1A640AF29AA3031035`.

## Controlled application Sandbox qualification

The revised acceptance scope treats the previous inert `--no-configuration` fixture as unsupported standalone execution. It still requires the actual Laravel test harness to refuse an unsafe configuration even when PHPUnit skips the project XML.

The host launcher refused both an extra `--full` argument and a synthetic PATH without `python.exe`, each with exit 1 before Sandbox launch. The payload scanner refused unreviewed token-shaped strings in the Telegram test source before starting the guest. The reviewed strings were existing synthetic test values. The staging manifest now matches the exact fixture fingerprints, and unexpected future matches remain a preflight failure.

The first application Sandbox attempt passed archive integrity, 15 source and runtime fingerprints, the prohibited-path checks, the input share write refusal and all 46 Artisan fixture invocations. Laravel 10.50.3 ran one synthetic PHPUnit 10.5.64 test with 20 passing assertions. The application runtime prerequisite failed because PHP reported that Intl could not load with `icuio72.dll` missing from the package. The launcher returned nonzero and stopped before the remaining application checks. The pinned EnvKit runtime inventory identified that DLL as required. It was added to the allowlist and the runner was restarted. The first result is in `%TEMP%\pslab-safety-1074560ce1f34a278a9949bcc7d58c57\evidence\result.json`.

The next run passed the real Laravel and PHPUnit checks and verified the cURL/Guzzle boundary. The Chromium check did not recognize its network error. The probe now records the exact failure and HTTP status. A fresh guest replay verified the sanitized archive and each original member hash before replacing only the diagnostic probe. Host layout, binaries and isolation settings were identical. The fixed probe confirmed Chromium returned `ERR_INTERNET_DISCONNECTED` and received no HTTP response.

| Check | Runtime result | Status |
|---|---|---|
| Synthetic Artisan and guard fixtures | 46 invocations verified pre-autoload refusal, approved fixture pass and ordinary argument preservation | PASS |
| Application archive and source | 17,303 archive members, archive SHA-256 matched, 15 selected guest member hashes matched | PASS |
| Guest files and host mapping | Ordinary env, cached config, SQL export and upload paths absent. Read-only write probe failed safely. Host repository unmapped. | PASS |
| Laravel harness and installed dependencies | PHP 8.3.30, Laravel 10.50.3 and PHPUnit 10.5.64. Actual Laravel boot and disposable SQLite query in one synthetic test with 20 assertions. All 167 installed package versions matched the application lockfile in the host inventory. | PASS |
| Actual unauthorized PHPUnit harness | Project XML with invalid marker refused. The same Laravel test also refused through its factory when XML was skipped. Both exited 1. | PASS |
| Guest network, clean child environment and direct clients | No active adapters, default routes or preferred non-loopback addresses. Guest loopback worked. Child PowerShell, direct cURL and Guzzle could not reach the reserved address. Injected proxy variables were absent from the tested children. | PASS |
| Chromium | Guest-only profile started empty. Guest-local HTTP worked. External canary navigation returned `ERR_INTERNET_DISCONNECTED` without an HTTP response. | PASS |
| Launcher refusal | Host launcher failed on `--full` and on missing Python, before launching a guest. Active-Sandbox guard preserved the existing session in a separate negative check. | PASS |

The final CP3B.1 guest run passed 46 fixture cases and eight application checks in 42.6 seconds, with exit 0. Earlier failed attempts and host prerequisites are recorded separately from that final 54-check count. No application regression or actual browser regression test was selected. Evidence is in `%TEMP%\pslab-safety-903b2e52ec324dc8a709c001aa01e557\evidence\result.json`, SHA-256 `4249F4854819253C5EA5A49E757613E6344B6CDDA1A51E21F00E13D9BE057C4A`. The two guest settings preconditions and grouped child transport outcomes are also logged in the same file.

## CP3B.3 disposable MariaDB

| Check | Outcome | Status |
|---|---|---|
| Missing MariaDB profile | Actual Laravel factory refused before provider initialization | PASS |
| Guest provisioning | A fresh initialized data directory, owned loopback listener and isolated PDO instance validation completed. An account and two empty synthetic schemas were created for the privilege check. | PASS |
| MariaDB behavior | Laravel's synthetic test returned exit 0 in two fresh guests. Each run logged nine assertions covering scoped access, engine version, DECIMAL, JSON, foreign keys, transactions and concurrent row locks. | PASS |
| Runner completion | The guest exported `MariaDB guest verification complete` and the passing PHPUnit event log. It did not export `result.json`. Changing MariaDB teardown and testing a direct final publish both left the receipt absent. | FAIL |
| Later safety gates | CP3B.4–CP3B.7 stopped at the CP3B.3 completion failure | BLOCKED |

The latest complete default-mode receipt recorded 46 fixture and 10 application checks, all passing. That fresh guest replay after separating the diagnostic MariaDB mode ran for 38.6 seconds and returned exit 0. The receipt is `%TEMP%\pslab-safety-05b9cc9634c44820ba938f8d9dee5dbe\evidence\result.json`, SHA-256 `9A95A06499606982EF2B7C82212055C3376E22381DA81ADB8A8F4001C115C07F`. The final host argument check again rejected `--full` with exit 1.

The separate CP3B.3 diagnostic event log and stage marker prove the database probe's outcome. The host runner completion gate failed for MariaDB and its completed runner exit remains unverified. In `%TEMP%\pslab-safety-0970c7e9c4664f51a1c9a5ed5eb5c677\evidence`, `maria-events.txt` has SHA-256 `9EB85A8085E1EA0D7737804A8C1FADF91317B4BBD03C24E4BD4FA9CFD2B450CD` and `database-stage.txt` has SHA-256 `AB80887029291B69C88264D0E0152E6D872B1F5F061B239863D4B10C9CB2DC8E`. The last guest and its disposable resources were closed after the evidence was retained.

### Receipt handoff remediation

The production-independent diagnosis reproduced the missing receipt on Windows PowerShell 5.1.26100.9818. The process wrote a marker before `ConvertTo-Json`, then stayed in serialization beyond an 8-second limit when the receipt included `@(Get-Content -Tail ...)` from a synthetic log. The marker after serialization was absent. PowerShell reported `PSPath`, `PSParentPath`, `PSChildName`, `PSDrive`, `PSProvider` and `ReadCount` on the original strings. With the same content read as plain strings via `[IO.File]::ReadAllLines`, the same script exited 0 and wrote its JSON. The MariaDB listener check added the same provider-decorated text shape to the original receipt. This accounts for the independent PHPUnit log and completion marker arriving while the final receipt stalled before writing. The corrected field uses `[IO.File]::ReadAllText`.

The fixed handoff passed nine host fixture cases for success, actual nonzero status propagation, separate cleanup failure, missing and malformed results, partial-file visibility, stale ID, missing fields, inconsistent status, and a different artifact. A tenth case passed through a real offline Windows Sandbox using inert files. The guest delayed export, published the receipt and immediately exited the script. The host validated the receipt and all artifact hashes before it closed the guest. The mapped-folder case is in `%TEMP%\pslab-handoff-305b7fb5d2ae4f05aa8bb033c4f567ed\guest`. [Reproduction](isolated-test-runner-guide.md#receipt-handoff)

The first corrected MariaDB run delivered a valid failure receipt. `ReadAllText` could not read the actively redirected server log, so the launcher failed before the database test and reported completed database process cleanup. The log is now read as plain text after the process stops. This failure receipt is `%TEMP%\pslab-safety-9758aace02ae42669d6e3a3853e50ed2\evidence\result.json` with SHA-256 `AD2045E6702CF162F2BD57A560B024A29AB268736D264D7DEA23FE07E4424BB5`.

The corrected MariaDB replay reused the screened archive after checking its original hash and every member digest, overlaid the corrected test-only scripts, and launched a fresh offline guest with the same host validator. It returned exit 0 after 52.7 seconds of guest verification. The host validated 46 fixture checks and 15 application checks, the execution ID, profile, timestamps, completion marker and all four artifact hashes. JUnit and the PHPUnit event log matched the receipt's actual exit 0, one test, nine assertions, zero failures and zero errors. MariaDB process and profile cleanup completed. The receipt is `%TEMP%\pslab-safety-5d3b6963b6a14976af78e248201ec597\evidence\result.json`, SHA-256 `F3F63B115726A9ED4DFD4BABB8244EFB7EB77803A20A2063E63572B3FB207E96`.

After CP3B.7, the checked-in `Run-SafetyChecks.ps1 -VerifyMariaDb` rebuilt and screened the payload, then repeated the same fixed selection. The host returned exit 0 with 61 passing checks, one PHPUnit test and nine assertions, zero failures and errors, four validated artifacts, and completed database cleanup. Guest verification took 51.2 seconds. No Windows Sandbox session remained after validation and host shutdown. Final receipt `%TEMP%\pslab-safety-2fc3f8d81e7a43228267e6f8187e91ee\evidence\result.json`, SHA-256 `290638A24BE3D16EC54D9200CA89EFA371F66058BE87AE3A4CBF4308F069D6FF`. An additional host-only check verified that a guest active at the end of payload staging prevents a second launch.

The shared receipt path was revalidated with the default SQLite selection in a fresh guest using its prepared payload. It returned exit 0 with 46 fixture checks and 10 application checks. The receipt is `%TEMP%\pslab-safety-0fed7a313eff4939adcdd89de1aaf2f2\evidence\result.json`, SHA-256 `890836B25AC9F910E9A8E7927F8F2E7A321761D1CBBE9652BFDBEFCDBE8A3927`.

## CP3B.4 queue, cache and scheduler resources

The test harness pins the default sync queue, array cache and array session. It points the explicit database queue, failed jobs, batches and named database cache/locks at the already approved SQL connection. It removes remote queue/cache drivers from the ordinary guest profile. The Redis diagnostic permits only a guest-owned loopback server and a run-local generated password. It uses separate Redis databases for queue data and the cache. Existing case-specific mocks and queue dispatch code were preserved.

The guest exercised sync and direct handlers, database queue chaining and batching, retry reservation and failed-job persistence, cache isolation and scheduler mutex competition. The SQL probe passed 20 assertions. The runner refused missing Redis provisioning, verified socket ownership and then passed the 30-assertion Laravel Redis probe, including explicit dispatch and a cache flush that left queue database data unchanged. The full check set passed 60 checks in 42.2 seconds with exit 0. Receipt `%TEMP%\pslab-safety-e4a900f4993c42d7881311ea8b6b7b07\evidence\result.json`, SHA-256 `645692CB9B9ED072D43C4256824C3BEDEE7A552D6AE2F7AB5AF7F7351D0530E2`.

The diagnostic reuses EnvKit Redis 8.8.0 and stages PhpRedis 6.3.0 in the disposable guest only. The host installation and Composer graph were untouched. [Official PHP extension package](https://pecl.php.net/package/redis/6.3.0/windows)

## CP3B.5 external transport doubles

Three synthetic tests passed with 24 assertions, covering the five injected futures adapter transports, Laravel HTTP and Telegram fakes, Stripe SDK request refusal and decoding, and unmatched Guzzle calls. The host validated the CP3B.5 receipt with exit 0 and 57 passing checks. An earlier run refused completion when the fixture tried to resolve exchange settings through an unseeded database. The verified replay supplies a deterministic settings double and synthetic endpoints, while retaining the real adapter and SDK parsing paths. Receipt `%TEMP%\pslab-safety-d07810e550374c74a222516d07adac70\evidence\result.json`, SHA-256 `BE97A28F59E1AD1D116A89DEB232DBA201DC50D1AD282E85C7ED4ED53BEA72E3`. [Transport scope](external-service-isolation.md#cp3b5-synthetic-qualification)

## CP3B.6 extended process egress

The host validated receipt exit 0 for the fixed extended network selection. The existing guest network checks passed, along with controlled loopback, IPv4 and IPv6 refusal, an external proxy canary, redirect denial, and a queued PHP child. Chromium and its worker each reached their own guest-loopback fixture and could not reach the reserved destination. The external navigation had no HTTP response. [Complete evidence](network-isolation-report.md#cp3b6-application-process-evidence)

## CP3B.7 credentials, storage and local delivery

Two synthetic PHPUnit tests passed with 50 assertions. The guest harness confirmed absence of ordinary environment files, cached configuration and common provider credentials. Synthetic identity and session state used guest-local resources. Laravel's array mail transport retained the synthetic message and the notification fake recorded its recipient. Explicit SMTP and unnamed remote object storage were refused. Local, public and direct storage created, read and deleted disposable markers under the guest root. A named S3 test double worked on a guest-local disk after the real driver had been refused. The host validated 57 passing checks with exit 0 in 42.1 seconds. Receipt `%TEMP%\pslab-safety-083fb6d0492e4de3abb841864345b5e3\evidence\result.json`, SHA-256 `874A4263877EBFCC82699FA52C6194EACA7584D653F2455072600D6F3EB00B50`.

Provider-specific business paths, actual application browser regressions and production runtime parity remain outside this evidence. The runner never selected the complete suite.

| Final verification selection | Passing grouped checks | Failed checks in accepted replay |
|---|---:|---:|
| Result handoff fixtures | 10 | 0 |
| SQLite boundary and shared handoff | 56 | 0 |
| MariaDB profile and receipt | 61 | 0 |
| Queue, cache and scheduler | 60 | 0 |
| External transport doubles | 57 | 0 |
| Network boundary | 56 | 0 |
| Credentials, storage and delivery | 57 | 0 |
| **Total** | **357** | **0** |

The totals count the repeated preflight and fixture checks in each accepted selection. Individual PHPUnit assertions are nested in these results. Earlier failed attempts remain listed with their resolutions. Checkpoint 4 was held, and production parity and business regression results remain unverified.
