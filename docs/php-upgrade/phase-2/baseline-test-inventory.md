# Checkpoint 4 source test inventory

The [method inventory](evidence/checkpoint-4/source-test-methods.tsv) records the class, declared method, source line, candidate profile, class-level dependency markers, provider reference, Phase 1 membership and disposition. Static discovery read the checked-out sources and inventoried `Unit`, `Feature`, `Browser`, `Performance`, and `Isolation`. It did not execute providers, bootstrap Laravel, or enumerate PHPUnit's runtime test suite.

| Suite | Files with test declarations | Declared methods | Methods with provider markers | Disposition |
|---|---:|---:|---:|---|
| Unit | 156 | 1,091 | 25 | Blocked by missing Sandbox selection |
| Feature | 188 | 1,366 | 15 | Blocked by missing Sandbox selection |
| Browser PHP | 1 | 16 | 0 | Dusk and `Tests\DuskTestCase` absent |
| Performance PHP | 1 | 7 | 0 | Separate application/database lane, missing Sandbox selection |
| Isolation qualification | 7 | 10 | 1 | Prior Checkpoint 3 controls, outside CP4 application totals |

`phpunit.xml` selects Unit and Feature. Method discovery recognized `test…` names and PHPUnit annotations or attributes. Provider counts identify declarations with provider references, rather than expanded test IDs. Browser JavaScript does not use PHPUnit and is counted by script. Methods inherited at runtime and dynamic datasets remain unverified without a guest discovery command. An old historical result was used only to reconcile Phase 1, not to assign a current test disposition.

### Candidate profiles

| Profile | Source count | Evidence and disposition |
|---|---:|---|
| A, database-independent candidate | 450 PHP methods | No explicit shared Laravel harness or known database/queue markers. Review direct constructors and file-based requirements before scheduling. |
| B, SQLite candidate | 1,406 PHP methods | Includes the seven performance methods. SQLite test traits, explicit fixtures or ordinary database use. Review migration and SQL semantics before scheduling. |
| A/B requires review | 409 PHP methods | Boots Laravel but lacks an explicit DB-use marker. A controller, observer or helper can still reach the database. |
| C, MariaDB-specific | Unverified | 84 default-suite methods inherit a class-level MySQL/locking/JSON marker. These are review leads, not 84 confirmed MariaDB cases. Some use SQLite JSON shims or test emitted MySQL grammar. Match each actual semantic requirement before assigning a batch. |
| D, infrastructure candidate | 199 PHP methods | Queue or scheduler markers. Some use fakes or source assertions. Require runtime backend review before assigning the Redis profile. |
| E, Dusk | 16 PHP methods | Dusk unavailable. |
| A/E, JavaScript harness | 12 scripts | Five VM tests, two standalone Playwright fixtures, five app-targeted Playwright scripts. [Browser assessment](browser-baseline-report.md) |
| F, external | Separate scripts | External DEMO/testnet operations are not PHPUnit cases and are excluded by authorization. |

Dependency tags can overlap. The default PHPUnit suite has 145 methods in classes with migration markers, 21 with transaction markers, 1,397 with SQLite markers, and four with child-process markers. These figures prioritize review and do not assert resource use for each method. No explicit real Redis test was located in Unit/Feature by the inspected call and configuration markers. The CP3B.4 Redis probe is in the separate Isolation directory.

### Other entry points

- `Application/playwright-workflow.mjs` is an application-targeted workflow using `APP_URL` or the ordinary app hostname. The npm copier script calls the existing `TradingExecutionTest.mjs` and is an alias, not an additional test case.
- `Application/scripts/testing/RunMultiExchangeTests.ps1` and `RunTradingRegressionGate.php` select existing PHPUnit classes. The other `scripts/testing` source and deployment checks and live-capable diagnostic scripts are separate from PHP test totals. Standalone DEMO/testnet examples include `RunTradingDemoTradeAcceptance.php`, `RunAutomaticSlTpDemoAcceptance.php` and `CollectTradingTestnetEvidence.php`. [Execution entry points](controlled-test-execution-boundary.md)
- The root and application Composer manifests declare no test script. Installed metadata contains PHPUnit and no Pest or Dusk package. No repository CI test workflow was found. Backup copies, package tests and generated Playwright outputs are outside the application source census.
