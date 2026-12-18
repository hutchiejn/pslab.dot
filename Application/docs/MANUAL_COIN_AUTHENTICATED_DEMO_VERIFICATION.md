# Verification record - 2 November 2026

Release status: **BLOCKED; external DEMO acceptance and regression clearance outstanding.**

| Check | Actual result |
| --- | --- |
| Authenticated lifecycle cases in final focused run | 52 tests, 4458 assertions passed; mocked HTTP and fresh SQLite |
| Manual Multi-Coin focused suites | 308 tests, 6085 assertions passed |
| Legacy BotOrderExecutionServiceTest in final full run | 53 tests, 567 assertions; 0 failing |
| TradingViewBotWebhookControllerTest in final full run | 44 tests, 300 assertions; 0 failing |
| CopyTradeLifecycleIntegrityTest in final full run | 6 tests, 42 assertions; 0 failing |
| Final full isolated regression | 2375 tests, 17417 assertions; 185 errors, 39 failures |
| Saved original PHP class comparison | 2323 tests, 12949 assertions; 185 errors, 39 failures |
| Failure-identity comparison | 0 additional, 0 resolved identities |
| Existing source/deployment preflights | 37 scripts passed |
| Standalone safety/policy | Phase 3: 51/51; Phase 5: 14/14 passed |
| Syntax and rendering | Changed PHP lint, Blade view compilation and both inline JS syntax checks passed |
| External exchange orders/requests, operational migrations/deployment | None performed |
| Browser, MySQL locking, true parallel workers and real DEMO acceptance | Not verified |

The broad regression does not pass. The comparison loads 18 saved pre-change PHP
classes through a separate Composer bootstrap, runs the original release-policy
unit test, and excludes the new lifecycle class. It preserves the dirty checkout;
it is not a clean Git checkout comparison. Sanitized failing identities are in the
artifact; private exception bodies, SQL parameters and exchange data are excluded.
The saved Console Kernel uses the actual command directory in this comparison;
otherwise its temporary __DIR__ prevents discovery of the existing Artisan commands.
That initial harness failure was corrected before the recorded comparison run.

An earlier broad run overlapped a final Bybit fixture update and produced 12 extra
lifecycle failures. That run is superseded by the frozen-source final run above.
The repository's original MySQL-labelled configuration also produced fixture
foreign-key errors in an earlier run; no operational DB cleanup was used to hide them.
The supplied phpunit.manual-coin.xml forces in-memory SQLite and default-off gates.

Focused coverage includes four native order/fill clients; exact contract multipliers;
USDT fee signs/bonus exclusion; partial fills and duplicate/conflicting events;
timeout/restart recovery without resubmission; two-step reversal; LONG/SHORT native
SL/TP, split OKX children, spawned-child cancellation, simultaneous partial legs,
protection replacement, cross-venue follower allocation/accounting and position
cycles, partial reductions, consent/ownership guards and scheduler outbox recovery.
Owner exits also reduce verified follower positions while copying is stopped;
later parent events cannot mutate the retired cycle. Resuming a copy grant does
not replay orders submitted during the paused interval.

Remaining release gates are actual supported-venue DEMO account/order acceptance,
MySQL/concurrent-process and crash verification, browser workflow acceptance,
full-suite failure resolution and security/rollback signoff. KuCoin remains disabled.
Native retention, unsupported fee currencies and decimal/history bounds fail closed.
No LIVE enablement or operational acceptance is claimed.

Installation commands, per-phase scope, runtime gates and protocol references are
in MANUAL_COIN_AUTHENTICATED_DEMO_IMPLEMENTATION.md.
