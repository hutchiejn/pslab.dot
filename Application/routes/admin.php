<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
|
| Here is where you can register admin routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
 */
Route::group(['middleware' => 'notInstalled', 'prefix' => adminPath(), 'namespace' => 'Admin'], function () {
    Route::name('admin.')->namespace('Auth')->group(function () {
        Route::get('/', 'LoginController@redirectToLogin')->name('index');
        Route::get('login', 'LoginController@showLoginForm')->name('login');
        Route::post('login', 'LoginController@login')->name('login.store');
        Route::get('password/reset', 'ForgotPasswordController@showLinkRequestForm')->name('password.reset');
        Route::post('password/reset', 'ForgotPasswordController@sendResetLinkEmail');
        Route::get('password/reset/{token}', 'ResetPasswordController@showResetForm')->name('password.reset.link');
        Route::post('password/reset/change', 'ResetPasswordController@reset')->name('password.reset.change');
        Route::post('logout', 'LoginController@logout')->name('logout');
        Route::middleware('admin')->group(function () {
            Route::get('2fa/verify', 'TwoFactorController@show2FaVerifyForm')->name('2fa.verify');
            Route::post('2fa/verify', 'TwoFactorController@verify2fa');
        });
    });

    Route::middleware(['admin', 'admin.2fa'])->group(function () {
        Route::name('admin.')->middleware('demo')->group(function () {
            Route::group(['prefix' => 'dashboard'], function () {
                Route::get('/', 'DashboardController@index')->name('dashboard');
                Route::get('charts/earnings', 'DashboardController@earningsChartData')->middleware('ajax.only');
                Route::get('charts/users', 'DashboardController@usersChartData')->middleware('ajax.only');
                Route::get('charts/logs', 'DashboardController@logsChartData')->middleware('ajax.only');
            });

            Route::name('notifications.')->prefix('notifications')->group(function () {
                Route::get('/', 'NotificationController@index')->name('index');
                Route::get('view/{id}', 'NotificationController@view')->name('view');
                Route::get('readall', 'NotificationController@readAll')->name('readall');
                Route::delete('deleteallread', 'NotificationController@deleteAllRead')->name('deleteallread');
            });

            Route::name('users.')->prefix('users')->group(function () {
                Route::post('{user}/bot-demo-visibility', 'UserController@updateBotDemoVisibility')->name('bot-demo-visibility');
                Route::post('{user}/edit/change/avatar', 'UserController@changeAvatar');
                Route::delete('{user}/edit/delete/avatar', 'UserController@deleteAvatar')->name('deleteAvatar');
                Route::post('{user}/edit/sentmail', 'UserController@sendMail')->name('sendmail');
                Route::get('{user}/edit/logs', 'UserController@logs')->name('logs');
                Route::get('{user}/edit/logs/get/{userLog}', 'UserController@getLogs')->middleware('ajax.only');
                Route::get('logs/{ip}', 'UserController@logsByIp')->name('logsbyip');
                Route::get('impersonation/logs', 'UserController@impersonationLogs')->name('impersonation.logs');
                Route::post('{user}/impersonate', 'UserController@impersonate')
                    ->middleware('throttle:10,1')
                    ->name('impersonate');
                Route::post('impersonation/leave', 'UserController@leaveImpersonation')
                    ->middleware('throttle:20,1')
                    ->name('impersonation.leave');
            });
            Route::resource('users', 'UserController');

            Route::name('images.')->prefix('images')->group(function () {
                Route::get('/', 'GeneratedImageController@index')->name('index');
                Route::get('{image}/download', 'GeneratedImageController@download')->name('download');
                Route::get('{image}/edit', 'GeneratedImageController@edit')->name('edit');
                Route::post('{image}/update', 'GeneratedImageController@update')->name('update');
                Route::delete('{image}', 'GeneratedImageController@destroy')->name('destroy');
                Route::post('multiDelete', 'GeneratedImageController@multiDelete')->name('multiDelete');
            });

            Route::resource('subscriptions', 'SubscriptionController');

            Route::resource('transactions', 'TransactionController');

            Route::resource('plans', 'PlanController');

            Route::name('affiliates.')->prefix('affiliates')->group(function () {
                Route::get('materials/{material}/preview', 'AffiliateMaterialController@preview')->name('materials.preview');
                Route::resource('materials', 'AffiliateMaterialController')->except('show');
                Route::get('/', 'AffiliateController@index')->name('index');
                Route::get('commissions', 'AffiliateController@commissions')->name('commissions');
                Route::post('commissions/{commission}/status', 'AffiliateController@updateCommissionStatus')->name('commissions.status');
                Route::get('payout-requests', 'AffiliateController@payoutRequests')->name('payout-requests');
                Route::get('payout-requests/{payoutRequest}', 'AffiliateController@showPayoutRequest')->name('payout-requests.show');
                Route::post('payout-requests/{payoutRequest}/status', 'AffiliateController@updatePayoutRequestStatus')->name('payout-requests.status');
                Route::get('{user}', 'AffiliateController@show')->name('show');
            });


            Route::namespace('Scripts')->group(function () {
                Route::name('scripts.')->prefix('scripts')->group(function () {
                    Route::get('categories/slug', 'ScriptCategoryController@slug')->name('scripts.categories.slug');
                    Route::resource('categories', 'ScriptCategoryController')->except(['show']);

                    Route::get('markets/slug', 'MarketController@slug')->name('markets.slug');
                    Route::resource('markets', 'MarketController')->except(['show']);

                    Route::get('slug', 'ScriptController@slug')->name('slug');
                    Route::post('{category_id}/upload', 'FileController@upload')->name('upload');
                    Route::post('{category_id}/files/load', 'FileController@loadFiles')->name('files.load');
                    Route::delete('{category_id}/files/{id}/delete', 'FileController@deleteFile')->name('files.delete');

                    Route::get('plan-items', 'ScriptController@planItems')->name('plan-items');
                    Route::post('{script}/toggle-status', 'ScriptController@toggleStatus')->name('toggle-status');
                });

                Route::resource('scripts', 'ScriptController')->except(['show']);
            });

            Route::resource('coupons', 'CouponController');

            Route::name('contacts.')->prefix('contacts')->group(function () {
                Route::get('/', 'ContactController@index')->name('index');
                Route::get('{id}', 'ContactController@show')->name('show');
                Route::post('{id}/reply', 'ContactController@reply')->name('reply');
                Route::delete('{id}', 'ContactController@destroy')->name('destroy');
            });

            Route::name('tradingview.')->prefix('tradingview')->group(function () {
                Route::get('pending', 'TradingviewController@pending')->name('pending');
                Route::get('approved', 'TradingviewController@approved')->name('approved');
                Route::get('partial', 'TradingviewController@partial')->name('partial');
                Route::get('expired', 'TradingviewController@expired')->name('expired');
                Route::get('declined', 'TradingviewController@declined')->name('declined');
                Route::get('removed', 'TradingviewController@removed')->name('removed');
                Route::get('{tradingviewUsername}/script-access', 'TradingviewController@showScriptAccess')->name('script-access.show');
                Route::post('{tradingviewUsername}/script-access', 'TradingviewController@updateScriptAccess')->name('script-access.update');
                Route::post('{tradingviewUsername}/bulk-script-access', 'TradingviewController@bulkUpdateScriptAccess')->name('script-access.bulk-update');
                Route::post('{tradingviewUsername}/remove-script-access', 'TradingviewController@removeScriptAccess')->name('script-access.remove');
                Route::post('{tradingviewUsername}/approve-with-access', 'TradingviewController@approveWithScriptAccess')->name('approve-with-access');
                Route::post('{tradingviewUsername}/approve', 'TradingviewController@approve')->name('approve');
                Route::post('{tradingviewUsername}/decline', 'TradingviewController@decline')->name('decline');
                Route::post('{tradingviewUsername}/remove', 'TradingviewController@remove')->name('remove');
                Route::post('{tradingviewUsername}/restore', 'TradingviewController@restore')->name('restore');
            });

            Route::name('trading-bots.')->prefix('trading-bots')->group(function () {
                Route::get('/', 'TradingBotController@overview')->name('overview');
                Route::get('public', 'TradingBotController@publicMarketplace')->name('public');
                Route::get('public/{bot}/edit', 'TradingBotController@editPublic')->name('public.edit');
                Route::post('public/{bot}', 'TradingBotController@updatePublic')->name('public.update');
                Route::post('public/{bot}/metrics-visibility', 'TradingBotController@updatePublicMetricsVisibility')->name('public.metrics-visibility');
                Route::post('public/{bot}/tradingview-history', 'TradingBotController@importTradingViewHistory')->name('public.tradingview-history.import');
                Route::delete('public/{bot}/tradingview-history', 'TradingBotController@clearTradingViewHistory')->name('public.tradingview-history.clear');
                Route::post('public/{bot}/synthetic-copiers', 'TradingBotController@storeSyntheticCopier')->name('public.synthetic-copiers.store');
                Route::post('public/{bot}/synthetic-copiers/random', 'TradingBotController@storeRandomSyntheticCopiers')->name('public.synthetic-copiers.random');
                Route::delete('public/{bot}/synthetic-copiers/{syntheticCopier}', 'TradingBotController@destroySyntheticCopier')->name('public.synthetic-copiers.destroy');
                Route::post('public/{bot}/unlist', 'TradingBotController@unlistPublic')->name('public.unlist');
                Route::get('bots', 'TradingBotController@bots')->name('bots');
                Route::post('bots/{bot}/execution-settings-access', 'TradingBotController@updateExecutionSettingsAccess')->name('bots.execution-settings-access');
                Route::post('bots/{bot}/pause', 'TradingBotController@pause')->name('bots.pause');
                Route::post('bots/{bot}/resume', 'TradingBotController@resume')->name('bots.resume');
                Route::post('symbols/collect', 'SymbolController@collect')->name('symbols.collect');
                Route::post('symbols/status', 'SymbolController@changeStatus')->name('symbols.status');
                Route::post('symbols/{symbol}/enable', 'SymbolController@enable')->name('symbols.enable');
                Route::post('symbols/{symbol}/disable', 'SymbolController@disable')->name('symbols.disable');
                Route::resource('symbols', 'SymbolController')->except(['show']);
                Route::get('webhook-logs', 'TradingBotController@webhookLogs')->name('webhook-logs');
                Route::get('order-logs', 'TradingBotController@orderLogs')->name('order-logs');
                Route::get('settings', 'TradingBotController@settings')->name('settings');
                Route::post('settings', 'TradingBotController@updateSettings')->name('settings.update');
                Route::get('testing-access', 'TradingBotController@testingAccess')->name('testing-access');
                Route::post('testing-access', 'TradingBotController@updateTestingAccess')->name('testing-access.update');
            });

            Route::name('exchanges.')->prefix('exchanges')->group(function () {
                Route::get('/', 'ExchangeController@index')->name('index');
                Route::get('{exchange}/edit', 'ExchangeController@edit')->name('edit');
                Route::post('{exchange}', 'ExchangeController@update')->name('update');
                Route::post('{exchange}/enable', 'ExchangeController@enable')->name('enable');
                Route::post('{exchange}/disable', 'ExchangeController@disable')->name('disable');
                Route::get('{exchange}/settings', 'ExchangeController@settings')->name('settings');
                Route::post('{exchange}/settings', 'ExchangeController@updateSettings')->name('settings.update');
            });

            Route::name('advertisements.')->prefix('advertisements')->group(function () {
                Route::get('/', 'AdvertisementController@index')->name('index');
                Route::get('{advertisement}/edit', 'AdvertisementController@edit')->name('edit');
                Route::post('{advertisement}', 'AdvertisementController@update')->name('update');
            });

            Route::name('tool-usage.')->prefix('tool-usage')->group(function () {
                Route::get('/', 'ToolUsageController@index')->name('index');
                Route::get('logs', 'ToolUsageController@logs')->name('logs');
                Route::get('fingerprints', 'ToolUsageController@fingerprints')->name('fingerprints');
                Route::get('fingerprints/{id}', 'ToolUsageController@fingerprintDetails')->name('fingerprint-details');
                Route::post('fingerprints/{id}/block', 'ToolUsageController@blockFingerprint')->name('block-fingerprint');
                Route::post('fingerprints/{id}/unblock', 'ToolUsageController@unblockFingerprint')->name('unblock-fingerprint');
                Route::get('daily-stats', 'ToolUsageController@dailyStats')->name('daily-stats');
                Route::get('abuse-report', 'ToolUsageController@abuseReport')->name('abuse-report');
            });
        });

        Route::namespace('Navigation')->prefix('navigation')->name('admin.')->middleware('demo')->group(function () {
            Route::post('navbarMenu/nestable', 'NavbarMenuController@nestable')->name('navbarMenu.nestable');
            Route::resource('navbarMenu', 'NavbarMenuController');
            Route::post('footerMenu/nestable', 'FooterMenuController@nestable')->name('footerMenu.nestable');
            Route::resource('footerMenu', 'FooterMenuController');
        });

        Route::group(['prefix' => 'blog', 'namespace' => 'Blog', 'middleware' => ['demo', 'disable.blog']], function () {
            Route::get('categories/slug', 'CategoryController@slug')->name('categories.slug');
            Route::resource('categories', 'CategoryController');
            Route::get('articles/slug', 'ArticleController@slug')->name('articles.slug');
            Route::get('articles/categories/{lang}', 'ArticleController@getCategories')->middleware('ajax.only');
            Route::resource('articles', 'ArticleController');
            Route::get('comments', 'CommentController@index')->name('comments.index');
            Route::get('comments/{id}/view', 'CommentController@viewComment')->middleware('ajax.only');
            Route::post('comments/{id}/update', 'CommentController@updateComment')->name('comments.update');
            Route::delete('comments/{id}', 'CommentController@destroy')->name('comments.destroy');
        });

        Route::group(['prefix' => 'settings', 'namespace' => 'Settings', 'middleware' => 'demo', 'as' => 'admin.settings.'], function () {
            Route::get('general', 'GeneralController@index')->name('general');
            Route::post('general/update', 'GeneralController@update')->name('general.update');

            Route::get('generation', 'GenerationController@index')->name('generation');
            Route::post('generation/update', 'GenerationController@update')->name('generation.update');

            Route::name('engines.')->prefix('engines')->group(function () {
                Route::get('/', 'EngineController@index')->name('index');
                Route::get('{engine}/edit', 'EngineController@edit')->name('edit');
                Route::post('{engine}', 'EngineController@update')->name('update');
                Route::post('{engine}/default', 'EngineController@setDefault')->name('default');
            });

            Route::name('oauth-providers.')->prefix('oauth-providers')->group(function () {
                Route::get('/', 'OAuthProviderController@index')->name('index');
                Route::get('{oauthProvider}/edit', 'OAuthProviderController@edit')->name('edit');
                Route::post('{oauthProvider}', 'OAuthProviderController@update')->name('update');
                Route::post('{oauthProvider}/default', 'OAuthProviderController@makeDefault')->name('default');
            });

            Route::name('storage.')->prefix('storage')->group(function () {
                Route::get('/', 'StorageController@index')->name('index');
                Route::get('edit/{storageProvider}', 'StorageController@edit')->name('edit');
                Route::post('edit/{storageProvider}', 'StorageController@update')->name('update');
                Route::post('connect/{storageProvider}', 'StorageController@storageTest')->name('test');
                Route::post('default/{storageProvider}', 'StorageController@setDefault')->name('default');
            });

            Route::name('captcha-providers.')->prefix('captcha-providers')->group(function () {
                Route::get('/', 'CaptchaProviderController@index')->name('index');
                Route::get('{captchaProvider}/edit', 'CaptchaProviderController@edit')->name('edit');
                Route::post('{captchaProvider}', 'CaptchaProviderController@update')->name('update');
                Route::post('{captchaProvider}/default', 'CaptchaProviderController@makeDefault')->name('default');
            });

            Route::name('smtp.')->prefix('smtp')->group(function () {
                Route::get('/', 'SmtpController@index')->name('index');
                Route::post('update', 'SmtpController@update')->name('update');
                Route::post('test', 'SmtpController@test')->name('test');
            });

            Route::name('telegram.')->prefix('telegram')->group(function () {
                Route::get('/', 'TelegramController@index')->name('index');
                Route::post('update', 'TelegramController@update')->name('update');
            });

            Route::name('extensions.')->prefix('extensions')->group(function () {
                Route::get('/', 'ExtensionController@index')->name('index');
                Route::get('{extension}/edit', 'ExtensionController@edit')->name('edit');
                Route::post('{extension}', 'ExtensionController@update')->name('update');
            });

            Route::name('gateways.')->prefix('gateways')->group(function () {
                Route::get('/', 'GatewayController@index')->name('index');
                Route::get('{gateway}/edit', 'GatewayController@edit')->name('edit');
                Route::post('{gateway}', 'GatewayController@update')->name('update');
            });

            Route::name('mailtemplates.')->prefix('mailtemplates')->group(function () {
                Route::get('/', 'MailTemplateController@index')->name('index');
                Route::post('settings/update', 'MailTemplateController@updateSettings')->name('updateSettings');
                Route::get('{mailTemplate}/edit', 'MailTemplateController@edit')->name('edit');
                Route::post('{mailTemplate}', 'MailTemplateController@update')->name('update');
            });

            Route::resource('taxes', 'TaxController');

            Route::get('pages/slug', 'PageController@slug')->name('pages.slug');
            Route::resource('pages', 'PageController');

            Route::resource('admins', 'AdminController');

            Route::name('languages.')->prefix('languages')->group(function () {
                Route::post('sort', 'LanguageController@sort')->name('sort');
                Route::get('translate/{code}', 'LanguageController@translate')->name('translates');
                Route::post('translate/{code}/export', 'LanguageController@export')->name('translates.export');
                Route::post('translate/{code}/import', 'LanguageController@import')->name('translates.import');
                Route::post('{id}/update', 'LanguageController@translateUpdate')->name('translates.update');
                Route::get('translate/{code}/{group}', 'LanguageController@translate')->name('translates.group');
            });

            Route::resource('languages', 'LanguageController');

            Route::resource('seo', 'SeoController');
        });

        Route::group([
            'prefix' => 'settings/sales-notifications',
            'namespace' => 'Extra',
            'middleware' => 'demo',
            'as' => 'admin.settings.sales-notifications.',
        ], function () {
            Route::get('/', 'SalesNotificationController@index')->name('index');
            Route::get('create', 'SalesNotificationController@create')->name('create');
            Route::post('/', 'SalesNotificationController@store')->name('store');
            Route::get('popup-settings', 'SalesNotificationController@popupSettings')->name('popup-settings');
            Route::post('popup-settings', 'SalesNotificationController@updateSettings')->name('popup-settings.update');
            Route::get('{salesNotificationCustomer}/edit', 'SalesNotificationController@edit')->name('edit');
            Route::put('{salesNotificationCustomer}', 'SalesNotificationController@update')->name('update');
            Route::delete('{salesNotificationCustomer}', 'SalesNotificationController@destroy')->name('destroy');
        });

        Route::name('admin.')->middleware('demo')->group(function () {
            Route::name('extra.')->prefix('extra')->namespace('Extra')->group(function () {
                Route::get('custom-css', 'CustomCssController@index')->name('css');
                Route::post('custom-css/update', 'CustomCssController@update')->name('css.update');
                Route::get('popup-notice', 'PopupNoticeController@index')->name('notice');
                Route::post('popup-notice/update', 'PopupNoticeController@update')->name('notice.update');
                Route::get('sales-notifications', function () {
                    return redirect()->route('admin.settings.sales-notifications.index');
                })->name('sales-notifications.legacy.index');
                Route::get('sales-notifications/create', function () {
                    return redirect()->route('admin.settings.sales-notifications.create');
                })->name('sales-notifications.legacy.create');
                Route::get('sales-notifications/popup-settings', function () {
                    return redirect()->route('admin.settings.sales-notifications.popup-settings');
                })->name('sales-notifications.legacy.popup-settings');
                Route::get('sales-notifications/{salesNotificationCustomer}/edit', function ($salesNotificationCustomer) {
                    return redirect()->route('admin.settings.sales-notifications.edit', $salesNotificationCustomer);
                })->name('sales-notifications.legacy.edit');
            });

            Route::namespace('Others')->prefix('others')->group(function () {
                Route::resource('features', 'FeatureController');
                Route::resource('faqs', 'FaqController');
            });

            Route::post('ckeditor/upload', 'CKEditorController@upload');

            Route::name('system.')->namespace('System')->prefix('system')->group(function () {
                Route::get('info', 'InfoController@index')->name('info.index');
                Route::get('info/cache', 'InfoController@cache')->name('info.cache');

                Route::get('maintenance', 'MaintenanceController@index');
                Route::post('maintenance', 'MaintenanceController@update')->name('maintenance');

                Route::get('operations', 'OperationsController@index')->name('operations.index');
                Route::post('operations/{taskKey}/run', 'OperationsController@run')
                    ->where('taskKey', '[A-Fa-f0-9]{64}')
                    ->middleware('throttle:6,1')
                    ->name('operations.run');

                Route::get('logs', 'LogViewerController@index')->name('logs.index');
                Route::get('logs/download', 'LogViewerController@download')
                    ->middleware('throttle:10,1')
                    ->name('logs.download');
                Route::post('logs/clear', 'LogViewerController@clear')
                    ->middleware('throttle:3,1')
                    ->name('logs.clear');

                Route::name('cronjob.')->prefix('cronjob')->group(function () {
                    Route::get('/', 'CronJobController@index')->name('index');
                    Route::post('key-generate', 'CronJobController@keyGenerate')->name('key-generate');
                    Route::post('key-remove', 'CronJobController@keyRemove')->name('key-remove');
                    Route::post('run', 'CronJobController@run')->name('run');
                });

                Route::get('editor-files', 'EditorFileController@index')->name('editor-files.index');
                Route::delete('editor-files/{editorFile}', 'EditorFileController@destroy')->name('editor-files.destroy');
            });

            Route::name('account.')->prefix('account')->group(function () {
                Route::get('/', 'AccountController@index')->name('index');
                Route::post('details', 'AccountController@updateDetails')->name('details');
                Route::post('password', 'AccountController@updatePassword')->name('password');
                Route::post('2fa/enable', 'AccountController@enable2FA')->name('2fa.enable');
                Route::post('2fa/disable', 'AccountController@disable2FA')->name('2fa.disable');
            });
        });
    });
});
