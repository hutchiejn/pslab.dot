# Security exposure analysis

Local source and installed code were compared with public advisory prerequisites. **Confirmed reachable** identifies a static path to the affected component. Production routes, effective configuration and mitigation effectiveness remain unverified. [Advisory matrix](security-advisory-matrix.md)

## Framework Token Guard

**CP2-01 · CVE-2026-114509 · GHSA-f9x3-7vq9-cph6 · CVSS 4.0 9.2.** Laravel 10.50.3 falls below the fixed 10.50.4. Laravel's built-in TokenGuard mishandles non-string credentials. Access to a route using the framework's `token` driver is a prerequisite. The advisory does not require an already authenticated session on that route.

`Application/config/auth.php:39–49` configures web and admin session guards. The API route at `Application/routes/api.php:17` uses Sanctum. Its provider constructs a RequestGuard with Sanctum's own guard (`Application/vendor/laravel/sanctum/src/SanctumServiceProvider.php:101–125`). The built-in TokenGuard is separately constructed by `Illuminate/Auth/AuthManager.php:162–174`. No configured token-driver route or direct binding of that guard was found. The vulnerable path is **not reachable based on inspected evidence**. Production route/config caches, externally maintained routes and separate root consumers are unknown. TradingView, Stripe and Telegram have independent verification paths.

