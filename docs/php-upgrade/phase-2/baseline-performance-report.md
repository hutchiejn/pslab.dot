# Checkpoint 4 performance baseline

Application suite duration, per-case timing, peak memory, database comparison and business browser timing are unmeasured because the runner has no approved baseline selection. The earlier Phase 1 PHP 8.3.30 subset recorded 113 cases, 311 assertions, 0.333 seconds and 26 MB. Its timing is historical. The Checkpoint 3 MariaDB receipt records 51.2 seconds of guest verification for a different scope. It is not a business performance measurement. [Historical subset](../baseline-test-report.md) · [Historical receipt](evidence/checkpoint-4/checkpoint-3-reference/result.json)

Capture separate wall-clock staging/guest startup, database setup, PHPUnit execution, and evidence export/cleanup timings after the baseline mode exists. Use native JUnit timings for slow cases and the process peak memory where available.
