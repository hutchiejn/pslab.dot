# Reviewed source baseline SHA-256 (historical)

The reviewed base is `pscriptlab-phase13-audit-current.zip` plus the later supplied durable recovery audit patch, NOT a copy freshly downloaded from the user's current working directory. A mismatch must prompt code review; don't silently overwrite the working project.

| File | SHA-256 |
|---|---|
| `app/Services/TradingBots/SlTpIsolatedCloseExecutionAuthority.php` | `c3ff6c9ccb13808966a127854c577b6e2824bb4da55e9d119bd6f333f0a2845c` |
| `app/Services/TradingBots/SlTpExecutionIsolation.php` | `088185ef7cf0ca873a1e60d0a28cd4fa78786afff3a2ad492cfd25a31ad5abae` |
| `app/Services/TradingBots/SlTpIsolatedEvaluationDispatch.php` | `2567d3717803e812c0a7da55f257f6c6e59e5c401fc1c61cf4e20be418313da5` |
| `app/Services/TradingBots/SlTpIsolatedQueueWorkerGuard.php` | `024a67ca317973f0b1028ad06d2c2a768f494979fbf7ceb508627aacf3e3fce5` |
| `app/Services/TradingBots/SlTpIsolatedQueuePayloadBuilder.php` | `65b08d087ca1046f1835a9aa0bbd1de318c4e5a59983a41ea395ab57f05a9980` |

Only the always-deny exchange authority file is **actively hash-checked** by the Windows preflight; others are informational because the working source may have legitimate newer changes. A file hash is a textual integrity aid, not proof of safe runtime configuration or exchange state.
