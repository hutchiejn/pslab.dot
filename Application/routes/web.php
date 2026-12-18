<?php

use App\Http\Controllers\BlogController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
 */

Route::get('cronjob', 'CronJobController@run')->name('cronjob')->middleware('demo:GET');
Route::view('maintenance', 'maintenance')->name('maintenance');
Route::post('stripe/webhook', 'Gateways\StripeWebhookController@handle')
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
    ])
    ->name('stripe.webhook');
Route::post('api/v1/bot/webhook/{webhookToken}', 'Webhooks\TradingViewBotWebhookController@handle')
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
    ])
    ->middleware([
        'throttle:120,1',
        \App\Http\Middleware\TradingViewWebhookMiddleware::class,
    ])
    ->name('tradingview-bots.webhook');
Route::post('webhooks/tradingview/{webhookToken}', 'Webhooks\TradingViewBotWebhookController@handle')
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
    ])
    ->middleware([
        'throttle:120,1',
        \App\Http\Middleware\TradingViewWebhookMiddleware::class,
    ])
    ->name('tradingview-bots.webhook.legacy');
Route::post('webhooks/telegram', 'Webhooks\TelegramWebhookController@handle')
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
    ])
    ->middleware([
        'throttle:telegram-webhook',
        \App\Http\Middleware\VerifyTelegramWebhookSecret::class,
    ])
    ->name('telegram.webhook');


Route::get('copy-trade/{shareCode}', 'Web\BotCopyAcceptController@show')
    ->middleware(['oauth.complete', '2fa.verify'])
    ->name('copy-trade.show');
Route::post('copy-trade/{shareCode}/accept', 'Web\BotCopyAcceptController@accept')
    ->middleware(['auth', 'oauth.complete', 'verified', '2fa.verify', 'impersonation.bot-create.block'])
    ->name('copy-trade.accept');

