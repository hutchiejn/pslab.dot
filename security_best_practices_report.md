# Exchange Module Security Review (Preliminary)

Scope: Exchange integrations and account connection flow in `Application/app/Services/Exchanges/**`, plus the user/admin entrypoints that manage exchange accounts and exchange settings.

This review is repository-grounded, but it is not a formal guarantee of safety. It identifies realistic attack paths and the strongest controls (and gaps) visible in code.

## Executive Summary

The exchanges module has some solid security fundamentals (per-user authorization checks on exchange accounts, secrets encrypted at rest, redirects disabled on outbound requests). The largest risks come from **configurable base URLs and TLS verification controls**: today the admin-configured exchange base URLs accept arbitrary schemes/hosts, and TLS verification can be disabled via settings. Those two features, if misused or compromised (admin account takeover/CSRF), can enable **API key exfiltration** and **man-in-the-middle (MITM)** attacks against exchange traffic.

Priority recommendation: **lock exchange base URLs to `https://` + allowlisted hosts**, and **disallow `ssl_verify=false` for live mode** (and ideally remove it entirely outside a local dev flag).

## Assumptions (Affect Risk Rating)

1. Admin routes are protected by authentication + CSRF middleware, and only trusted admins can edit exchange settings.
2. The app runs behind TLS (HTTPS) for all browser traffic.
3. Attackers may obtain a normal user account, but not admin access (unless explicitly noted).

If any of these are false, the findings marked Critical become even more urgent.

## Findings

### Critical

**[EX-001] Configurable base URLs can enable API key exfiltration / SSRF**

Impact: If an attacker can influence exchange base URLs (via admin compromise or misconfiguration), outbound signed requests will send `X-MBX-APIKEY` headers and signed parameters to attacker-controlled endpoints.

Evidence:
- Exchange base URLs are validated only as generic `url` strings, with no `https` requirement and no host allowlist: `Application/app/Services/Exchanges/ExchangeSettingsService.php:152`–`181`.
- Binance Futures adapter sends the API key header and builds the URL from the configured base URL: `Application/app/Services/Exchanges/Binance/Adapters/BinanceFuturesAdapter.php:310`–`321`.

Notes:
- Even if you treat “admin can do anything” as a trusted boundary, this becomes critical in the face of admin account takeover or CSRF. It also increases blast radius for simple mistakes (e.g., `http://` URLs).

Recommended mitigations:
- Enforce `https://` scheme and allowlisted hosts per exchange + mode (e.g., only `*.binance.com`, `*.bybit.com` you explicitly support).
- Consider removing base URL overrides entirely in production, or gating them behind a hard “danger mode” config flag.
- Add server-side validation that blocks private IPs and localhost hostnames even if a URL parses successfully.

**[EX-002] TLS verification can be disabled via settings (enables MITM/key theft)**

Impact: If `ssl_verify` is turned off, exchange API traffic can be intercepted or redirected without certificate validation, enabling credential and trade integrity compromise.

Evidence:
- `ssl_verify=false` returns `false` to Guzzle `verify`, disabling TLS verification: `Application/app/Services/Exchanges/ExchangeSettingsService.php:460`–`475`.
- Adapters use `verify` from settings for signed requests: `Application/app/Services/Exchanges/Binance/Adapters/BinanceFuturesAdapter.php:319`.

Recommended mitigations:
- Disallow `ssl_verify=false` for live mode; ideally remove it altogether and solve CA issues with proper CA bundles.
- If you must keep it for testnet troubleshooting, gate it behind a non-admin config flag and force it to `false` only in non-production environments.

### High

**[EX-003] Public DNS resolution helper disables TLS verification**

Impact: A network attacker can tamper with DNS-over-HTTPS responses if TLS verification is disabled; combined with any TLS verify weakening (EX-002 / insecure retry) this can facilitate routing to attacker infrastructure.

Evidence:
- DNS provider calls set `verify => false`: `Application/app/Services/Exchanges/Binance/Adapters/Concerns/ResolvesBinanceHosts.php:60`–`68`.

Recommended mitigations:
- Set `verify => true` for DNS provider calls; if this was added to work around missing CA certs, address that by shipping/pointing to a CA bundle.
- Treat the DNS pinning path as a defense-in-depth feature, not a substitute for TLS verification.

**[EX-004] Optional “retry without SSL verification” fallback is dangerous**

Impact: If enabled, the code retries exchange requests with `verify=false` on certain TLS errors, which can turn transient TLS issues into silent MITM opportunities (testnet only by default, but misconfig risk exists).

Evidence:
- Insecure retry is allowed for non-live modes when config flags are enabled: `Application/app/Services/Exchanges/ExchangeSettingsService.php:477`–`483`.
- Binance adapter retries with `verify=false` in fallback path: `Application/app/Services/Exchanges/Binance/Adapters/BinanceFuturesAdapter.php:336`–`344` (and `retryWithoutSslVerification()` later in the file).

Recommended mitigations:
- Keep the feature disabled by default (it is), and consider removing it or making it an explicit, short-lived troubleshooting toggle with audit logs.

### Medium

**[EX-005] Exchange account “test connection” endpoint may be abused for outbound traffic**

Impact: Authenticated users can repeatedly call connection tests, causing outbound traffic spikes (DoS against your server or third-party exchanges).

Evidence:
- User route exists: `Application/routes/web.php:194`–`200`.
- Controller authorizes ownership but does not rate limit: `Application/app/Http/Controllers/User/ExchangeAccountController.php:129`–`157`.

Recommended mitigations:
- Add per-user rate limiting on `exchange-accounts/{id}/test` (e.g., Laravel throttle middleware).
- Add server-side cooldown (store last test timestamp per account).

**[EX-006] Secrets are encrypted at rest, but compromise of APP_KEY compromises all stored exchange keys**

Impact: If the Laravel `APP_KEY` leaks, encrypted exchange API keys/secrets can be decrypted.

Evidence:
- Exchange API key/secret are stored via `encrypt()` and returned via `decrypt()`: `Application/app/Models/ExchangeApiKey.php:22`–`86`.

Recommended mitigations:
- Ensure `APP_KEY` is protected like a production secret, rotated carefully, and never logged.
- Consider moving exchange secrets to a dedicated secrets manager (longer-term).

## Existing Controls Worth Keeping

- Redirects are disabled on outbound exchange requests (`allow_redirects => false`): `Application/app/Services/Exchanges/Binance/Adapters/BinanceFuturesAdapter.php:320`.
- Exchange account ownership checks are enforced for update/test/delete: `Application/app/Http/Controllers/User/ExchangeAccountController.php:100`–`156`.
- Allowed symbols are validated against enabled symbols list at the controller layer: `Application/app/Http/Controllers/User/ExchangeAccountController.php:52`–`78`.

## Questions (To Confirm “Safe Enough”)

1. Are **live trading modes** currently enabled (`live_enabled=true`) for any exchange in production?
2. Do you allow **any admin** to edit exchange base URLs, or is it restricted to a small set (and protected by 2FA)?
3. Is `ssl_verify` ever disabled in production today (even for testnet)?

