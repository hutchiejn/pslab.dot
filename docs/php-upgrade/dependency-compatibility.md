# Composer dependency compatibility

Assessment date **25 November 2026**. Target **PHP 8.5.13 plus Laravel 13**. Installed versions matched all working lockfile entries in both Composer projects. The package matrices classify every locked package for the target, including development and transitive dependencies. The matrices list advisory exposure and declared constraints. They do not establish runtime support or a solved Laravel 13 dependency graph.

## Application versus repository root

| Scope | Manifest and installed graph | Verification |
|---|---|---|
| Laravel application | `Application/composer.json` requires PHP `^8.1`, resolves against `config.platform.php = 8.3.30`, sets `minimum-stability=dev` with stable preference, and locks 125 production and 42 development packages. | `validate` passes with the Intervention 2.7 exact-version warning. Actual platform checks pass for installed and locked packages on PHP 8.3.30, and for locked all-packages and production-only on 8.4.21. `outdated --locked` reports 112 entries. |
| Repository root | `composer.json` only requires Sluggable `^12.0` and Telescope `^5.22`, with no PHP platform override. The separate root lock has 77 production entries and no dev entries. Root installers treat Telescope and Sluggable as production packages. | Root manifest is usable locally with publish metadata warnings. Actual check fails PHP 8.3.30 due to `symfony/clock` requiring PHP ≥8.4.1, and passes on PHP 8.4.21. `outdated --locked` reports 56 entries. Confirm any external pipeline's use before resolving this graph. |
| Bootstrap ownership | Root `index.php`, `Application/public/index.php` and `Application/artisan` use `Application/vendor/autoload.php`. | Working root lock behaviour is independent of the inspected application boot. Both locks already have pre-existing worktree changes. |
| Bundled code | `Application/vironeer/Paypal`, installer and chunk upload use project PSR-4 mappings alongside app helpers. | These are not separately locked packages, so Composer audits do not cover them. Inspect maintenance provenance, active use and trusted updates separately. No custom/private package source was declared in either inspected manifest. |

