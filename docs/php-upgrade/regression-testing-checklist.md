# PHP upgrade regression checklist

Run in a controlled test environment on the current and candidate release using identical synthetic fixtures. Repeat on actual web, CLI, queue and scheduler SAPIs. Record release/runtime identifiers, test IDs, expected and observed results, and failures. For stateful tests, compare persisted records, outbound fake requests and side-effect counts. All items below are planned acceptance tests.

## Runtime, infrastructure and recovery

- [ ] Confirm the intended document root, environment, PHP version and executable for each web pool and CLI process class. Capture INI, extensions, Composer requirements, OPcache, TLS CA verification, locale/timezone, and output error handling.
- [ ] Verify build lock and exact installed package versions, `validate`, audit disposition and real-platform checks for production and development. Recheck PHP constraints on every candidate version.
- [ ] Verify config/route/view cache generation, Laravel route manifest, direct assets and Vite references, CSS/JS feature parity, logs, protected directories, and safe debug settings.
- [ ] Run canonical migration and rollback rehearsal only on authorized disposable databases. Match production DB engine, collations, precision, timezone, constraints, role privileges, disk paths and backups. Verify fixture tables and index/lock behavior with both fresh and legacy datasets.
- [ ] Exercise shutdown/restart, stale process detection, same app/release across web/worker/cron, write access, ownership/permission controls, maintenance routing, failed jobs, log pruning and restoration.
- [ ] Restore the rollback artifact, runtime, DB and protected storage in a rehearsal. Confirm queue/scheduler ownership, durable state and reconciliation across release switches. Verify monitored performance and error thresholds.

## Public website, content and administrative routes

- [ ] Home, pricing, plans/terms, FAQ, features, contact and feedback, legal/CMS pages, blog categories/list/detail/comments, language selection and SEO metadata, sitemap, navigation, cookie and popup controls.
- [ ] Public paths, admin-prefix and localized routing, aliases/redirects, installer and maintenance guards, static public pages, light/dark styles, responsive layouts, and stale direct asset caches.
- [ ] Admin dashboard and charts, list/filter/edit actions, accounts/roles/password and second factor, logs, notifications, subscriptions, transactions, coupons, taxes, scripts, symbols, exchange settings, API routes and authorization.
- [ ] Content CRUD, languages/translation keys, blog moderation and Markdown/HTML safeguarding, ads, feature flags, SEO tools, extension settings, branding/visual configuration, payment/provider configuration masking.
- [ ] Synthetic image generation for each enabled engine, invalid payload handling, gallery access, output/preview/storage links, expiration, WebP/GD uploads and clipping, chunk retry and S3/local storage. Exercise installer prerequisite/license views with validated synthetic inputs.

## Authentication and user account

- [ ] Register, login/logout, password reset, email verification/resend, remember-me, required profile completion, 2FA setup and challenge, throttles, admin vs user guard, stale/invalid requests.
- [ ] OAuth provider login/linking, state and callback verification, tool-domain session bridging and logout, signed/relative links, CORS, cookies and SameSite, login redirects, cross-site request forgery handling.
- [ ] Account edit, password change, user notifications and profile fields. Verify admin impersonation audits, disallowed trading/credential actions while impersonating, role and tenant isolation across accounts, subscriptions, bots, files and metrics.
- [ ] Authenticate the token API as intended. Check unauthorized or malformed auth produces expected error status. Verify public Stripe/TradingView/Telegram hooks use appropriate verification and web-only routes require CSRF.

## Plans, subscriptions, checkout and providers

- [ ] Active and disabled plans, monthly/annual visibility and savings, plan/price matching, tax/currencies, currently eligible coupon and affiliate promotions, trial abuse protections.
- [ ] Free signup, paid checkout and success/cancel return, verified provider callback, duplicate/reordered completion, failed or pending payments, confirmation and purchase tracking, invoice/credit/refund state where supported.
- [ ] Stripe SDK fixture requests for actual enabled provider flow, webhook signature verification, rejected/malformed/missing user/customer and price IDs, multi-invoice/failed lifecycle cases. Compare exact amount, tax, decimal rounding and event IDs.
- [ ] Management portal/redirect allow-lists, setup intent and single consumption, default payment methods, retry/recovery, cancel/resume, period-end changes, invoice sync and disabled plan access.
- [ ] Free and paid renew/expire/delete, early/threshold/off-by-one reminders, grace and overdue, pending feature changes, bot/copy quota effects, timezones and DST. Assert one notification and one script entitlement transition.
- [ ] Where enabled, fake PayPal Express, Mollie and Razorpay checkout/IPN, signatures/validation, invalid or duplicated results, pending and missing transactions, payment lifecycle and provider-specific response. Ensure no gateway uses a real credential.

## Scripts, TradingView usernames and reports

