# Checkpoint 4 failure register

| ID | Classification | Evidence and impact | Required remediation and verification |
|---|---|---|---|
| CP4-INF-01 | Critical infrastructure limitation | `Run-SafetyChecks.ps1` only dispatches Checkpoint 3 modes. All PHP application tests are held before launch. | Add one explicit baseline mode on the existing runner and verify guest discovery, fixed profiles and artifact receipts including a normal test failure. |
| CP4-INF-02 | Browser environment limitation | `AccessStatusCenterTest` depends on Dusk and a `Tests\DuskTestCase` class absent from the application. Browser methods cannot load. | Qualify the existing test harness and browser driver through a separately reviewed change. Preserve browser assertions. |
| CP4-INF-03 | Browser infrastructure limitation | Existing Playwright app flows can target the ordinary host app or spawn PHP, workers and a browser by PATH. CP3 qualified a fixed inert loopback probe only. | Pin the guest-only paths and review each existing script's fixture DB, worker, auth and browser requirements before running it. |

There were no current application assertion failures to classify. Phase 1's earlier failure identities remain historical and unreproduced here. Source inspection found `ProductionCriticalRemediationTest::test_phpunit_is_pinned_to_a_dedicated_testing_database_and_has_runtime_guard` still asserts MySQL and a named test database in XML. The current XML delegates DB selection to the qualified test harness and leaves both variables commented. This is a likely test-configuration contract conflict, pending guest execution and cause verification. [Historical results](../baseline-test-report.md#historical-failure-identities)
