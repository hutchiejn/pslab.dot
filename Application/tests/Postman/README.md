# TradingView webhooks in Postman

Run from the repository root on Windows with Node.js and the EnvKit PHP 8.5.13 runtime.

```powershell
npm.cmd exec --yes --package=newman@6.2.3 -- node Application/tests/Postman/RunTradingCollection.mjs
```

The runner generates a Postman collection from the rendered bot setup templates, starts the isolated Laravel fixture, runs Newman, and saves the collection and assertion report in the displayed output directory. Use `--output=<directory>` to choose where to save them or `--format=adaptive`, `--format=native`, or `--format=strategy` to run one format.

To run in the Postman desktop app, start a fresh fixture.

```powershell
node Application/tests/Postman/RunTradingCollection.mjs --serve
```

Import the printed collection and environment files, select the disposable environment, and run the collection in order. Restart the fixture and import its new environment before rerunning a stateful sequence. The fixture deletes its SQLite database and environment file on shutdown. Set `PSLAB_QA_PHP` to the full path to a compatible PHP executable if needed.

Each alert runs against the real Laravel webhook route with simulated TradingView placeholder values. The collection checks the HTTP response, drains the isolated database queue, and verifies order side, reduce-only behavior, position direction, scale-in size, and replay deduplication where applicable. The fixture uses simulated fills, credentials, and exchange accounts.

The repo also has a separate browser regression for manual trading, Scheduled Actions, SL/TP, copier flows, and close reconciliation.

```powershell
node Application/tests/Browser/TradingExecutionTest.mjs --local
```
