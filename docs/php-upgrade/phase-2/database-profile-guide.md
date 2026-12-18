# Disposable database profile guide

**The guest SQLite in-memory profile passed the application bootstrap and pre-provider verification.** The ordinary EnvKit database stays outside the test boundary. MariaDB requires an independently provisioned guest data directory, loopback listener and restricted account. The launcher selects only synthetic profile checks.

| Profile | Planned resource | Proof before first database access |
|---|---|---|
| SQLite | One memory database per PHP process plus an explicitly allocated guest-private file where browser/process integration requires persistence | Confirm clean app environment, URL absent, effective driver SQLite, expected in-memory or canonical scratch path, isolated named connections and foreign-key mode. Compare guard results before any provider boot. |
| MariaDB | A disposable MariaDB instance inside the disconnected guest with guest-only loopback or validated local socket, per-run schema and restricted synthetic account | Verify instance, bound address/socket, grants, empty disposable data root and synthetic provenance. Before approved schema setup, prove the selected endpoint is the guest instance and no external paths are reachable. |

Profile switching must not reuse config/route caches, data directories or queue and cache tables across test attempts. Track schema, JSON behavior, transactions, row-level locking and exact decimal outcomes on MariaDB. Validate where SQLite uses a test-only schema. Neither profile establishes production parity until production engine/version and configuration evidence is obtained. Use the [DB assessment](database-isolation-report.md) for source evidence and the [verification checklist](isolation-verification-checklist.md) for positive faults and safe rejection cases.

### CP3B.2 pre-provider validation

The environment preflight refuses inherited DB host, port, credentials, socket, URL, cached configuration overrides and application base overrides in the process, server or environment bags. `DatabaseGuard` checks resolved SQLite settings in Laravel's `LoadConfiguration` completion event, before `RegisterProviders` in the installed kernel sequence. It refuses unexpected named connections, unsafe defaults and read/write overrides, then removes dormant SQL drivers from the SQLite lane. The browser fixture also requires a guest-private path and shares the pre-provider check.

The fresh application guest passed the SQLite `SELECT 1` and one Laravel harness test with 21 assertions. It separately rejected an inherited DB host, then passed eight resolved-configuration fault cases with 16 assertions. Each fault case supplied a provider registration failure sentinel and expected the specific guard error before registration. The original post-boot guard remains in place as a secondary check. Evidence is in `%TEMP%\pslab-safety-71e0ebd3126341f28b16c20fcee3892d\evidence\result.json`, SHA-256 `D3BB293928F811D6BF08695B3A807332F365720CB4A093E32BC5FE540CA66BE9`.

Rollback removes only the test-only factory hook, database guard and synthetic probes added in this phase. Retain the CP3B.1 isolation preflight and use the prior runner configuration. The fixture database lives in memory, and the guest closes at the end of the run.

### CP3B.3 MariaDB provisioner

The diagnostic `-VerifyMariaDb` option stages the binaries and system initialization files of the pinned EnvKit MariaDB 11.8.2 distribution. It excludes the ordinary `data` directory, server configuration and account state. Guest initialization uses a new data root, a generated password and an ephemeral private loopback listener. The launcher verifies the server's executable ownership, loopback address, version, port and data root before installing the restricted synthetic schema. The app resolves the profile from a guest-local run manifest. The manifest, server and data are disposed with the guest.

The first MariaDB initialization failed because the Windows installer executable calls `mysqld.exe`, which was absent from the guest payload. That run verified the Laravel test harness refused a missing MariaDB profile. The packaged alias was added from the same EnvKit distribution. Bounded initialization then succeeded. A fixture using the installed PHP PDO driver verified the running server identity and provisioned the synthetic schema. The actual Laravel test passed nine assertions covering its selected schema and version, DECIMAL, JSON, foreign keys, row-lock conflict, rollback and restricted access to a separate guest schema. The guest's retained stage marker records that the application check passed.

**CP3B.3 is qualified for the synthetic database checks.** Earlier MariaDB runs passed PHPUnit but stalled while serializing the completion receipt. The corrected fresh replay delivered a validated exit-0 receipt, one test with nine assertions, and completed process and profile cleanup. The default command selects SQLite, and `-VerifyMariaDb` selects the fixed MariaDB probe. [Receipt evidence](synthetic-safety-check-results.md#receipt-handoff-remediation)

To remove the provisional diagnostics, remove the `-VerifyMariaDb` runner selection, optional MariaDB payload, and the MariaDB-specific `selectedBeforeProviders` branch. Restore the SQLite harness call directly. Remove `maria-setup.php`, `MariaBoundaryProbeTest.php` and `Verify-DatabaseProfiles.ps1`. Keep the qualified CP3B.1 and CP3B.2 controls.

