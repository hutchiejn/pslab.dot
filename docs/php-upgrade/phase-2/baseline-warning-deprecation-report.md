# Checkpoint 4 warnings and deprecations

No application tests ran. Unique warnings and deprecations, their trigger cases and occurrence counts are unmeasured for Checkpoint 4. The pinned PHP version probe ran without loading Laravel. Phase 1 source lint and its selected PHPUnit runtime run measured separate surfaces. The previously observed PHP 8.4 Sanctum nullable-parameter deprecation remains historical and belongs to the later compatibility investigation. No PHP 8.4 or 8.5 runtime was invoked for Checkpoint 4. [Historical baseline](../baseline-test-report.md)

The approved baseline entry should export PHPUnit's test event log, stderr and native diagnostics with deprecation and warning displays enabled. Reconcile first-party and dependency occurrences by message, location and trigger when those artifacts exist.
