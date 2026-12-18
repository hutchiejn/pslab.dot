# Regression coverage inputs for Checkpoint 5

Checkpoint 5 remains held. These are existing evidence gaps carried forward from the [Phase 1 regression checklist](../regression-testing-checklist.md) and the current source inventory.

| Priority | Regression surface | Current evidence | Required evidence later |
|---|---|---|---|
| Critical | Orders, closes, retries and duplicate execution | Local test classes and prior isolation transport probes | Approved application cases, precise inputs and duplicate outcomes under correct DB/worker profile |
| Critical | Subscription renewal, Stripe webhooks and payment errors | Existing billing classes and a synthetic SDK decoding probe | Actual business-path tests with local doubles and replayed events |
| Critical | Payout contention and financial persistence | Phase 1 source risk and existing affiliate unit/feature paths | Two-connection contention and exact decimal behavior with synthetic fixtures |
| Critical | Explicit queues, scheduled actions and worker state | CP3 SQL/Redis worker and mutex verification | Application job ordering, failure/retry, lock ownership and cutover evidence |
| High | Auth, permissions, sessions and browser flows | Existing tests and qualified isolated Chromium transport | Guest-local application flow, synthetic identities and role matrix |
| High | Legacy payment/storage/providers | Existing source inventory and transport containment | Per-provider synthetic contract or manual verification |
| High | Installer, uploads, history imports and reporting | Existing source and focused test classes | Guest-local files and data, migration and render coverage |
| High | Runtime and release parity | PHP and dependency inventory, historical isolated subset | Complete baseline then approved target-runtime comparison and rollback verification |

[Functionality mapping](functionality-test-coverage-matrix.md) · [Blocked baseline](full-baseline-test-report.md)
