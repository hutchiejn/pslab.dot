# Queue, cache and Redis isolation

## Queue and scheduler

`Application/phpunit.xml:17` selects `sync`. This is a default only. Explicit database dispatch targets include `BotWebhookService.php:202–204` (`bot-webhooks`), `PropagateParentAction.php:59–60` and child actions (`bot-copy`), `SendTelegramNotification.php:33–34` and `RefreshBotDashboardMetrics.php:23–24` (`default`). Protection repair and close synchronization also select database dispatch on some paths. Isolated SL/TP workflows use per-run queue names and their own authorization guard, which does not isolate unrelated app queues. Synchronous/direct job invocation can still execute provider and DB side effects.

`config/queue.php:32–72` defines sync, database, Beanstalkd, SQS and Redis. Database queue and failed-job storage (`89–91`) can inherit app DB settings. The default retry-after is 420 seconds. Jobs have separate timeout, retry, backoff and uniqueness settings, for example `ProcessBotWebhookEvent`, `SyncClosedBotPosition`, `ReconcileScaleInProtection` and `CollectTopSymbols`. A failed/released job or child operation can be retried independently. The event provider hooks job/scheduler lifecycle into runtime DB monitoring. Queue, bus and event fakes are set on selected tests; they are not a process boundary. Some tests invoke handlers/commands and some exercise actual SQLite job rows under local mock authorization.

`app/Console/Kernel.php:20–54` uses the **database** cache for scheduler mutexes regardless of the default cache. Its tasks include market price fetch, P&L and SL/TP, inline parent Scheduled Actions, scale-in protection, Stripe overdue sync, subscription lifecycles, file cleanup and dashboard queue dispatch. Scheduled operations can run directly without workers. The cron endpoint/controller and Admin Run now can invoke scheduler commands. Do not schedule or start an ordinary project worker as part of baseline qualification. Use controlled one-shot commands, synthetic clock/state and a private DB cache on an isolated profile only after approval.

## Cache and Redis

| Resource | Current definition or test path | Implication |
|---|---|---|
| Cache default | `phpunit.xml:13` array. `config/cache.php:34–92` defines file/array/database/Redis/APC/Memcached/DynamoDB/Octane. | Array governs selected default calls but named stores, boot cache and test overrides remain independent. |
| Database locks | Scheduler database store, plus `BotOrderExecutionService.php:634` explicitly uses database locking in isolated-close flow. | Use disposable cache tables, including lock storage, anchored to the verified test DB. |
| Redis | `config/database.php:121–145` has `default` and `cache`, a shared optional `REDIS_URL`, ordinary defaults DB 0/1 and a prefix. PHP 8.3 module inventory did not include phpredis. Host Redis process exists; nothing connected to it. | Refuse both unverified Redis and implicit shared cache. No reason to require Redis for the default array-cache baseline. |
| Sessions/queues/broadcast | Redis queue uses default connection, Redis cache uses cache with default lock connection, session may select configured connection, broadcaster declares Redis default. | Treat all named connections and URLs as potential targets. Future Redis-specific tests need an independent ephemeral Redis instance without shared data. |
| Destructive operations | `tests/Feature/TwoFactorRateLimitTest.php:26` and `tests/Concerns/UsesMinimalTradingBotSchema.php:821` call `Cache::flush()`. Installed RedisStore `vendor/laravel/framework/src/Illuminate/Cache/RedisStore.php:246–249` calls `flushdb()`. | A prefix does not limit flush scope. Do not run on a shared Redis DB or ordinary app cache. [Laravel cache flush](https://laravel.com/docs/10.x/cache#removing-items-from-the-cache) |

## Qualification requirements

- Default ordinary tests get array cache/session, fake queue/bus where dispatch is asserted, and synthetic collaborators if handlers execute. Enforce disallowed named connections at the environment boundary. Capture before/after counts only in test stores and log declared queue names.
- DB queue integration uses only disposable `jobs`, failed jobs and any batch/lock tables with a private worker process and private run identifier. Verify normal, fail/retry and uniqueness paths. Do not depend on queue names for isolation.
- Scheduler integration runs only documented commands/routes under the sealed profile. Assert pricing adapters, billing transports and notifications are faked. Verify mutex scopes, no queued payload escapes, and both scheduler and worker subprocess inherit the same environment boundary.
- Redis-dependent concurrency tests use a dedicated isolated instance under approved provisioning. Verify identity, ACL, key/database separation and test-only cleanup. Deny other Redis/remote cache backends before provider boot on both profiles. No Redis lookup, queue processing, cache purge or scheduler execution was performed in Checkpoint 3.