Route::group(localizeOptions(), function () {
    Route::middleware('maintenance')->group(function () {
        Route::name('ipn.')->prefix('ipn')->namespace('Gateways')->group(function () {
            Route::get('paypal_express', 'PaypalExpressController@ipn')->name('paypal_express');
            Route::get('stripe_checkout', 'StripeCheckoutController@ipn')->name('stripe_checkout');
            Route::get('mollie', 'MollieController@ipn')->name('mollie');
            Route::post('razorpay', 'RazorpayController@ipn')->name('razorpay');
        });

        Route::get('r/{code}', 'ReferralController@visit')->name('referral.visit');

        Auth::routes(['verify' => true]);
        Route::get('cookie/accept', 'ExtraController@cookie')->middleware('ajax.only');
        Route::get('popup/close', 'ExtraController@popup')->middleware('ajax.only');

        Route::group(['namespace' => 'Auth'], function () {
            Route::get('login', 'LoginController@showLoginForm')->name('login');
            Route::post('login', 'LoginController@login');
            Route::post('logout', 'LoginController@logout')->name('logout');
            Route::match(['get', 'post'], 'logout/bridge', 'LoginController@showLogoutBridge')
                ->name('logout.bridge')
                ->middleware('signed:relative');

            Route::middleware(['disable.registration'])->group(function () {
                Route::get('register', 'RegisterController@showRegistrationForm')->name('register');
                Route::post('register', 'RegisterController@register')->middleware('check.registration');
            });
            Route::get('register/success', 'RegisterController@showSuccess')
                ->middleware('auth')
                ->name('register.success');

            Route::name('oauth.')->prefix('oauth')->group(function () {
                Route::middleware('demo:GET')->group(function () {
                    Route::get('{provider}', 'OAuthController@redirectToProvider')->name('login');
                    Route::get('{provider}/callback', 'OAuthController@handleProviderCallback')->name('callback');
                });
                Route::middleware('auth')->group(function () {
                    Route::get('data/complete', 'OAuthController@showCompleteForm');
                    Route::post('data/complete', 'OAuthController@complete')->name('data.complete');
                });
            });

            Route::get('password/reset', 'ForgotPasswordController@showLinkRequestForm')->name('password.request');
            Route::post('password/email', 'ForgotPasswordController@sendResetLinkEmail')->name('password.email');
            Route::get('password/reset/{token}', 'ResetPasswordController@showResetForm')->name('password.reset');
            Route::post('password/reset', 'ResetPasswordController@reset')->name('password.update');

            Route::get('email/verify', 'VerificationController@show')->name('verification.notice');
            Route::post('email/verify/email/change', 'VerificationController@changeEmail')->name('change.email');
            Route::get('email/verify/{id}/{hash}', 'VerificationController@verify')->name('verification.verify');
            Route::post('email/resend', 'VerificationController@resend')->name('verification.resend');
        });

        Route::group(['namespace' => 'Auth', 'middleware' => ['auth', 'verified']], function () {
            Route::get('2fa/verify', 'TwoFactorController@show2FaVerifyForm')->name('2fa.verify');
            Route::post('2fa/verify', 'TwoFactorController@verify2fa');
        });

        Route::group(['prefix' => 'user', 'namespace' => 'User', 'middleware' => ['auth', 'oauth.complete', 'verified', '2fa.verify']], function () {
            Route::get('/', function () {
                return redirect()->route('user.dashboard.index');
            });

            Route::name('checkout.')->prefix('checkout')->group(function () {
                Route::get('{checkout_id}', 'CheckoutController@index')->name('index');
                Route::post('{checkout_id}/coupon/apply', 'CheckoutController@applyCoupon')->name('coupon.apply');
                Route::post('{checkout_id}/coupon/remove', 'CheckoutController@removeCoupon')->name('coupon.remove');
                Route::post('{checkout_id}/proccess', 'CheckoutController@proccess')->name('proccess');
            });

            Route::name('user.')->group(function () {
                Route::name('dashboard.')->prefix('dashboard')->group(function () {
                    Route::get('/', 'DashboardController@index')->name('index');
                    Route::post('{id}/update', 'DashboardController@update')->name('update');
                    Route::delete('{id}', 'DashboardController@destroy')->name('destroy');
                });

                Route::get('operations', 'OperationsController@index')->name('operations.index');

                Route::view('tutorials/tradingview', 'user.tutorials.tradingview')->name('tutorials.tradingview');

                Route::name('exchange-accounts.')->prefix('exchange-accounts')->group(function () {
                    Route::get('/', 'ExchangeAccountController@index')->name('index');
                    Route::get('create', 'ExchangeAccountController@create')->middleware('impersonation.exchange.block')->name('create');
                    Route::post('/', 'ExchangeAccountController@store')->middleware('impersonation.exchange.block')->name('store');
                    Route::get('{exchangeApiKey}/edit', 'ExchangeAccountController@edit')->middleware('impersonation.exchange.block')->name('edit');
                    Route::put('{exchangeApiKey}', 'ExchangeAccountController@update')->middleware('impersonation.exchange.block')->name('update');
                    Route::post('{exchangeApiKey}/test', 'ExchangeAccountController@test')
                        ->middleware('impersonation.exchange.block')
                        ->middleware('throttle:exchange-account-test')
                        ->name('test');
                    Route::delete('{exchangeApiKey}', 'ExchangeAccountController@destroy')->middleware('impersonation.exchange.block')->name('destroy');
                });

                Route::name('impersonation.')->prefix('impersonation')->group(function () {
                    Route::post('leave', 'ImpersonationController@leave')
                        ->middleware('throttle:20,1')
                        ->name('leave');
                });

                Route::name('bots.')->prefix('bots')->group(function () {
                    Route::get('/', 'BotController@index')->name('index');
                    Route::get('create', 'BotController@create')->middleware('impersonation.bot-create.block')->name('create');
                    Route::post('/', 'BotController@store')->middleware('impersonation.bot-create.block')->name('store');
                    Route::get('{bot}', 'BotController@show')->name('show');
                    Route::get('{bot}/logs', 'BotController@logs')->name('logs');
                    Route::get('{bot}/snapshot', 'BotController@snapshot')->name('snapshot');
                    Route::get('{bot}/edit', 'BotController@edit')->name('edit');
                    Route::put('{bot}', 'BotController@update')->name('update');
                    Route::patch('{bot}/copy-symbol-filter', 'BotController@updateCopySymbolFilter')->name('copy-symbol-filter.update');
                    Route::post('{bot}/pause', 'BotController@pause')->name('pause');
                    Route::post('{bot}/resume', 'BotController@resume')->name('resume');
                    Route::post('{bot}/confirm-exchange-flat', 'BotController@confirmExchangeFlat')->name('confirm-exchange-flat');
                    Route::post('{bot}/rotate-webhook-token', 'BotController@rotateWebhookToken')->name('rotate-webhook-token');
                    Route::post('{bot}/open-position', 'BotController@openPosition')->name('open-position');
                    Route::post('{bot}/execution-targets', 'BotController@addExecutionTarget')->middleware('impersonation.bot-create.block')->name('execution-targets.store');
                    Route::patch('{bot}/execution-targets/{target}', 'BotController@updateExecutionTarget')->name('execution-targets.update');
                    Route::patch('{bot}/entry-direction', 'BotController@updateEntryDirection')->name('entry-direction.update');
                    Route::patch('{bot}/execution-rules', 'BotController@updateExecutionRules')->name('execution-rules.update');
                    Route::patch('{bot}/execution-end-date', 'BotController@updateExecutionEndDate')->name('execution-end-date.update');
                    Route::patch('{bot}/entry-execution-limit', 'BotController@updateEntryExecutionLimit')->name('entry-execution-limit.update');
                    Route::post('{bot}/close-position', 'BotController@closePosition')->name('close-position');
                    Route::post('{bot}/scale-in', 'BotController@scaleIn')->name('scale-in');
                    Route::post('{bot}/add-margin', 'BotController@addMargin')->name('add-margin');
                    Route::get('{bot}/scheduled-actions/price', 'BotController@scheduledActionPrice')->name('scheduled-actions.price');
                    Route::post('{bot}/scheduled-actions', 'BotController@scheduleAction')->name('scheduled-actions.store');
                    Route::delete('{bot}/scheduled-actions/{scheduledAction}', 'BotController@cancelScheduledAction')->name('scheduled-actions.destroy');
                    Route::match(['post', 'put'], '{bot}/sl-tp', 'BotController@updateSlTp')->name('sl-tp');
                    Route::post('{bot}/duplicate', 'BotController@duplicate')->name('duplicate');
                    Route::get('{bot}/shares', 'BotShareController@index')->name('shares.index');
                    Route::post('{bot}/shares', 'BotShareController@store')->name('shares.store');
                    Route::patch('{bot}/shares/settings', 'BotShareController@updateSettings')->name('shares.settings.update');
                    Route::delete('{bot}/shares/{share}', 'BotShareController@destroy')->name('shares.destroy');
                    Route::post('{bot}/shares/{copier}/toggle', 'BotShareController@toggleCopier')->name('shares.copier.toggle');
                });

                Route::name('settings.')->prefix('settings')->group(function () {
                    Route::get('/', 'SettingsController@index')->name('index');
                    Route::post('details/update', 'SettingsController@detailsUpdate')->name('details.update');
                    Route::get('telegram', 'TelegramSettingsController@index')->name('telegram');
                    Route::post('telegram/connect', 'TelegramSettingsController@connect')->middleware('throttle:telegram-pairing')->name('telegram.connect');
                    Route::post('telegram/disconnect', 'TelegramSettingsController@disconnect')->middleware('throttle:telegram-pairing')->name('telegram.disconnect');
                    Route::post('telegram/test', 'TelegramSettingsController@test')->middleware('throttle:telegram-test')->name('telegram.test');
                    Route::post('telegram/preferences', 'TelegramSettingsController@updatePreferences')->name('telegram.preferences');
                    Route::get('access', 'SettingsController@access')->middleware('frontend.scripts.disabled')->name('access');
                    Route::get('access/scripts', 'SettingsController@getScriptAccess')->middleware('frontend.scripts.disabled')->name('access.scripts');
                    Route::get('affiliate', 'AffiliateController@index')->name('affiliate');
                    Route::get('affiliate/materials', 'AffiliateMaterialController@index')->name('affiliate.materials');
                    Route::get('affiliate/materials/{material}/preview', 'AffiliateMaterialController@preview')->name('affiliate.materials.preview');
                    Route::get('affiliate/materials/{material}/download', 'AffiliateMaterialController@download')->name('affiliate.materials.download');
                    Route::post('affiliate/payout', 'AffiliateController@updatePayout')->name('affiliate.payout');
                    Route::post('affiliate/request-payout', 'AffiliateController@requestPayout')->name('affiliate.request-payout');
                    Route::get('subscription', 'SettingsController@subscription')->name('subscription');
                    Route::get('billing', 'SettingsController@billing')->name('billing');
                    Route::match(['get', 'post'], 'subscription/manage-billing', 'SettingsController@manageBilling')->name('subscription.manage-billing');
                    Route::post('billing/setup-intent', 'SettingsController@billingSetupIntent')->middleware('throttle:billing-setup-intent')->name('billing.setup-intent');
                    Route::post('billing/payment-method', 'SettingsController@billingUpdatePaymentMethod')->middleware('throttle:billing-payment-method')->name('billing.payment-method');
                    Route::post('billing/cancel', 'SettingsController@billingCancel')->middleware('throttle:billing-subscription-cancel')->name('billing.cancel');
                    Route::post('billing/resume', 'SettingsController@billingResume')->middleware('throttle:billing-subscription-resume')->name('billing.resume');
                    Route::get('subscription/success/{checkout_id}', 'SettingsController@subscriptionSuccess')->name('subscription.success');
                    Route::post('set-tradingview-username', 'SettingsController@setTradingViewUsername')->middleware('frontend.scripts.disabled')->name('set-tradingview-username');
                    Route::get('payment-history', 'SettingsController@paymentHistory')->name('payment-history');
                    Route::get('password', 'SettingsController@password')->name('password');
                    Route::post('password/update', 'SettingsController@passwordUpdate')->name('password.update');
                    Route::get('2fa', 'SettingsController@towFactor')->name('2fa');
                    Route::post('2fa/enable', 'SettingsController@towFactorEnable')->name('2fa.enable');
                    Route::post('2fa/disabled', 'SettingsController@towFactorDisable')->name('2fa.disable');
                });
            });
        });
        Route::middleware(['oauth.complete', 'verified', '2fa.verify'])->group(function () {
            // New landing page as homepage
            Route::get('/', 'GlobalController@home')->name('home');
            Route::get('/api/strategies/{id}', 'LandingController@getStrategy')->middleware('frontend.scripts.disabled')->name('landing.strategy');
            Route::post('/api/check-username', 'LandingController@checkUsername')->middleware('frontend.scripts.disabled')->name('landing.check-username');
            Route::get('/api/username-status', 'LandingController@getUsernameStatus')->middleware('frontend.scripts.disabled')->name('landing.username-status');
            Route::post('/api/check-strategy-data', 'LandingController@checkStrategyData')->middleware('frontend.scripts.disabled')->name('landing.check-strategy-data');
            
            // Strategy analyzer API routes with usage tracking
            Route::post('/api/strategy-metrics', 'LandingController@getStrategyMetrics')
                ->name('landing.strategy-metrics')
                ->middleware('tool.tracking:strategy-analyzer');
            
            // Strategy details - no rate limiting (metadata only)
            Route::post('/api/strategy-details', 'LandingController@getStrategyDetails')
                ->name('landing.strategy-details');
            
            // Access Status API - requires authentication
            Route::get('/api/access-status', 'Api\AccessStatusController@index')
                ->name('api.access-status')
                ->middleware(['auth:web', 'throttle:60,1', 'frontend.scripts.disabled']);
            Route::get('api/tool-auth-status/{toolName}', 'GlobalController@getToolAuthStatus')
                ->name('api.tool-auth-status')
                ->middleware(['tool.auth.bridge', 'tool.domain.cors']);
            
            // Static pages
            Route::get('/about', 'LandingController@about')->name('about');
            Route::view('/copy-trading', 'landing.pages.copy-trading')->name('copy-trading');
            Route::get('/affiliates', 'LandingController@affiliates')->name('affiliates');
            Route::get('/affiliates/terms', 'LandingController@affiliateTerms')->name('affiliates.terms');
            Route::get('/terms', 'LandingController@terms')->name('terms');
            Route::get('/privacy', 'LandingController@privacy')->name('privacy');
            Route::get('/refund', 'LandingController@refund')->name('refund');
            Route::get('/disclaimer', 'LandingController@disclaimer')->name('disclaimer');

            Route::get('/learn', 'LearnController@index')->name('learn.index');

            foreach (array_keys(config('guide-clusters')) as $clusterKey) {
                Route::get('/'.$clusterKey, fn () => app(BlogController::class)->guideHub($clusterKey))
                    ->name($clusterKey.'.index');

                foreach (config($clusterKey) as $slug => $guide) {
                    if (isset($guide['view'])) {
                        Route::get('/'.$clusterKey.'/'.$slug, fn () => app(BlogController::class)->guide($clusterKey, $slug))
                            ->name($clusterKey.'.'.$slug);
                    }
                }

                Route::get('/'.$clusterKey.'/{slug}', fn (string $slug) => app(BlogController::class)->guide($clusterKey, $slug))
                    ->name($clusterKey.'.show');
                Route::get('/'.$clusterKey.'/{slug}/{articleSlug}', fn (string $slug, string $articleSlug) => app(BlogController::class)->guide($clusterKey, $slug, $articleSlug))
                    ->name($clusterKey.'.article');
            }
            
            // Canonical destinations for older public and account entry points.
            Route::get('/blogs', fn () => redirect()->route('blog.index', request()->query(), 301))
                ->middleware('disable.blog');
            foreach ([
                '/pages/privacy-policy' => 'privacy',
                '/privacy-policy' => 'privacy',
                '/pages/about' => 'about',
                '/terms-of-use' => 'terms',
                '/dashboard' => 'user.dashboard.index',
                '/user/packages/1/3' => 'pricing',
                '/user/packages/1/1' => 'pricing',
            ] as $legacyPath => $destination) {
                Route::get($legacyPath, fn () => redirect()->route($destination, request()->query(), 301));
            }

            // Retired homepages share the current homepage and canonical branding.
            Route::get('/pages/home', 'GlobalController@legacyHome');
            Route::get('/old-home', 'GlobalController@legacyHome')->name('old-home');
            Route::get('/load-more-scripts', 'HomeController@loadMoreScripts')->name('home.load-more-scripts');

            Route::name('images.')->prefix('images')->group(function () {
                Route::get('/explore', 'ImageController@index')->name('index');
                Route::post('generate', 'ImageController@generator')->name('generator');
                Route::get('{id}/view', 'ImageController@show')->name('show');
                Route::get('download/{id}/{name}', 'ImageController@download')->name('download');
            });

            Route::get('features', 'GlobalController@features')->name('features')->middleware('disable.features');

            Route::get('pricing', 'GlobalController@pricing')->name('pricing');
            Route::post('pricing/{id}/{type}', 'SubscribeController@subscribe')->name('subscribe');

            Route::middleware('marketplace.available')->group(function () {
                // Legacy Public Bots URLs permanently redirect to the Marketplace while it is available.
                Route::get('bots/public', 'PublicBotController@redirectLegacyIndex');
                Route::get('bots/public/{slug}', 'PublicBotController@redirectLegacyShow');
                Route::post('bots/public/{slug}/copy', 'PublicBotController@copy')->middleware('auth');
                Route::name('public-bots.')->prefix('marketplace')->group(function () {
                    Route::get('/', 'PublicBotController@index')->name('index');
                    Route::get('{slug}/copiers', 'PublicBotController@copiers')
                        ->middleware('throttle:30,1')
                        ->name('copiers');
                    Route::get('{slug}', 'PublicBotController@show')->name('show');
                    Route::post('{slug}/copy', 'PublicBotController@copy')->middleware('auth')->name('copy');
                });
            });

            Route::post('tools/analytics', 'ToolAnalyticsController@store')->middleware('throttle:60,1')->name('tools.analytics');
            Route::get('tools', 'CryptoToolsController@index')->name('tools');
            Route::get('tools/strategy-analyzer', 'GlobalController@strategyAnalyzer')->name('tools.strategy-analyzer');
            Route::get('tools/strategy-performance-table', 'GlobalController@strategyPerformanceTable')->name('tools.strategy-performance-table');
            Route::get('tools/tradingview-strategy-tester', 'GlobalController@tradingviewAnalyzer')->name('tools.tradingview-strategy-tester');
            Route::get('tools/{tool}', 'CryptoToolsController@show')
                ->whereIn('tool', array_keys(config('crypto-tools')))->name('tools.crypto');
            
            // Tool usage info API
            Route::get('api/tool-usage-info/{toolName}', 'GlobalController@getToolUsageInfo')
                ->name('api.tool-usage-info')
                ->middleware(['tool.auth.bridge', 'tool.domain.cors']);
            
            // Tool routes with usage tracking
            Route::post('tools/tradingview-strategy-tester/upload', 'GlobalController@tradingviewAnalyzerUpload')
                ->name('tools.tradingview-strategy-tester.upload')
                ->middleware(['tool.auth.bridge', 'tool.domain.cors', 'tool.tracking:tradingview-analyzer']);
            Route::post('tools/tradingview-strategy-tester/calculate', 'GlobalController@tradingviewAnalyzerCalculate')
                ->name('tools.tradingview-strategy-tester.calculate')
                ->middleware(['tool.auth.bridge', 'tool.domain.cors', 'tool.tracking:tradingview-analyzer']);
            Route::post('tools/tradingview-strategy-tester/render', 'GlobalController@tradingviewAnalyzerRender')
                ->name('tools.tradingview-strategy-tester.render')
                ->middleware(['tool.auth.bridge', 'tool.domain.cors']);
            Route::post('tools/strategy-performance-table/calculate', 'GlobalController@strategyPerformanceTableCalculate')
                ->name('tools.strategy-performance-table.calculate');

            Route::name('blog.')->prefix('blog')->middleware('disable.blog')->group(function () {
                Route::get('/', 'BlogController@index')->name('index');
                Route::get('categories', 'BlogController@categories')->name('categories');
                Route::get('categories/{slug}', 'BlogController@category')->name('category');
                Route::get('articles', 'BlogController@articles');
                Route::get('articles/{slug}', 'BlogController@article');
                Route::post('articles/{slug}', 'BlogController@comment')->name('article');
            });

            Route::get('faqs', 'LandingController@faqs')->name('faqs')->middleware('disable.faqs');

            Route::name('scripts.')->prefix('scripts')->middleware('frontend.scripts.disabled')->group(function () {
                Route::get('/', 'ScriptController@index')->name('index');
                Route::get('{slug}', 'ScriptController@show')->name('show');
                Route::post('{slug}/calculate-performance', 'ScriptController@calculatePerformance')->name('calculate-performance');
            });

            Route::middleware('disable.contact')->group(function () {
                Route::get('contact-us', 'GlobalController@contact');
                Route::post('contact-us', 'GlobalController@contactSend')->name('contact');
            });

            $actions = config('system.install.complete') ? settings('actions') : false;
            if ($actions && is_object($actions) && isset($actions->language_type) && !$actions->language_type) {
                Route::get('{lang}', 'LocalizationController@localize')->where('lang', '^[a-z]{2}$')->name('localize');
            }

            Route::get('{slug}', 'GlobalController@page')->name('page');
        });
    });
});
