# Purchase confirmation and tracking

The existing `user.settings.subscription.success` route (`/user/settings/subscription/success/{checkout_id}`) now displays a confirmation page. Stripe, PayPal Express, Mollie, Razorpay, free checkouts, and Stripe plan changes return here. Only the transaction owner can view it.

Pending payments display a waiting message and check again every five seconds for up to one minute in that tab. The manual status link remains available afterward. Unpaid, cancelled, unknown, and other users' transactions return 404. The page cannot mark a transaction paid.

## Tracking

Enable/configure the existing Google Analytics and Meta Pixel extensions in the admin panel. No additional IDs are needed on the success page.

The Meta funnel is `ViewContent` → `InitiateCheckout` → `Purchase` or `StartTrial`:

- `ViewContent`: a pricing billing group becomes visible, once per group per page visit. This covers the shared pricing cards on Pricing and the homepage; hidden tabs and offscreen groups wait until viewed. Script detail pages retain their existing `ViewContent` event.
- `InitiateCheckout`: the checkout page opens, once per page visit, with the selected plan, checkout amount, and configured currency. Submitting or processing payment does not emit a sale.
- `Purchase`: the existing paid-only confirmation flow below. Free, pending, cancelled, and trial checkouts do not generate revenue events.
- `StartTrial`: a confirmed zero-value trial invoice belonging to the user's active, matching `trialing` subscription. It carries zero value, the configured currency, and a stable trial event ID. Pending setup, unrelated invoices, ordinary free plans, and ended trials do not emit it. Trials do not send GA4 purchase revenue or the purchase dataLayer/browser hooks.

The funnel uses the existing Meta extension and does not bypass browser tracker blocking.

The shared pixel bootstrap sets `autoConfig` to `false` before initialization (manual-only mode). This disables Meta's inferred button-click/metadata collection, including `SubscribedButtonClick`, while keeping the explicitly tracked funnel events above and PageView. Already-recorded events remain in Meta's history; reload open pages after deploying this Blade change. The unused legacy `initMetaPixel` helper is not the active initialization path.

- GA4 receives `purchase` with `transaction_id`, currency, discounted item value excluding tax, tax, and one plan item.
- Meta Pixel receives `Purchase` with the confirmed total including tax/fees, currency, plan ID, and a stable `eventID`.
- Other integrations can listen for the `pslab_purchase` dataLayer event (`ecommerce` payload) or the `pslab:purchase` browser event (`event.detail` includes the total). If using GTM for GA4 or Meta instead, disable the corresponding built-in extension to avoid sending through both integrations.

Purchase payloads are only generated for confirmed, positive-value transactions. Free checkouts and trial setup do not count as revenue. Payloads contain no payer identity, email, billing address, or payment-provider IDs. Currency uses the existing system billing currency, as transactions currently do not store their own currency.

Each integration is marked separately in browser localStorage after its event is queued. Meta waits for the real SDK to load before sending or marking the conversion; a blocked bootstrap placeholder does not suppress a later retry. Trial and purchase deduplication use separate keys, so starting a trial does not suppress a later purchase. This prevents ordinary refresh/back visits from repeating events in that browser. Stable transaction IDs are also supplied. Clearing storage, using another device, blocked scripts, or leaving before confirmation can affect browser tracking; this is not guaranteed server delivery. Background automatic renewals have no browser visit and require a separate server-side integration if they should be tracked.

Deploy the PHP/Blade changes and both copies of the tracking source assets. Run `npm run build` from `Application/` for the browsing/checkout funnel imported by `resources/js/main.js`, and deploy the generated build and manifest together. The confirmation script remains directly served. No migration is needed. Clear compiled views using `php artisan view:clear` if your deployment caches views.

## Checks

Use a disposable testing database:

```powershell
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
php artisan test --filter=CheckoutSuccessRedirectTest
php artisan test --filter=SubscribeStripeResubscribeTest
node tests/Browser/PurchaseSuccessTrackingTest.mjs
node tests/Browser/MetaPixelFunnelTest.mjs
```

Verify a real sandbox checkout in GA4 DebugView and Meta Test Events after deployment. No live payments or production tracking events are sent by the automated checks.

On 23 November 2026, the local StartTrial smoke check used a synthetic confirmed trial payload through this service and the real browser tracking script in Chrome. Meta Test Events for Tradeless Website (`1011454095347864`) showed `Start trial` as Processed, with value `0`, currency `USD`, and event ID `pslab-trial-integration-test-20261123095228`. Refreshing sent another PageView but no duplicate StartTrial. No subscription or payment was created; this was not a full Stripe trial checkout. The temporary test page was removed afterward.