- [ ] Script list/detail and metrics, category/market management, uploading valid/invalid data, explicit approval and partial/granted/declined/removed changes, entitlements based on plan/subscription.
- [ ] Username validation, multiple username selection, approval views/dashboard, `/api/access-status`, authenticated and admin policies, frontend gating and stale plans.
- [ ] Strategy tool upload/API and usage tracking, protection of restricted results, fixture comparisons for CSV delimiters, quoting, backslashes, Unicode, XLSX, missing headers/wrong types, upload limits, error responses, outputs and report table/graph.
- [ ] Raw returns that differ from exported rounded percentages, positive/negative exact and near-half money, earliest live entry cutoff with equality overlap, original initial margin/leverage, replace imports, clear safely, no double-counting. Verify invalid input leaves previous data intact.
- [ ] Public Bot list/detail, enablement and permissions, active position allow-list, masked copiers/approved synthetic rows, import+real chronology, owner/dashboard real-only metrics and clean closed-state exclusion.
- [ ] Dashboard metrics refresh, DB-only render, P&L by date/bot, position/history counts, chart JSON and reporting cutoffs. Track query counts and cache freshness.

## Bots, accounts, market data and calculations

- [ ] Create/edit/toggle/delete allowed bot states, control plans, symbol reservation, credential ownership and account test scopes, manual spot/futures eligibility and direction rules, leverage and margin changes.
- [ ] Use fake venue transports for Binance, Bybit, Bitget, KuCoin and OKX spot/futures combinations that are registered. Verify signature bytes, timestamp/encoding, decimal precision and symbol mapping, display labels, permission failures, retirement paths and redacted exceptions.
- [ ] Verify lot/price step, minimum-notional, fractional leverage, cash vs futures amount, integer ranges, signed P&L, fees, funding, partial fills and clean flat vs unknown distinctions. Reject malformed or missing quantities.
- [ ] Price collection precedes consumers, cached price freshness/staleness and missing data, Top Symbols/CoinGecko failure and throttling, symbol ranking and exchange catalog/retirement operations.
- [ ] Verify inherited positions and activation state, rejecting opens when waiting for flat, first close cleanup, alert verification, stale timestamps, alert normalization and dedup, queued retry order, competing triggers and at-most-once local/exchange intent.
- [ ] Open/close/reverse, manual and webhook variants, timeouts before or after exchange acknowledgement, unknown or duplicate response, order reconciliation, pending/unresolved close sync, history update, and no duplicate open/reversal. Verify provider fill proof using fixtures.
- [ ] Scale-in eligibility/cooldown, add sizing, scale-in recovery and protective order cleanup, stop/target direction and exact boundaries, guarded native protection/application-owned protection without duplicate independently triggered opens/closes.
- [ ] Multi-Coin availability and separate explicit demo authorization, owner/child/end-user isolation, DB-only preparation, signing/payload snapshots in fakes, durable state and replay, venue mismatch, exact fill-set accounting, and partial or ambiguous outcomes remaining unresolved.

## Scheduled work, copying and operations

- [ ] Parent schedules run through scheduler path; date/price eligibility, IOC/close/open mode, future, current and passed deadlines, browser timezone precedence, missing/invalid timezone, and DST.
- [ ] Replacement position never satisfies scheduled close for old position. Test trigger latching, claim/skip/retry distinctions, stale cache, overlapping ticks, block reasons, and eventual terminal event. Simulate worker downtime while inline parents continue when safe.
- [ ] Public and private copier onboarding, share-code ownership/expiry, copy setup and toggles, subscription suspension/recovery, copy fan-out across targets, one-child failure, target scoping, detach and no duplicate propagation.
- [ ] Queue and scheduler alerts, per-minute/hourly/daily routines, operator Run now and keyed cron access denial, background job retry/failed state and idempotent replay, dashboard refresh, SL/TP jobs, symbols and operation data pruning.
- [ ] Mixed PHP/framework queued payloads: old→new execution, approved fallback or coordinated drain, same-idempotency-key replay after worker restart, failed job isolation and no double execution after scheduler swap.

## Affiliates, Telegram, mail and marketing

- [ ] Referral landing/attribution and expiry, promo selection, attributed and unattributed checkout, commission idempotency and exact amounts, eligible/blocked payout conditions, concurrency and payout transitions. Test materials preview/download, locale and unauthorized access.
- [ ] Fake Telegram pairing/replay/expiry, webhook trust, config and rate limits, preference changes, opt out, queued delivery, dedup and user isolation.
- [ ] Synthetic SMTP/array mail and notifications for authentication, lifecycle, verification, checkout and support flows. Compare address selection, template locale and links, scheduling and no duplicate delivery.
- [ ] Marketing opt-in/tracking and conversion events via fakes, attribution, success event dedup, sales popup feed/display, click/report data, admin settings and sanitized payloads.

## Release acceptance

- [ ] Full test suite run in the approved isolation environment for baseline and candidate, with all failure identities, warnings and deprecations captured and dispositioned. Route and feature regressions have named coverage.
- [ ] Current and target exact synthetic outputs agree for money, access, positions and external reconciliation. Expected differences have owner approval and tests.
- [ ] Test rollback and restart of the previous runtime/artifact in a controlled environment. No unresolved critical risks, unapproved provider effects, or unverified required runtime paths remain.