Verify the deployed guard and route inventory through the operator. If an external consumer actually uses the affected guard, evaluate temporary restriction of that endpoint with its owner. In isolation, verify valid and revoked Sanctum credentials, unauthenticated denial, web/admin session separation, tool authentication and valid/invalid signed webhook behavior. [Reviewed advisory](https://github.com/advisories/GHSA-f9x3-7vq9-cph6) · [10.50.4 backport](https://github.com/laravel/framework/compare/v10.50.3...v10.50.4)

## Framework email validation

**CP2-05/06 · confirmed reachable validation.** Registration uses Laravel's default `email` rule (`Application/app/Http/Controllers/Auth/RegisterController.php:85`). Account email change and OAuth completion also use it (`Auth/VerificationController.php:73`, `Auth/OAuthController.php:136`). The public contact form when enabled (`Application/routes/web.php:352–354`) validates email, persists it and uses it as Reply-To when SMTP and contact delivery are enabled (`GlobalController.php:584–621)). Actual downstream header impact depends on effective SMTP and serialization. CAPTCHA and validation length limits offer partial controls. Verify valid addresses, control-character rejection, registration and account updates, contact sender handling and notification delivery with a fake transport. [Laravel advisory](https://github.com/advisories/GHSA-5vg9-5847-vvmq)

## Framework other findings

| ID | Local assessment | Proposed verification |
|---|---|---|
| CP2-02, concurrency output | Specific process concurrency implementation is absent from Laravel 10. The app scheduler and queued jobs use separate paths. | Exercise scheduled and queued execution, output, errors and worker restart after migration. |
| CP2-03, debug tooltip | Specific integrated exception renderer is absent from Laravel 10. Ignition is installed for development and the sample env enables debug. Effective production debug settings are unknown. | Verify generic error responses and no sensitive log/view exposure in stage and confirm effective production debug with the owner. |
| CP2-04, native local temporary URLs | The Laravel 10 tree lacks the affected native local adapter. Cloud storage controllers use provider presigned URLs, while `TradingviewToolDomainService.php:403` and `routes/web.php:96` implement a separate signed logout path. | Check download authorization and expiry, tool logout/returns and email verification with route cache on and off. |

[Concurrency fix](https://github.com/laravel/framework/pull/62297) · [Debug renderer fix](https://github.com/laravel/framework/pull/61381) · [Native local URL fix](https://github.com/laravel/framework/pull/60350)

## Spreadsheet ingress

- The throttled API analyze route in `Application/routes/api.php:25–28` invokes `AdminScriptAnalysisController.php:38–111`. The public TradingView upload route at `Application/routes/web.php:324–325` validates client filename extension in `GlobalController.php:390–418`, then passes the upload to `ExcelFileParserService.php:46–59,125–129`. The parser calls `IOFactory::load()` without restricting its readers. Admin history upload (`routes/admin.php:31,146`, `Admin/TradingBotController.php:259–276`) also uses the parser and loads workbook metadata at `TradingViewBotHistoryImportService.php:473–476`.
- **CP2-10/13** reach XML scanner paths through uploaded workbook parsing. Admin auth, throttling and file-size limits vary by entry point and do not bound expansion. **CP2-11** reaches the default reader-selection mechanism. `Application/vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/IOFactory.php:142–147,173–204` can inspect content with its default ODS reader. The client extension check alone cannot establish safe format enforcement. Runtime and deployed route behavior remain unverified.
- **CP2-12** requires explicit external image opt-in. `Application/vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Reader/BaseReader.php:55,194` defaults it off, and no first-party call or flag enabling it was found.

Verify bounded format/detection tests, safe malformed workbook rejection, no external resource fetch, exact P&L and original margin/precision, first-live-entry cutoff, expected errors and upload limits using synthetic fixtures. Include `ExcelFileParserServiceCsvTest`, `TradingViewBotHistoryImportTest` and the analyzer error tests. [XML advisory](https://github.com/advisories/GHSA-3x94-m842-937c) · [Second XML advisory](https://github.com/advisories/GHSA-rxj4-h86g-25gc) · [ODS advisory](https://github.com/advisories/GHSA-j2w7-387v-m2rq) · [Drawing advisory](https://github.com/advisories/GHSA-2phh-27fw-q4gc)

## CommonMark

CP2-08 requires the affected GFM raw-HTML filter and untrusted Markdown. No first-party call enabling this path was found. `Application/app/Services/Blog/BlogArticleContentService.php:7–25` transforms HTML embeds. CP2-09 is **potentially reachable** because Laravel mail registers TableExtension (`Application/vendor/laravel/framework/src/Illuminate/Mail/Markdown.php:106–117`) and notifications use Markdown (`Application/app/Notifications/VerifyEmailNotification.php:62`). Whether a sufficiently large untrusted Markdown field reaches that converter is unverified. Retest verification, billing and TradingView mail rendering with bounded test input, fake transports and safe HTML/link expectations. [Raw HTML advisory](https://github.com/advisories/GHSA-97jj-33gv-5xf9) · [Table parser advisory](https://github.com/advisories/GHSA-3q6v-r5mr-hxv8)

## phpseclib

Socialite requires phpseclib and uses RSA to read provider keys, for example `Application/vendor/laravel/socialite/src/Two/FacebookProvider.php:186`. No app path to repeated use of a static X25519 key (CP2-14) or to password-based loading of untrusted encrypted key material (CP2-15) was found. Verify enabled OAuth callbacks, provider RSA signature validation and key-loading errors using fakes. [X25519 advisory](https://github.com/advisories/GHSA-q97c-8qh3-fpc6) · [PBKDF advisory](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-w3p9-g4p2-h3rr)

## Symfony Filesystem

CP2-16 is **unknown**. The Composer consumer is AWS SDK. App paths go through Flysystem and app-owned stored-file checks (`Application/app/Http/Controllers/Admin/AdminScriptAnalysisController.php:196–249`, `Application/app/Services/Trading/ScriptUploadFileResolver.php:48`). No user-controlled path reaching Symfony Path as a confinement check was identified. Test local and object storage authorization, unsupported URI-like path handling and isolation using synthetic paths. [CVE record](https://www.cve.org/CVERecord?id=CVE-2026-135803)

## Symfony HTTP and routing

| ID | Assessment and source | Required safe regression |
|---|---|---|
| CP2-17, base URL trust | Potential. Root `index.php:52` captures the request using Illuminate/Symfony. Symfony Request owns base URL interpretation and `TradingviewToolDomainService.php:148,326,403` consumes request host and creates signed URLs. Deployment rules may reduce exposure. | Confirm canonical host/scheme/base path for safe tool, verification and reset links in a representative proxy setup. |
| CP2-18, front-controller path interpretation | Potential. Apache rewrite rules and local nginx use a front controller. The issue needs a protection rule evaluated before PHP. Deployed edge restrictions are unknown. | Compare normalized route decisions, direct-file access rules, admin and tool boundaries across PHP and the edge. |
| CP2-19, HEAD method matching | Symfony Security method-specific rule/firewall mechanism was not found. The app uses Laravel route middleware; installed HTTP Foundation still matches the advisory. | Compare access decisions for HEAD and GET on protected routes. |
| CP2-20, Cache-Control parser | Confirmed statically. `index.php:52` and `Application/public/index.php:52` capture requests. The installed `Request.php:279` initializes headers; `HeaderBag.php:136–157,284` parses Cache-Control. Effective ingress limits are unknown. | Verify robust handling, bounded execution and correct cache behavior with benign requests in isolation. |
| CP2-22, inline fragments | Symfony inline fragments and Twig usage were not found. Blade renders the application. | Verify ordinary render, mail and proxy behavior with representative staging config. |
| CP2-24, compiled host matcher | `Illuminate/Routing/CompiledRouteCollection.php:112` uses the compiled matcher, but no route with a dynamic host placeholder needing the affected behavior was found. A service and middleware own tool-domain checks. | Compare cached and uncached routes, domain allowlists and authorization. |

`Application/app/Http/Middleware/TrustProxies.php` reads `config/trading_bots.php:8`. Verify the effective address list and forward/header trust with production owners. [Symfony cumulative release](https://symfony.com/blog/symfony-6-4-50-released)

## Symfony MIME

CP2-23 requires a user-controlled **structured MIME parameter name**. The app contact mail uses email/subject values (`GlobalController.php:611–621)). An application call deriving parameter names from them was not found. Exercise attachment filenames, structured headers and ordinary templates with fake mail. Symfony corrected the required patched versions to **6.4.49** and **7.4.22**. This issue is separate from default Laravel email validation. [Symfony correction](https://symfony.com/cve-2026-45070)

## Symfony YAML

CP2-25/26 are **development-only exposure**. Laravel Sail is the required-package edge and both rows disappear from the production-only audit. No app path parsing untrusted YAML was found. Test trusted dev/CI configuration and that the production artifact excludes dev dependencies. [Recursion advisory](https://github.com/advisories/GHSA-2v3c-qxhr-7vpv) · [Symfony 7.4.23 release](https://symfony.com/blog/symfony-7-4-23-released)

## Root project

No root runtime consumer was found in local source. Root-only CP2-07 requires the affected Laravel relationship inclusion on a read-authorized endpoint. CP2-21 requires the affected private proxy range shortcut. For any external consumer, verify the web boundary, guard, proxy and relationship configurations, then test its actual paths independently. [Root investigation](root-composer-investigation.md) · [Relationship advisory](https://github.com/advisories/GHSA-5wcm-3v2w-8362) · [Proxy advisory](https://github.com/symfony/symfony/security/advisories/GHSA-xg2q-4rrq-657q)

