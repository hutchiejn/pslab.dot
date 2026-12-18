# Isolation verification checklist

**Design only.** Run these checks only after test-only implementation and each probe have been reviewed and approved. Use synthetic unsafe configuration and demonstrably disposable resources. Do not contact a real exchange, payment provider, mail service, ordinary app database or production endpoint to test rejection.

| Gate | Positive check | Negative check and evidence |
|---|---|---|
| Runner provenance | Record approved PHP executable/version, source/lock fingerprint, one-time run ID, working copy and output root | Reject launch from unsupported workdir, inherited credentials or disallowed network/mount profile. Validate the actual child executable. |
| Environment and caches | Redacted report confirms testing, debug=false, synthetic key origin, clean config cache paths and compatible fake drivers | Supply inert conflicting OS/server/XML inputs, disallowed cache path or synthetic app base path. Assert failure before provider use. |
| Boot | Record stage before autoload, after config and before provider registration, then controlled boot | Instrument a disposable gate to prove unsafe environment refuses before a provider's sentinel is reached or a network/DB connection is attempted. |
| SQLite DB | Assert effective SQLite memory/file belongs to this run, correct constraints and a synthetic read succeeds | Synthetic unexpected DB driver, URL and file paths must be rejected locally. Include an alternate named connection and a symlink/junction escaping the scratch root. |
| MariaDB DB | Assert isolated instance/socket, generated schema and grants using a read-only probe, then an approved reset creates fixture tables only in that schema | Verify other schema/user and routing are unavailable using isolated resources. Reject mismatched target identity before DDL. |
| Redis/cache | Assert array default. If a Redis lane is approved, private instance confirms store, prefix/auth and cleanup | Synthetic unapproved named Redis/cache/lock connection refuses. A controlled flush affects only private fixtures. |
| Queue/failed jobs | For fake lane assert dispatch and payload. For DB lane verify the intended synthetic run row, failed data and one isolated worker | Force a synthetic unexpected queue connection; no shared write or worker start. Verify no escape via explicit database dispatch and retries. |
| Scheduler | Verify allowed synthetic job/inline command, clock, mutex and expected queue/monitor output | Reject unscoped schedule/cron triggers, and synthetic named store overrides. Confirm no external HTTP/mail and no worker contention outside run. |
| HTTP and egress | One allowed fake scenario through Laravel HTTP and independent client fakes | Assert an unmatched Laravel request throws. Exercise representative independent clients, streams and browser/child in the sealed runner against a controlled benign canary and prove no connection. Never select real services for these checks. |
| Exchange | Fake adapter returns synthetic normalized position/order/account response; no external mutation | Inert unexpected driver or transport is refused. Confirm raw SDK operations cannot exit network barrier; use no real API keys. |
| Payments | Process a synthetic signed event and fake checkout/renewal/plan update using disposable records | Assert unapproved SDK or synthetic unsafe credentials fail before transport. No real customer or payment destination. |
| Notifications/mail/logging/broadcast | Array/fake mail renders and receipt content/assertions survive. Logged data stays within scratch | No network SMTP, Slack, Telegram, broadcast or remote log transport. Verify unexpected send fails safely. |
| Filesystem/session/browser | Verify resolved temp/public/private paths, isolated cookie/session stores and fake media/browser traffic | Deny real remote disk, unsafe output path, foreign local server URL, existing browser profile or file link escaping root. |
| Cleanup | Snapshot allowed resources before and after; archive sanitized evidence and only remove resources owned by this run | A mismatched owner/run ID prevents deletes or broad flush. Keep affected state from any failed qualification for safe diagnosis. |

Qualification requires a reproducible pass on every applicable safety gate, documented excluded lanes, and closure of all critical isolation findings. Record negative results as blockers. Review the actual runner configuration for egress, provider paths and credentials before executing probes. Gate Checkpoint 4 separately, using only qualified profiles, with no production/external demo keys or connections.

## CP3B qualification status

B01–B04 verified the PHP binary fingerprint and an app-free offline Windows Sandbox guest with local loopback and a child route check. B05 failed before app execution because the direct Artisan parent boots Laravel ahead of PHPUnit. The substantive acceptance checks in this design remain pending. Do not execute PHPUnit, even discovery, or Artisan against the ordinary workspace to test the guard. [Check results](synthetic-safety-check-results.md)

## CP3B.1 operational evidence

| Gate | Evidence | Status |
|---|---|---|
| B01–B04 runner, runtime and child boundary | Pinned x64 PHP 8.3.30, no INI file, guest-private SQLite, loopback success and unreachable reserved address in a child | PASS for synthetic fixture |
| B05 Artisan gate | Rejection before Composer/application sentinels, approved guest pass and ordinary argument preservation | PASS for tested forms |
| B07–B09 effective environment and DB target | Invalid/missing SQLite settings and cache overrides refused before fixture boot | PARTIAL. Secondary resources and effective Laravel configuration remain open. |
| B10 direct PHPUnit and alternate entry points | Project XML refused and plain fixture executed when XML was skipped | FAIL |
| B18–B19 independent clients and browser | PHP browser fixture refused before Laravel boot. Loaded standalone browsers and other transports still require runtime boundary verification. | UNVERIFIED |

CP3B.1 holds CP3B.2 onward. [Results](synthetic-safety-check-results.md#cp3b1-sandbox-retest)

## Revised CP3B.1 gate

- [x] Fixed supported application runner and entry-point classification.
- [x] Project XML and actual Laravel factory refuse invalid guest authorization independently.
- [x] Sanitized payload hashes and pinned dependencies verified inside the guest.
- [x] Read-only mapped inputs, writable evidence only, disposable application storage and no ordinary environment files.
- [x] Loopback and process-tree isolation verified with PowerShell, PHP cURL, Guzzle and Chromium.
- [x] Browser profile created from scratch and reserved destination failed without an HTTP response.
- [ ] Business browser fixtures, named application resources and complete baseline remain to be qualified separately.

The independent host PHPUnit fixture from B10-S2 is classified as unsupported standalone execution under the revised approval. The actual unconfigured Laravel factory was tested and refused. [Current evidence](synthetic-safety-check-results.md#controlled-application-sandbox-qualification)

## CP3B.2 and CP3B.3 disposition

- [x] SQLite boot and PDO read in the guest.
- [x] Unsafe inherited and resolved database configuration refused before providers.
- [x] MariaDB setup refused without its approved guest-local manifest.
- [x] Isolated MariaDB provisioned and actual Laravel database semantics verified by PHPUnit.
- [x] MariaDB runner final receipt, JUnit and event-log consistency, current-run validation and guest database cleanup.
- [x] Named SQL and Redis queue/cache targets, retry, failed job, batch, scheduler mutex and cache flush checks in the guest.
- [x] Deterministic transport doubles and unmatched-request refusal for the fixed exchange, Stripe, Laravel HTTP and Telegram fixtures.
- [x] Independent HTTP, PHP streams, queue child, Chromium worker, IPv6 and proxy/redirect probes inside the offline guest.
- [x] Synthetic credentials, guest-only disk I/O, local S3 fake, array mail, notification fakes and remote driver refusal.
- [ ] Separately authorized full baseline and business browser workflows.
