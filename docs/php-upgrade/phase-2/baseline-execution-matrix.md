# Checkpoint 4 execution matrix

| Profile | Executed | Outcome | Duration |
|---|---:|---|---|
| A, database-independent | 0 | Missing approved guest discovery and application selection | — |
| B, SQLite | 0 | CP3 safety lane exists. Application batch selection missing. | — |
| C, MariaDB | 0 | CP3 safety lane exists. Application batch selection and engine-sensitive method classification pending. | — |
| D, infrastructure | 0 | CP3 queue/Redis/cache/scheduler probes verified. Application batch selection missing. | — |
| E, browser and end to end | 0 | App-origin and fixture server selection missing. Dusk absent. | — |
| F, external sandbox | 0 | Requires separate authorization and infrastructure | — |

Of 2,480 PHP application methods identified in source, 2,464 are held by the missing baseline launcher selection and 16 require Dusk. The 12 auxiliary JavaScript scripts are counted separately. Some of the 2,464 also need input assets, database semantics or external-double review. No CP4 assertion was attempted and no application test receipt exists. [Inventory](baseline-test-inventory.md) · [Runner blocker](baseline-failure-register.md)
