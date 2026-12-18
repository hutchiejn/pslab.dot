<?php

namespace App\Providers;

use App\Http\Controllers\Admin\TradingviewController;
use App\Models\AdminNotification;
use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\BlogComment;
use App\Models\Faq;
use App\Models\Feature;
use App\Models\FooterMenu;
use App\Models\GeneratedImage;
use App\Models\Language;
use App\Models\NavbarMenu;
use App\Models\SeoConfiguration;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Rules\BlockPatterns;
use App\Services\TradingBots\MarketplaceAvailabilityService;
use App\Services\TradingviewToolDomainService;
use Config;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Validator;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }

        $this->app->singleton(ImageManager::class, fn () => new ImageManager(
            Driver::class,
            autoOrientation: false,
            decodeAnimation: false,
        ));

        $this->events();
    }

    public function boot()
    {
        // Configure Vite to use custom build directory
        \Illuminate\Support\Facades\Vite::useBuildDirectory('../../assets/build');
        \Illuminate\Support\Facades\Vite::useManifestFilename('.vite/manifest.json');
        \Illuminate\Support\Facades\Vite::createAssetPathsUsing(function (string $path, ?bool $secure = null) {
            $normalizedPath = preg_replace('#^(?:\.\./)+#', '', ltrim($path, '/'));

            return asset($normalizedPath ?: ltrim($path, '/'), $secure);
        });

        if (config('system.install.complete') && $this->settingsTableExists()) {

            Paginator::useBootstrap();

            $this->validationExtends();

            $actions = settings('actions');
            if ($actions && is_object($actions) && isset($actions->language_type) && $actions->language_type) {
                Config::set('laravellocalization.supportedLocales', getSupportedLocales());
            }

            $toolDomainService = app(TradingviewToolDomainService::class);
            if ($sharedSessionDomain = $toolDomainService->getSharedSessionDomain()) {
                Config::set('session.domain', $sharedSessionDomain);
                Config::set('session.cookie', $toolDomainService->getPreferredSessionCookieName());
                Config::set('session.same_site', 'lax');
                Config::set(
                    'session.secure',
                    $this->shouldUseSecureSessionCookies($toolDomainService)
                );
            }

            View::share('settings', settings());

            if (!isAdminPath()) {

                if ($actions && is_object($actions) && isset($actions->force_ssl_status) && $actions->force_ssl_status) {
                    $this->app['request']->server->set('HTTPS', true);
                }

                View::share('languages', $this->publicLanguages());

                view()->composer([
                    'includes.navbar',
                    'user.includes.navbar',
                    'landing.index',
                    'landing.partials.hero',
                    'landing.partials.faq',
                    'landing.partials.strategies',
                    'landing.partials.how',
                    'landing.pages.about',
                    'landing.pages.copy-trading',
                ], function ($view) {
                    if (array_key_exists('marketplaceAvailable', $view->getData())) {
                        return;
                    }

                    $view->with(
                        'marketplaceAvailable',
                        app(MarketplaceAvailabilityService::class)->isAvailableForRequest(request())
                    );
                });

                view()->composer(['configurations.metaTags', 'home'], function ($view) {
                    $SeoConfiguration = SeoConfiguration::where('lang', getLang())->with('language')->first();
                    $view->with('SeoConfiguration', $SeoConfiguration);
                });

                view()->composer(['includes.navbar', 'user.includes.navbar'], function ($view) {
                    $navbarMenuLinks = NavbarMenu::where('lang', getLang())->whereNull('parent_id')->with(['children' => function ($query) {
                        $query->byOrder();
                    }])->byOrder()->get();
                    $view->with('navbarMenuLinks', $navbarMenuLinks);
                });

                view()->composer('includes.faqs', function ($view) {
                    $faqs = Faq::where('lang', getLang())->limit(10)->get();
                    $view->with('faqs', $faqs);
                });

                view()->composer('includes.features', function ($view) {
                    $features = Feature::where('lang', getLang())->get();
                    $view->with('features', $features);
                });

                view()->composer('includes.articles', function ($view) {
                    $blogArticles = BlogArticle::published()->where('lang', getLang())->limit(3)->orderByDesc('id')->get();
                    $view->with('blogArticles', $blogArticles);
                });

                view()->composer('blog.includes.sidebar', function ($view) {
                    $blogCategories = BlogCategory::where('lang', getLang())->get();
                    $popularBlogArticles = BlogArticle::published()->where('lang', getLang())->orderbyDesc('views')->limit(8)->get();
                    $view->with(['blogCategories' => $blogCategories, 'popularBlogArticles' => $popularBlogArticles]);
                });

                view()->composer('includes.footer', function ($view) {
                    $footerMenuLinks = FooterMenu::where('lang', getLang())->whereNull('parent_id')->with(['children' => function ($query) {
                        $query->byOrder();
                    }])->byOrder()->get();
                    $view->with('footerMenuLinks', $footerMenuLinks);
                });

                view()->composer('landing.partials.footer', function ($view) {
                    $footerMenuLinks = FooterMenu::where('lang', getLang())->whereNull('parent_id')->with(['children' => function ($query) {
                        $query->byOrder();
                    }])->byOrder()->get();
                    $view->with('footerMenuLinks', $footerMenuLinks);
                });

                // Access Status Composer - provides status data to badge and user menu
                view()->composer(
                    ['components.access-status-badge', 'global.user-menu'],
                    \App\View\Composers\AccessStatusComposer::class
                );

                // Exchange development stage - hide Exchange UI for non-allowlisted users.
                view()->composer(
                    ['global.user-menu', 'user.includes.settings-sidebar', 'user.bots.index', 'user.bots.create'],
                    \App\View\Composers\ExchangeAccessComposer::class
                );

            }

            if (isAdminPath()) {

                View::share('adminLanguages', $this->adminLanguages());

                view()->composer('admin.includes.header', function ($view) {
                    $adminNotifications = AdminNotification::orderbyDesc('id')->limit(20)->get();
                    $unreadAdminNotifications = AdminNotification::where('status', 0)->count();
                    $unreadAdminNotificationsAll = $unreadAdminNotifications;
                    if ($unreadAdminNotifications > 9) {
                        $unreadAdminNotifications = "9+";
                    }
                    $view->with([
                        'adminNotifications' => $adminNotifications,
                        'unreadAdminNotifications' => $unreadAdminNotifications,
                        'unreadAdminNotificationsAll' => $unreadAdminNotificationsAll,
                    ]);
                });

                view()->composer('admin.includes.sidebar', function ($view) {
                    $unviewedUsersCount = User::where('is_viewed', 0)->count();
                    $commentsNeedsAction = BlogComment::where('status', 0)->count();
                    $unviewedSubscriptions = Subscription::where('is_viewed', 0)->count();
                    $unviewedTransactionsCount = Transaction::where('is_viewed', 0)->whereIn('status', [2, 3])->count();
                    $unviewedGeneratedImages = GeneratedImage::where('is_viewed', 0)->notExpired()->count();
                    $unreadContactsCount = \App\Models\Contact::unread()->count();
                    $view->with([
                        'unviewedUsersCount' => $unviewedUsersCount,
                        'commentsNeedsAction' => $commentsNeedsAction,
                        'unviewedSubscriptions' => $unviewedSubscriptions,
                        'unviewedTransactionsCount' => $unviewedTransactionsCount,
                        'unviewedGeneratedImages' => $unviewedGeneratedImages,
                        'unreadContactsCount' => $unreadContactsCount,
                        ...TradingviewController::getSidebarCounts(),
                    ]);
                });
            }
        }
    }

    public function validationExtends()
    {
        Validator::extend('block_patterns', function ($attribute, $value, $parameters, $validator) {
            $rule = new BlockPatterns;
            return $rule->passes($attribute, $value);
        });
    }

    public function events()
    {
        Event::listen(function (\SocialiteProviders\Manager\SocialiteWasCalled $event) {
            $event->extendSocialite('microsoft', \SocialiteProviders\Microsoft\Provider::class);
            $event->extendSocialite('vkontakte', \SocialiteProviders\VKontakte\Provider::class);
        });
    }

    /**
     * Check if the settings table exists in the database
     */
    private function settingsTableExists()
    {
        return Settings::tableExists();
    }

    private function publicLanguages()
    {
        if (!$this->languageTableExists()) {
            return collect();
        }

        return Language::orderBy('sort_id', 'asc')->get();
    }

    private function adminLanguages()
    {
        if (!$this->languageTableExists()) {
            return collect();
        }

        return Language::all();
    }

    private function languageTableExists(): bool
    {
        static $languageTableExists = null;

        if ($languageTableExists !== null) {
            return $languageTableExists;
        }

        try {
            return $languageTableExists = \Schema::hasTable('languages');
        } catch (\Throwable $e) {
            return $languageTableExists = false;
        }
    }

    private function shouldUseSecureSessionCookies(TradingviewToolDomainService $toolDomainService): bool
    {
        if ($this->app['request']->isSecure()) {
            return true;
        }

        $configuredSchemes = array_filter([
            parse_url($toolDomainService->getMainUrl(), PHP_URL_SCHEME),
            parse_url($toolDomainService->getCustomUrl() ?? '', PHP_URL_SCHEME),
        ]);

        if (empty($configuredSchemes)) {
            return false;
        }

        foreach ($configuredSchemes as $scheme) {
            if (strtolower((string) $scheme) !== 'https') {
                return false;
            }
        }

        return true;
    }
}