PHP `prohibits` and `why-not` on the installed Composer tool with `--locked` report no package rejecting 8.5.13 in either graph. The 8.4.28 constraint check also finds no blocker. The application lock rejects 8.6.0 in `cocur/slugify`, `nette/schema`, `nette/utils` and `nicmart/tree`. The root lock rejects 8.6.0 in the first three. The app lock cannot honor the declared 8.1 floor: the 8.1.34 probe lists cron-expression, Laravel Localization, Nette Utils, PhpSpreadsheet, Browsershot, Crawler, Sitemap, Symfony CSS Selector/Dom Crawler/Event Dispatcher/Filesystem/String/Yaml, and dev Pint. Pint already requires PHP 8.3. Use `composer check-platform-reqs --lock` on each actual interpreter. Composer resolves constraints using the platform override, while `check-platform-reqs` uses the real runtime. [Composer CLI documentation](https://getcomposer.org/doc/03-cli.md#check-platform-reqs)

## Advisories and targeted upgrade decisions

`composer audit --locked --format=json` returned exit 1 for each graph. After retrying an advisory-feed timeout, successful JSON identified **24 entries across 10 application packages** and **14 across 6 root packages**. These counts include separate notices for related issues and overlap across independent graphs. No package was flagged as abandoned by Composer. `intervention/image` **v2** is end-of-life per the maintainer although the overall package name remains active. [Intervention Image v2](https://image.intervention.io/v2)

- **Framework and authentication.** Laravel 10.50.3 has a critical locked advisory. Confirm the exact deployed artifact and determine deployment applicability through guarded code/config review. Resolving a vendor constraint alone cannot make the framework support PHP 8.5. Current Sanctum 3.3.3 was the source of the reproduced PHP 8.4 nullable deprecation. Follow Laravel 11/12/13 compatibility steps, including Sanctum 4, Carbon 3, PHPUnit/Collision and Tinker. Preserve API token authorization, app bootstrap/Kernels, session and CSRF behavior. [Laravel release policy](https://laravel.com/framework/docs/13.x/releases#support-policy) · [Laravel 11 upgrade](https://laravel.com/framework/docs/11.x/upgrade) · [Laravel 12 upgrade](https://laravel.com/framework/docs/12.x/upgrade) · [Laravel 13 upgrade](https://laravel.com/framework/docs/13.x/upgrade)
- **Imports and web parsing.** PhpSpreadsheet is directly used to parse uploaded workbooks and has four advisories in this lock. CommonMark and Symfony HTTP/routing/parser packages also have matches. Resolve applicable fixes first and test exact workbook outputs and rejected inputs. Verify XML/libxml and mail/TLS settings on the effective target runtime.
- **Image and payment integrations.** Replacing the unsupported Intervention v2 line requires reviewing image service APIs and fixture outputs. The Stripe SDK's wide locked PHP range and many available majors are separate issues. Prefer testing the current/approved SDK against the runtime independently from a provider API/SDK major change. Check Mollie, Razorpay and bundled PayPal reachability and call signatures with synthetic fixtures. Do not select a package major solely from `outdated`.
- **Framework integrations and dev tooling.** Sluggable, Sanctum, Tinker, Telescope, Debugbar, Collision, Ignition, Localization, Sitemap, Google2FA and Laravel Mollie require a solved framework-specific graph. Telescope auto-discovery is suppressed in the app manifest. Check whether the deployed environment explicitly registers any dev-only package. Document or align production/dev boundaries before release.

## Reading the matrices

**Compatible** means the installed package's declared PHP constraint accepts 8.5.13 and the read-only assessment found no specific blocking action. **Upgrade required** covers observed advisory, framework-required or resolver-controlled upgrades. **Replacement required** covers an unsupported major with a migration requirement. **Potentially incompatible** signals wide or old PHP declarations or a critical integration without appropriate runtime evidence. **Requires further verification** flags unknown vendor/runtime or framework integration compatibility. Outdated entries include observed latest and scope relative to the installed version. A major/minor scope is informational and can exceed the manifest constraints. Review current upstream and security advisories before choosing target versions.

## Package matrices

### Application

| Package | Installed version | Scope | PHP constraint | Target PHP compatibility | Upstream release / action | Risk level |
|---|---|---|---|---|---|---|
| `aws/aws-crt-php` | `v1.2.7` | Production, transitive | `>=5.5` | Compatible | Retain if the target graph allows it | Low |
| `aws/aws-sdk-php` | `3.393.5` | Production, direct | `>=8.1` | Compatible | Retain if the target graph allows it; observed `3.407.3` (minor); ext: json, pcre, simplexml | Low |
| `bacon/bacon-qr-code` | `v3.1.1` | Production, direct | `^8.1` | Compatible | Retain if the target graph allows it; ext: iconv | Low |
| `brick/math` | `0.12.3` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `1.0.0` (major) | Low |
| `carbonphp/carbon-doctrine-types` | `2.1.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `3.2.1` (major) | Low |
| `cocur/slugify` | `v4.7.1` | Production, transitive | <code>~8.0.0 &#124;&#124; ~8.1.0 &#124;&#124; ~8.2.0 &#124;&#124; ~8.3.0 &#124;&#124; ~8.4.0 &#124;&#124; ~8.5.0</code> | Compatible | Retain if the target graph allows it; observed `v4.8.0` (minor); ext: mbstring | Low |
| `composer/ca-bundle` | `1.5.14` | Production, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `1.6.1` (minor); ext: openssl, pcre | Low |
| `composer/pcre` | `3.4.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `cviebrock/eloquent-sluggable` | `10.0.0` | Production, direct | `^8.1` | Upgrade required | Align with target Laravel/test stack; observed `13.0.2` (major) | High |
| `dasprid/enum` | `1.0.7` | Production, transitive | `>=7.1 <9.0` | Compatible | Retain if the target graph allows it | Low |
| `dflydev/dot-access-data` | `v3.0.3` | Production, transitive | <code>^7.1 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `doctrine/inflector` | `2.1.0` | Production, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `2.1.1` (patch) | Low |
| `doctrine/lexer` | `3.0.1` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `3.0.3` (patch) | Low |
| `dragonmantank/cron-expression` | `v3.6.0` | Production, transitive | <code>^8.2&#124;^8.3&#124;^8.4&#124;^8.5</code> | Compatible | Retain if the target graph allows it; observed `v3.6.1` (patch) | Low |
| `egulias/email-validator` | `4.0.4` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `4.0.5` (patch) | Low |
| `firebase/php-jwt` | `v7.1.0` | Production, transitive | `^8.0` | Compatible | Retain if the target graph allows it; observed `v7.2.2` (minor) | Low |
| `fruitcake/php-cors` | `v1.4.0` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it | Low |
| `graham-campbell/result-type` | `v1.2.0` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `guzzlehttp/guzzle` | `7.15.5` | Production, direct | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `8.6.0` (major); ext: json | Low |
| `guzzlehttp/promises` | `2.5.3` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `3.2.0` (major) | Low |
| `guzzlehttp/psr7` | `2.13.1` | Production, direct | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `3.6.0` (major) | Low |
| `guzzlehttp/uri-template` | `v1.0.11` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `v2.0.1` (major) | Low |
| `hashids/hashids` | `5.0.2` | Production, direct | `^8.1` | Compatible | Retain if the target graph allows it; ext: mbstring | Low |
| `intervention/image` | `2.7.0` | Production, direct | `>=5.4.0` | Replacement required | Migrate off unsupported v2; compare image fixtures; observed `4.4.1` (major); ext: fileinfo | High |
| `jenssegers/date` | `v4.0.0` | Production, direct | `undeclared` | Potentially incompatible | Exercise provider/API or conversion fixtures | Medium |
| `laravel/framework` | `v10.50.3` | Production, direct | `^8.1` | Upgrade required | Resolve 6 advisory match(es); confirm patched graph; observed `v13.44.1` (major); ext: ctype, filter, hash, mbstring, openssl, session, tokenizer | Critical |
| `laravel/prompts` | `v0.1.25` | Production, transitive | `^8.1` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v0.3.28` (minor); ext: mbstring | Medium |
| `laravel/sanctum` | `v3.3.3` | Production, direct | `^8.0.2` | Upgrade required | Align with target Laravel/test stack; observed `v4.5.0` (major); ext: json | High |
| `laravel/serializable-closure` | `v1.3.7` | Production, transitive | <code>^7.3&#124;^8.0</code> | Requires further verification | Check framework/SDK resolution and calling paths; observed `v2.2.0` (major) | Medium |
| `laravel/socialite` | `v5.30.0` | Production, direct | <code>^7.2&#124;^8.0</code> | Compatible | Retain if the target graph allows it; observed `v5.33.0` (minor); ext: json | Low |
| `laravel/tinker` | `v2.11.1` | Production, direct | <code>^7.2.5&#124;^8.0</code> | Upgrade required | Align with target Laravel/test stack; observed `v3.2.0` (major) | High |
| `laravel/ui` | `v4.6.3` | Production, direct | `^8.0` | Requires further verification | Check framework/SDK resolution and calling paths | Medium |
| `league/commonmark` | `2.10.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Upgrade required | Resolve 2 advisory match(es); confirm patched graph; observed `2.10.8` (patch); ext: mbstring | High |
| `league/config` | `v1.2.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `league/flysystem` | `3.35.3` | Production, transitive | `^8.0.2` | Compatible | Retain if the target graph allows it; observed `3.36.0` (minor) | Low |
| `league/flysystem-aws-s3-v3` | `3.35.3` | Production, direct | `^8.0.2` | Compatible | Retain if the target graph allows it | Low |
| `league/flysystem-local` | `3.35.3` | Production, transitive | `^8.0.2` | Compatible | Retain if the target graph allows it; ext: fileinfo | Low |
| `league/mime-type-detection` | `1.17.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; ext: fileinfo | Low |
| `league/oauth1-client` | `v1.11.0` | Production, transitive | <code>>=7.1&#124;&#124;>=8.0</code> | Compatible | Retain if the target graph allows it; observed `v1.12.0` (minor); ext: json, openssl | Low |
| `maennchen/zipstream-php` | `3.2.2` | Production, transitive | `undeclared` | Requires further verification | No PHP floor declared; verify as used; ext: mbstring, zlib | Low |
| `markbaker/complex` | `3.0.2` | Production, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `markbaker/matrix` | `3.0.1` | Production, transitive | <code>^7.1 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `masterminds/html5` | `2.11.0` | Production, transitive | `>=7.4` | Compatible | Retain if the target graph allows it; observed `2.12.0` (minor); ext: dom | Low |
| `mcamara/laravel-localization` | `v2.3.0` | Production, direct | `^8.2` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v2.4.2` (minor) | Medium |
| `mollie/laravel-mollie` | `v2.25.0` | Production, direct | `^8.0` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v5.0.0` (major); ext: json | Medium |
| `mollie/mollie-api-php` | `v2.79.1` | Production, transitive | <code>^7.2&#124;^8.0</code> | Potentially incompatible | Exercise provider/API or conversion fixtures; observed `v4.2.0` (major); ext: curl, json, openssl | High |
| `monolog/monolog` | `3.10.0` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `3.13.0` (minor) | Low |
| `mtdowling/jmespath.php` | `2.9.2` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `2.10.0` (minor) | Low |
| `nesbot/carbon` | `2.73.0` | Production, transitive | <code>^7.1.8 &#124;&#124; ^8.0</code> | Upgrade required | Align with target Laravel/test stack; observed `3.15.1` (major); ext: json | High |
| `nette/schema` | `v1.3.6` | Production, transitive | `8.1 - 8.5` | Compatible | Retain if the target graph allows it; observed `v1.4.0` (minor) | Low |
| `nette/utils` | `v4.1.5` | Production, transitive | `8.2 - 8.5` | Compatible | Retain if the target graph allows it; observed `v4.1.6` (patch) | Low |
| `nicmart/tree` | `0.10.1` | Production, transitive | <code>~8.0.0 &#124;&#124; ~8.1.0 &#124;&#124; ~8.2.0 &#124;&#124; ~8.3.0 &#124;&#124; ~8.4.0 &#124;&#124; ~8.5.0</code> | Compatible | Retain if the target graph allows it; observed `0.11.0` (minor) | Low |
| `nikic/php-parser` | `v5.8.0` | Production, transitive | `>=7.4` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v5.9.0` (minor); ext: json, tokenizer | Medium |
| `nunomaduro/termwind` | `v1.17.0` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `v2.4.1` (major); ext: mbstring | Low |
| `paragonie/constant_time_encoding` | `v3.1.3` | Production, transitive | `^8` | Compatible | Retain if the target graph allows it; observed `v3.1.5` (patch) | Low |
| `paragonie/random_compat` | `v9.99.100` | Production, transitive | `>= 7` | Compatible | Retain if the target graph allows it | Low |
| `phpoffice/phpspreadsheet` | `5.9.0` | Production, direct | `^8.2` | Upgrade required | Resolve 4 advisory match(es); confirm patched graph; observed `5.12.0` (minor); ext: ctype, dom, fileinfo, filter, gd, iconv, libxml, mbstring, simplexml, xml, xmlreader, xmlwriter, zip, zlib | High |
| `phpoption/phpoption` | `1.10.0` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `phpseclib/phpseclib` | `3.0.56` | Production, transitive | `>=5.6.1` | Upgrade required | Resolve 2 advisory match(es); confirm patched graph; observed `4.0.4` (major) | High |
| `pragmarx/google2fa` | `v8.0.3` | Production, transitive | <code>^7.1&#124;^8.0</code> | Compatible | Retain if the target graph allows it; observed `v9.1.0` (major) | Low |
| `pragmarx/google2fa-laravel` | `v2.3.1` | Production, direct | `>=7.0` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v3.0.1` (major) | Medium |
| `pragmarx/google2fa-qrcode` | `v3.0.1` | Production, transitive | `>=7.1` | Compatible | Retain if the target graph allows it; observed `v4.0.0` (major) | Low |
| `psr/clock` | `1.0.0` | Production, transitive | <code>^7.0 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `psr/container` | `2.0.2` | Production, transitive | `>=7.4.0` | Compatible | Retain if the target graph allows it | Low |
| `psr/event-dispatcher` | `1.0.0` | Production, transitive | `>=7.2.0` | Compatible | Retain if the target graph allows it | Low |
| `psr/http-client` | `1.0.3` | Production, transitive | <code>^7.0 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `psr/http-factory` | `1.1.0` | Production, transitive | `>=7.1` | Compatible | Retain if the target graph allows it | Low |
| `psr/http-message` | `2.0` | Production, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `psr/log` | `3.0.2` | Production, transitive | `>=8.0.0` | Compatible | Retain if the target graph allows it | Low |
| `psr/simple-cache` | `3.0.0` | Production, transitive | `>=8.0.0` | Compatible | Retain if the target graph allows it | Low |
| `psy/psysh` | `v0.12.24` | Production, transitive | <code>^8.0 &#124;&#124; ^7.4</code> | Compatible | Retain if the target graph allows it; ext: json, tokenizer | Low |
| `ralouphie/getallheaders` | `3.0.3` | Production, transitive | `>=5.6` | Compatible | Retain if the target graph allows it | Low |
| `ramsey/collection` | `2.1.1` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it | Low |
| `ramsey/uuid` | `4.9.3` | Production, transitive | `^8.0` | Compatible | Retain if the target graph allows it; observed `4.10.0` (minor) | Low |
| `razorpay/razorpay` | `2.9.3` | Production, direct | `>=7.3` | Potentially incompatible | Exercise provider/API or conversion fixtures; ext: json | High |
| `rmccue/requests` | `v2.0.19` | Production, transitive | `>=5.6` | Compatible | Retain if the target graph allows it; observed `v2.0.21` (patch); ext: json | Low |
| `rosell-dk/exec-with-fallback` | `1.2.0` | Production, transitive | <code>^5.6 &#124; ^7.0 &#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `rosell-dk/file-util` | `0.1.1` | Production, transitive | `>=5.4` | Compatible | Retain if the target graph allows it | Low |
| `rosell-dk/image-mime-type-guesser` | `1.1.2` | Production, transitive | <code>^5.6 &#124; ^7.0 &#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `rosell-dk/image-mime-type-sniffer` | `1.1.1` | Production, transitive | `>=5.4` | Compatible | Retain if the target graph allows it | Low |
| `rosell-dk/locate-binaries` | `1.0` | Production, transitive | `>=5.6` | Compatible | Retain if the target graph allows it | Low |
| `rosell-dk/webp-convert` | `2.9.5` | Production, direct | <code>^5.6 &#124; ^7.0 &#124; ^8.0</code> | Potentially incompatible | Exercise provider/API or conversion fixtures | Medium |
| `socialiteproviders/manager` | `v4.8.1` | Production, transitive | `^8.1` | Requires further verification | Check framework/SDK resolution and calling paths; observed `4.10.0` (minor) | Medium |
| `socialiteproviders/microsoft` | `4.10.0` | Production, direct | `^8.0` | Compatible | Retain if the target graph allows it | Low |
| `socialiteproviders/vkontakte` | `5.1.0` | Production, direct | `^8.0` | Compatible | Retain if the target graph allows it; ext: json | Low |
| `spatie/browsershot` | `5.4.0` | Production, transitive | `^8.2` | Requires further verification | Check framework/SDK resolution and calling paths; observed `5.5.1` (minor); ext: fileinfo, json | Medium |
| `spatie/crawler` | `8.5.0` | Production, transitive | `^8.2` | Compatible | Retain if the target graph allows it | Low |
| `spatie/laravel-package-tools` | `1.93.1` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `1.93.3` (patch) | Low |
| `spatie/laravel-sitemap` | `7.3.4` | Production, direct | <code>^8.2&#124;&#124;^8.3&#124;&#124;^8.4</code> | Requires further verification | Check framework/SDK resolution and calling paths; observed `8.0.0` (major) | Medium |
| `spatie/robots-txt` | `2.5.4` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `2.5.5` (patch) | Low |
| `spatie/temporary-directory` | `2.4.0` | Production, transitive | `^8.0` | Compatible | Retain if the target graph allows it | Low |
| `stripe/stripe-php` | `v10.21.0` | Production, direct | `>=5.6.0` | Potentially incompatible | Exercise provider/API or conversion fixtures; observed `v23.1.0` (major); ext: curl, json, mbstring | High |
| `symfony/console` | `v6.4.44` | Production, transitive | `>=8.1` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v7.4.23` (major) | Medium |
| `symfony/css-selector` | `v7.4.17` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (patch) | Low |
| `symfony/deprecation-contracts` | `v3.7.1` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (minor) | Low |
| `symfony/dom-crawler` | `v7.4.17` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (patch) | Low |
| `symfony/error-handler` | `v6.4.44` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (major) | Low |
| `symfony/event-dispatcher` | `v7.4.17` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it | Low |
| `symfony/event-dispatcher-contracts` | `v3.7.1` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (minor) | Low |
| `symfony/filesystem` | `v7.4.17` | Production, transitive | `>=8.2` | Upgrade required | Resolve 1 advisory match(es); confirm patched graph; observed `v7.4.23` (patch) | High |
| `symfony/finder` | `v6.4.44` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v7.4.23` (major) | Low |
| `symfony/http-foundation` | `v6.4.44` | Production, transitive | `>=8.1` | Upgrade required | Resolve 4 advisory match(es); confirm patched graph; observed `v7.4.23` (major) | High |
| `symfony/http-kernel` | `v6.4.44` | Production, transitive | `>=8.1` | Upgrade required | Resolve 1 advisory match(es); confirm patched graph; observed `v7.4.23` (major) | High |
| `symfony/mailer` | `v6.4.44` | Production, transitive | `>=8.1` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v7.4.22` (major) | Medium |
| `symfony/mime` | `v6.4.44` | Production, transitive | `>=8.1` | Upgrade required | Resolve 1 advisory match(es); confirm patched graph; observed `v7.4.22` (major) | Medium |
| `symfony/polyfill-ctype` | `v1.37.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it | Low |
| `symfony/polyfill-intl-grapheme` | `v1.41.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.3` (minor) | Low |
| `symfony/polyfill-intl-idn` | `v1.42.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-intl-normalizer` | `v1.42.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-mbstring` | `v1.38.2` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.3` (minor); ext: iconv | Low |
| `symfony/polyfill-php80` | `v1.37.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-php83` | `v1.41.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-uuid` | `v1.37.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/process` | `v6.4.44` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (major) | Low |
| `symfony/routing` | `v6.4.44` | Production, transitive | `>=8.1` | Upgrade required | Resolve 1 advisory match(es); confirm patched graph; observed `v7.4.23` (major) | High |
| `symfony/service-contracts` | `v3.7.1` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (minor) | Low |
| `symfony/string` | `v7.4.15` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (patch) | Low |
| `symfony/translation` | `v6.4.44` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v7.4.23` (major) | Low |
| `symfony/translation-contracts` | `v3.7.1` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (minor) | Low |
| `symfony/uid` | `v6.4.32` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v7.4.21` (major) | Low |
| `symfony/var-dumper` | `v6.4.44` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (major) | Low |
| `tijsverkoyen/css-to-inline-styles` | `v2.4.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; ext: dom, libxml | Low |
| `vironeer/toastr` | `v1.0.2` | Production, direct | `>=8.0` | Compatible | Retain if the target graph allows it | Low |
| `vlucas/phpdotenv` | `v5.7.0` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `v5.8.1` (minor); ext: pcre | Low |
| `voku/portable-ascii` | `2.1.1` | Production, transitive | `>=7.1.0` | Compatible | Retain if the target graph allows it | Low |
| `barryvdh/laravel-debugbar` | `v3.16.5` | Dev, direct | `^8.1` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v4.4.5` (major) | Medium |
| `fakerphp/faker` | `v1.24.1` | Dev, direct | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `filp/whoops` | `2.18.4` | Dev, transitive | <code>^7.1 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `2.19.3` (minor) | Low |
| `hamcrest/hamcrest-php` | `v3.0.0` | Dev, transitive | <code>^7.4&#124;^8.0</code> | Compatible | Retain if the target graph allows it; ext: ctype, dom | Low |
| `laravel/pint` | `v1.30.5` | Dev, direct | `^8.3.0` | Compatible | Retain if the target graph allows it; observed `v1.32.3` (minor); ext: json, mbstring, tokenizer, xml | Low |
| `laravel/sail` | `v1.67.0` | Dev, direct | `^8.0` | Compatible | Retain if the target graph allows it; observed `v1.71.0` (minor) | Low |
| `laravel/sentinel` | `v1.1.0` | Dev, transitive | `^8.0` | Compatible | Retain if the target graph allows it; ext: json | Low |
| `laravel/telescope` | `v5.22.1` | Dev, direct | `^8.0` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v5.29.0` (minor); ext: json | Medium |
| `mockery/mockery` | `1.6.15` | Dev, direct | `>=7.3` | Compatible | Retain if the target graph allows it | Low |
| `myclabs/deep-copy` | `1.14.0` | Dev, transitive | `^8.0` | Compatible | Retain if the target graph allows it | Low |
| `nunomaduro/collision` | `v7.12.0` | Dev, direct | `^8.1.0` | Upgrade required | Align with target Laravel/test stack; observed `v8.9.6` (major) | Medium |
| `phar-io/manifest` | `2.0.4` | Dev, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; ext: dom, libxml, phar, xmlwriter | Low |
| `phar-io/version` | `3.2.1` | Dev, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `php-debugbar/php-debugbar` | `v2.2.6` | Dev, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (major) | Low |
| `phpunit/php-code-coverage` | `10.1.16` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `12.5.8` (major); ext: dom, libxml, xmlwriter | Low |
| `phpunit/php-file-iterator` | `4.1.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `6.0.2` (major) | Low |
| `phpunit/php-invoker` | `4.0.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `6.0.0` (major) | Low |
| `phpunit/php-text-template` | `3.0.1` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `5.0.1` (major) | Low |
| `phpunit/php-timer` | `6.0.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `8.0.0` (major) | Low |
| `phpunit/phpunit` | `10.5.64` | Dev, direct | `>=8.1` | Upgrade required | Align with target Laravel/test stack; observed `12.5.45` (major); ext: dom, filter, json, libxml, mbstring, xmlwriter | Medium |
| `sebastian/cli-parser` | `2.0.1` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `4.2.1` (major) | Low |
| `sebastian/code-unit` | `2.0.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `3.0.3` (major) | Low |
| `sebastian/code-unit-reverse-lookup` | `3.0.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `4.0.1` (major) | Low |
| `sebastian/comparator` | `5.0.5` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `7.1.8` (major); ext: dom, mbstring | Low |
| `sebastian/complexity` | `3.2.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `5.0.0` (major) | Low |
| `sebastian/diff` | `5.1.1` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `7.0.1` (major) | Low |
| `sebastian/environment` | `6.1.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `8.1.2` (major) | Low |
| `sebastian/exporter` | `5.1.4` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `7.0.3` (major); ext: mbstring | Low |
| `sebastian/global-state` | `6.0.2` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `8.0.3` (major) | Low |
| `sebastian/lines-of-code` | `2.0.2` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `4.0.1` (major) | Low |
| `sebastian/object-enumerator` | `5.0.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `7.0.0` (major) | Low |
| `sebastian/object-reflector` | `3.0.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `5.0.0` (major) | Low |
| `sebastian/recursion-context` | `5.0.2` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `7.0.1` (major) | Low |
| `sebastian/type` | `4.0.0` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `6.0.4` (major) | Low |
| `sebastian/version` | `4.0.1` | Dev, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `6.0.2` (major) | Low |
| `spatie/backtrace` | `1.8.2` | Dev, transitive | <code>^7.3 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `spatie/error-solutions` | `1.1.3` | Dev, transitive | `^8.0` | Compatible | Retain if the target graph allows it; observed `2.0.5` (major) | Low |
| `spatie/flare-client-php` | `1.11.1` | Dev, transitive | `^8.0` | Compatible | Retain if the target graph allows it; observed `3.6.1` (major) | Low |
| `spatie/ignition` | `1.16.0` | Dev, transitive | `^8.0` | Compatible | Retain if the target graph allows it; ext: json, mbstring | Low |
| `spatie/laravel-ignition` | `2.9.1` | Dev, direct | `^8.1` | Requires further verification | Check framework/SDK resolution and calling paths; observed `2.12.1` (minor); ext: curl, json, mbstring | Medium |
| `symfony/yaml` | `v7.4.17` | Dev, transitive | `>=8.2` | Upgrade required | Resolve 2 advisory match(es); confirm patched graph; observed `v7.4.23` (patch) | High |
| `theseer/tokenizer` | `1.3.1` | Dev, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `2.0.1` (major); ext: dom, tokenizer, xmlwriter | Low |

Classification totals: Compatible 129, Potentially incompatible 5, Replacement required 1, Requires further verification 16, Upgrade required 16.

### Repository root

| Package | Installed version | Scope | PHP constraint | Target PHP compatibility | Upstream release / action | Risk level |
|---|---|---|---|---|---|---|
| `brick/math` | `0.14.8` | Production, transitive | `^8.2` | Compatible | Retain if the target graph allows it; observed `1.0.0` (major) | Low |
| `carbonphp/carbon-doctrine-types` | `3.2.0` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `3.2.1` (patch) | Low |
| `cocur/slugify` | `v4.7.1` | Production, transitive | <code>~8.0.0 &#124;&#124; ~8.1.0 &#124;&#124; ~8.2.0 &#124;&#124; ~8.3.0 &#124;&#124; ~8.4.0 &#124;&#124; ~8.5.0</code> | Compatible | Retain if the target graph allows it; observed `v4.8.0` (minor); ext: mbstring | Low |
| `cviebrock/eloquent-sluggable` | `12.0.0` | Production, direct | `^8.2` | Upgrade required | Align with target Laravel/test stack; observed `13.0.2` (major) | High |
| `dflydev/dot-access-data` | `v3.0.3` | Production, transitive | <code>^7.1 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `doctrine/inflector` | `2.1.0` | Production, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `2.1.1` (patch) | Low |
| `doctrine/lexer` | `3.0.1` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `3.0.3` (patch) | Low |
| `dragonmantank/cron-expression` | `v3.6.0` | Production, transitive | <code>^8.2&#124;^8.3&#124;^8.4&#124;^8.5</code> | Compatible | Retain if the target graph allows it; observed `v3.6.1` (patch) | Low |
| `egulias/email-validator` | `4.0.4` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `4.0.5` (patch) | Low |
| `fruitcake/php-cors` | `v1.4.0` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it | Low |
| `graham-campbell/result-type` | `v1.2.0` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `guzzlehttp/guzzle` | `7.15.5` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `8.6.0` (major); ext: json | Low |
| `guzzlehttp/promises` | `2.5.3` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `3.2.0` (major) | Low |
| `guzzlehttp/psr7` | `2.13.1` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `3.6.0` (major) | Low |
| `guzzlehttp/uri-template` | `v1.0.11` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `v2.0.1` (major) | Low |
| `laravel/framework` | `v12.67.0` | Production, transitive | `^8.2` | Upgrade required | Resolve 4 advisory match(es); confirm patched graph; observed `v13.44.1` (major); ext: ctype, filter, hash, mbstring, openssl, session, tokenizer | Critical |
| `laravel/prompts` | `v0.3.23` | Production, transitive | `^8.1` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v0.3.28` (patch); ext: mbstring | Medium |
| `laravel/sentinel` | `v1.1.0` | Production, transitive | `^8.0` | Compatible | Retain if the target graph allows it; ext: json | Low |
| `laravel/serializable-closure` | `v2.0.15` | Production, transitive | `^8.1` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v2.2.0` (minor) | Medium |
| `laravel/telescope` | `v5.22.1` | Production, direct | `^8.0` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v5.29.0` (minor); ext: json | Medium |
| `league/commonmark` | `2.10.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Upgrade required | Resolve 2 advisory match(es); confirm patched graph; observed `2.10.8` (patch); ext: mbstring | High |
| `league/config` | `v1.2.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `league/flysystem` | `3.35.3` | Production, transitive | `^8.0.2` | Compatible | Retain if the target graph allows it; observed `3.36.0` (minor) | Low |
| `league/flysystem-local` | `3.35.3` | Production, transitive | `^8.0.2` | Compatible | Retain if the target graph allows it; ext: fileinfo | Low |
| `league/mime-type-detection` | `1.17.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; ext: fileinfo | Low |
| `league/uri` | `7.8.1` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `7.10.0` (minor) | Low |
| `league/uri-interfaces` | `7.8.1` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it; observed `7.10.0` (minor); ext: filter | Low |
| `monolog/monolog` | `3.10.0` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `3.13.0` (minor) | Low |
| `nesbot/carbon` | `3.13.2` | Production, transitive | `^8.1` | Upgrade required | Align with target Laravel/test stack; observed `3.15.1` (minor); ext: json | High |
| `nette/schema` | `v1.3.6` | Production, transitive | `8.1 - 8.5` | Compatible | Retain if the target graph allows it; observed `v1.4.0` (minor) | Low |
| `nette/utils` | `v4.1.5` | Production, transitive | `8.2 - 8.5` | Compatible | Retain if the target graph allows it; observed `v4.1.6` (patch) | Low |
| `nunomaduro/termwind` | `v2.4.0` | Production, transitive | `^8.2` | Compatible | Retain if the target graph allows it; observed `v2.4.1` (patch); ext: mbstring | Low |
| `phpoption/phpoption` | `1.10.0` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `psr/clock` | `1.0.0` | Production, transitive | <code>^7.0 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `psr/container` | `2.0.2` | Production, transitive | `>=7.4.0` | Compatible | Retain if the target graph allows it | Low |
| `psr/event-dispatcher` | `1.0.0` | Production, transitive | `>=7.2.0` | Compatible | Retain if the target graph allows it | Low |
| `psr/http-client` | `1.0.3` | Production, transitive | <code>^7.0 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `psr/http-factory` | `1.1.0` | Production, transitive | `>=7.1` | Compatible | Retain if the target graph allows it | Low |
| `psr/http-message` | `2.0` | Production, transitive | <code>^7.2 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it | Low |
| `psr/log` | `3.0.2` | Production, transitive | `>=8.0.0` | Compatible | Retain if the target graph allows it | Low |
| `psr/simple-cache` | `3.0.0` | Production, transitive | `>=8.0.0` | Compatible | Retain if the target graph allows it | Low |
| `ralouphie/getallheaders` | `3.0.3` | Production, transitive | `>=5.6` | Compatible | Retain if the target graph allows it | Low |
| `ramsey/collection` | `2.1.1` | Production, transitive | `^8.1` | Compatible | Retain if the target graph allows it | Low |
| `ramsey/uuid` | `4.9.3` | Production, transitive | `^8.0` | Compatible | Retain if the target graph allows it; observed `4.10.0` (minor) | Low |
| `symfony/clock` | `v8.1.0` | Production, transitive | `>=8.4.1` | Requires further verification | Accepts 8.5; conflicts with 8.3 root check; observed `v7.4.21` | Medium |
| `symfony/console` | `v7.4.17` | Production, transitive | `>=8.2` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v7.4.23` (patch) | Medium |
| `symfony/css-selector` | `v8.1.5` | Production, transitive | `>=8.4.1` | Compatible | Retain if the target graph allows it; observed `v7.4.22` | Low |
| `symfony/deprecation-contracts` | `v3.7.1` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (minor) | Low |
| `symfony/error-handler` | `v7.4.17` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (patch) | Low |
| `symfony/event-dispatcher` | `v8.1.5` | Production, transitive | `>=8.4.1` | Compatible | Retain if the target graph allows it; observed `v7.4.17` | Low |
| `symfony/event-dispatcher-contracts` | `v3.7.1` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (minor) | Low |
| `symfony/finder` | `v7.4.17` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it; observed `v7.4.23` (patch) | Low |
| `symfony/http-foundation` | `v7.4.17` | Production, transitive | `>=8.2` | Upgrade required | Resolve 5 advisory match(es); confirm patched graph; observed `v7.4.23` (patch) | High |
| `symfony/http-kernel` | `v7.4.17` | Production, transitive | `>=8.2` | Upgrade required | Resolve 1 advisory match(es); confirm patched graph; observed `v7.4.23` (patch) | High |
| `symfony/mailer` | `v7.4.17` | Production, transitive | `>=8.2` | Requires further verification | Check framework/SDK resolution and calling paths; observed `v7.4.22` (patch) | Medium |
| `symfony/mime` | `v7.4.17` | Production, transitive | `>=8.2` | Upgrade required | Resolve 1 advisory match(es); confirm patched graph; observed `v7.4.22` (patch) | Medium |
| `symfony/polyfill-ctype` | `v1.37.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it | Low |
| `symfony/polyfill-intl-grapheme` | `v1.41.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.3` (minor) | Low |
| `symfony/polyfill-intl-idn` | `v1.38.1` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-intl-normalizer` | `v1.38.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-mbstring` | `v1.38.2` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.3` (minor); ext: iconv | Low |
| `symfony/polyfill-php80` | `v1.37.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-php83` | `v1.41.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-php84` | `v1.38.1` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/polyfill-php85` | `v1.41.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.44.0` (minor) | Low |
| `symfony/polyfill-uuid` | `v1.37.0` | Production, transitive | `>=7.2` | Compatible | Retain if the target graph allows it; observed `v1.43.0` (minor) | Low |
| `symfony/process` | `v7.4.17` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (patch) | Low |
| `symfony/routing` | `v7.4.17` | Production, transitive | `>=8.2` | Upgrade required | Resolve 1 advisory match(es); confirm patched graph; observed `v7.4.23` (patch) | High |
| `symfony/service-contracts` | `v3.7.1` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (minor) | Low |
| `symfony/string` | `v8.1.2` | Production, transitive | `>=8.4.1` | Compatible | Retain if the target graph allows it; observed `v7.4.22` | Low |
| `symfony/translation` | `v8.1.5` | Production, transitive | `>=8.4.1` | Compatible | Retain if the target graph allows it; observed `v7.4.23` | Low |
| `symfony/translation-contracts` | `v3.7.1` | Production, transitive | `>=8.1` | Compatible | Retain if the target graph allows it; observed `v3.8.1` (minor) | Low |
| `symfony/uid` | `v7.4.17` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it; observed `v7.4.21` (patch) | Low |
| `symfony/var-dumper` | `v7.4.17` | Production, transitive | `>=8.2` | Compatible | Retain if the target graph allows it; observed `v7.4.22` (patch) | Low |
| `tijsverkoyen/css-to-inline-styles` | `v2.4.0` | Production, transitive | <code>^7.4 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; ext: dom, libxml | Low |
| `vlucas/phpdotenv` | `v5.6.4` | Production, transitive | <code>^7.2.5 &#124;&#124; ^8.0</code> | Compatible | Retain if the target graph allows it; observed `v5.8.1` (minor); ext: pcre | Low |
| `voku/portable-ascii` | `2.1.1` | Production, transitive | `>=7.1.0` | Compatible | Retain if the target graph allows it | Low |

Classification totals: Compatible 63, Requires further verification 6, Upgrade required 8.

## Advisory ledger

The rows show matched lockfile notices. Links identify individual upstream advisory records. An unscored entry is shown as “Unspecified”.

| Scope | Package | Advisory | Upstream severity | Affected range | Reported |
|---|---|---|---|---|---|
| Application | `laravel/framework` | [CVE-2026-48019](https://github.com/laravel/framework/security/advisories/GHSA-5vg9-5847-vvmq) | Unspecified | <code>>=9.0.0,<10.0.0&#124;>=10.0.0,<11.0.0&#124;>=11.0.0,<12.0.0&#124;>=12.0.0,<12.60.0&#124;>=13.0.0,<13.10.0</code> | 2026-05-19 |
| Application | `laravel/framework` | [PKSA-3r5d-mb8f-1qw9](https://github.com/advisories/GHSA-5vg9-5847-vvmq) | high | <code><12.60.0&#124;>=13.0.0,<=13.9.0</code> | 2026-06-17 |
| Application | `laravel/framework` | [PKSA-m5cs-t1y6-qpcs](https://github.com/advisories/GHSA-crmm-hgp2-wgrp) | medium | <code><12.61.1&#124;>=13.0.0,<13.12.0</code> | 2026-06-17 |
| Application | `laravel/framework` | [CVE-2026-102279](https://github.com/advisories/GHSA-jh5r-qr3c-85q8) | low | <code>>=13.0.0,<13.30.0&#124;<12.69.0</code> | 2026-09-29 |
| Application | `laravel/framework` | [CVE-2026-114509](https://github.com/advisories/GHSA-f9x3-7vq9-cph6) | critical | <code><10.50.4&#124;>=11.0.0,<11.56.1&#124;>=12.0.0,<12.68.0&#124;>=13.0.0,<13.27.0</code> | 2026-10-23 |
| Application | `laravel/framework` | [CVE-2026-128083](https://github.com/advisories/GHSA-63hm-g96r-2m2q) | low | <code>>=13.0.0,<13.40.0&#124;<12.71.0</code> | 2026-11-13 |
| Application | `league/commonmark` | [PKSA-m4t9-vsgq-8khn](https://github.com/advisories/GHSA-3q6v-r5mr-hxv8) | high | `>=2.0.0,<=2.10.1` | 2026-09-30 |
| Application | `league/commonmark` | [PKSA-m2dq-1fhr-29b1](https://github.com/advisories/GHSA-97jj-33gv-5xf9) | medium | `>=1.3.0,<=2.10.1` | 2026-09-30 |
| Application | `phpoffice/phpspreadsheet` | [CVE-2026-108357](https://github.com/advisories/GHSA-rxj4-h86g-25gc) | high | <code>>=3.3.0,<=3.10.7&#124;>=4.0.0,<=5.9.0</code> | 2026-10-27 |
| Application | `phpoffice/phpspreadsheet` | [CVE-2026-108358](https://github.com/advisories/GHSA-3x94-m842-937c) | high | <code><=1.30.6&#124;>=2.0.0,<=2.1.18&#124;>=2.2.0,<=2.4.7&#124;>=3.3.0,<=3.10.7&#124;>=4.0.0,<=5.9.0</code> | 2026-10-27 |
| Application | `phpoffice/phpspreadsheet` | [CVE-2026-108359](https://github.com/advisories/GHSA-j2w7-387v-m2rq) | high | <code><=1.30.6&#124;>=2.0.0,<=2.1.18&#124;>=2.2.0,<=2.4.7&#124;>=3.3.0,<=3.10.7&#124;>=4.0.0,<=5.9.0</code> | 2026-10-27 |
| Application | `phpoffice/phpspreadsheet` | [CVE-2026-108360](https://github.com/advisories/GHSA-2phh-27fw-q4gc) | medium | <code><=1.30.6&#124;>=2.0.0,<=2.1.18&#124;>=2.2.0,<=2.4.7&#124;>=3.3.0,<=3.10.7&#124;>=4.0.0,<=5.9.0</code> | 2026-10-27 |
| Application | `phpseclib/phpseclib` | [CVE-2026-84308](https://github.com/advisories/GHSA-q97c-8qh3-fpc6) | medium | <code>>=4.0.0,<4.0.1&#124;<3.0.57</code> | 2026-09-08 |
| Application | `phpseclib/phpseclib` | [PKSA-h7cz-q7zq-mdkt](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-w3p9-g4p2-h3rr) | Unspecified | <code>>=4.0.0,<4.0.3&#124;>=3.0.0,<3.0.58&#124;>=2.0.0,<2.0.56&#124;>=1.0.0,<1.0.31</code> | 2026-11-02 |
| Application | `symfony/filesystem` | [CVE-2026-135803](https://symfony.com/cve-2026-135803) | Unspecified | <code>>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Application | `symfony/http-foundation` | [CVE-2026-108082](https://symfony.com/cve-2026-108082) | high | <code>>=5.4.1,<5.4.54&#124;>=6.0.1,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.46&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.19&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.7</code> | 2026-09-15 |
| Application | `symfony/http-foundation` | [CVE-2026-135802](https://symfony.com/cve-2026-135802) | Unspecified | <code>>=2.0.0,<2.1.0&#124;>=2.1.0,<2.2.0&#124;>=2.2.0,<2.3.0&#124;>=2.3.0,<2.4.0&#124;>=2.4.0,<2.5.0&#124;>=2.5.0,<2.6.0&#124;>=2.6.0,<2.7.0&#124;>=2.7.0,<2.8.0&#124;>=2.8.0,<3.0.0&#124;>=3.0.0,<3.1.0&#124;>=3.1.0,<3.2.0&#124;>=3.2.0,<3.3.0&#124;>=3.3.0,<3.4.0&#124;>=3.4.0,<4.0.0&#124;>=4.0.0,<4.1.0&#124;>=4.1.0,<4.2.0&#124;>=4.2.0,<4.3.0&#124;>=4.3.0,<4.4.0&#124;>=4.4.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Application | `symfony/http-foundation` | [CVE-2026-135801](https://symfony.com/cve-2026-135801) | Unspecified | <code>>=5.4.50,<5.4.56&#124;>=6.4.29,<6.4.50&#124;>=7.3.7,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Application | `symfony/http-foundation` | [CVE-2026-118514](https://symfony.com/cve-2026-118514) | Unspecified | <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Application | `symfony/http-kernel` | [CVE-2026-123339](https://github.com/symfony/symfony/security/advisories/GHSA-wg5q-m2ww-f3c9) | Unspecified | <code>>=2.8.44,<3.0.0&#124;>=3.4.14,<4.0.0&#124;>=4.0.14,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Application | `symfony/mime` | [CVE-2026-45070](https://symfony.com/cve-2026-45070) | medium | <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.55&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.49&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.22&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.10</code> | 2026-10-28 |
| Application | `symfony/routing` | [CVE-2026-118516](https://symfony.com/cve-2026-118516) | Unspecified | <code>>=4.1.0,<4.2.0&#124;>=4.2.0,<4.3.0&#124;>=4.3.0,<4.4.0&#124;>=4.4.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Application | `symfony/yaml` | [CVE-2026-109413](https://symfony.com/cve-2026-109413) | high | <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.54&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.45&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.18&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.6</code> | 2026-08-30 |
| Application | `symfony/yaml` | [CVE-2026-123792](https://github.com/symfony/symfony/security/advisories/GHSA-hwfg-qwvh-2wfx) | Unspecified | <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Repository root | `laravel/framework` | [CVE-2026-102279](https://github.com/advisories/GHSA-jh5r-qr3c-85q8) | low | <code>>=13.0.0,<13.30.0&#124;<12.69.0</code> | 2026-09-29 |
| Repository root | `laravel/framework` | [CVE-2026-114508](https://github.com/advisories/GHSA-5wcm-3v2w-8362) | medium | <code>>=13.0.0,<13.27.0&#124;>=12.45.0,<12.68.0</code> | 2026-10-23 |
| Repository root | `laravel/framework` | [CVE-2026-114509](https://github.com/advisories/GHSA-f9x3-7vq9-cph6) | critical | <code><10.50.4&#124;>=11.0.0,<11.56.1&#124;>=12.0.0,<12.68.0&#124;>=13.0.0,<13.27.0</code> | 2026-10-23 |
| Repository root | `laravel/framework` | [CVE-2026-128083](https://github.com/advisories/GHSA-63hm-g96r-2m2q) | low | <code>>=13.0.0,<13.40.0&#124;<12.71.0</code> | 2026-11-13 |
| Repository root | `league/commonmark` | [PKSA-m4t9-vsgq-8khn](https://github.com/advisories/GHSA-3q6v-r5mr-hxv8) | high | `>=2.0.0,<=2.10.1` | 2026-09-30 |
| Repository root | `league/commonmark` | [PKSA-m2dq-1fhr-29b1](https://github.com/advisories/GHSA-97jj-33gv-5xf9) | medium | `>=1.3.0,<=2.10.1` | 2026-09-30 |
| Repository root | `symfony/http-foundation` | [CVE-2026-108082](https://symfony.com/cve-2026-108082) | high | <code>>=5.4.1,<5.4.54&#124;>=6.0.1,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.46&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.19&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.7</code> | 2026-09-15 |
| Repository root | `symfony/http-foundation` | [CVE-2026-135802](https://symfony.com/cve-2026-135802) | Unspecified | <code>>=2.0.0,<2.1.0&#124;>=2.1.0,<2.2.0&#124;>=2.2.0,<2.3.0&#124;>=2.3.0,<2.4.0&#124;>=2.4.0,<2.5.0&#124;>=2.5.0,<2.6.0&#124;>=2.6.0,<2.7.0&#124;>=2.7.0,<2.8.0&#124;>=2.8.0,<3.0.0&#124;>=3.0.0,<3.1.0&#124;>=3.1.0,<3.2.0&#124;>=3.2.0,<3.3.0&#124;>=3.3.0,<3.4.0&#124;>=3.4.0,<4.0.0&#124;>=4.0.0,<4.1.0&#124;>=4.1.0,<4.2.0&#124;>=4.2.0,<4.3.0&#124;>=4.3.0,<4.4.0&#124;>=4.4.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Repository root | `symfony/http-foundation` | [CVE-2026-135801](https://symfony.com/cve-2026-135801) | Unspecified | <code>>=5.4.50,<5.4.56&#124;>=6.4.29,<6.4.50&#124;>=7.3.7,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Repository root | `symfony/http-foundation` | [CVE-2026-118514](https://symfony.com/cve-2026-118514) | Unspecified | <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Repository root | `symfony/http-foundation` | [CVE-2026-121619](https://github.com/symfony/symfony/security/advisories/GHSA-xg2q-4rrq-657q) | Unspecified | <code>>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Repository root | `symfony/http-kernel` | [CVE-2026-123339](https://github.com/symfony/symfony/security/advisories/GHSA-wg5q-m2ww-f3c9) | Unspecified | <code>>=2.8.44,<3.0.0&#124;>=3.4.14,<4.0.0&#124;>=4.0.14,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
| Repository root | `symfony/mime` | [CVE-2026-45070](https://symfony.com/cve-2026-45070) | medium | <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.55&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.49&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.22&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.10</code> | 2026-10-28 |
| Repository root | `symfony/routing` | [CVE-2026-118516](https://symfony.com/cve-2026-118516) | Unspecified | <code>>=4.1.0,<4.2.0&#124;>=4.2.0,<4.3.0&#124;>=4.3.0,<4.4.0&#124;>=4.4.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code> | 2026-11-04 |
