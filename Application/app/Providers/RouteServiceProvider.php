<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Str;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "controllers".
     *
     * This is used by Laravel routes to make the old routes working.
     *
     * @var string
     */
    protected $namespace = 'App\Http\Controllers';
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const USER = '/';
    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->removeIndexFromUrl();
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/admin.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));

            Route::prefix('api')
                ->namespace($this->namespace)
                ->middleware('api')
                ->group(base_path('routes/api.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });

        RateLimiter::for('exchange-account-test', function (Request $request) {
            $userId = optional($request->user())->getAuthIdentifier();

            return Limit::perMinute(6)->by(sprintf(
                'exchange-account-test:%s|%s',
                $userId ?: 'guest',
                $request->ip()
            ));
        });

        RateLimiter::for('telegram-pairing', function (Request $request) {
            $userId = optional($request->user())->getAuthIdentifier();

            return Limit::perMinute(5)->by(sprintf(
                'telegram-pairing:%s|%s',
                $userId ?: 'guest',
                $request->ip()
            ));
        });

        RateLimiter::for('telegram-webhook', function (Request $request) {
            return Limit::perMinute(120)->by('telegram-webhook:' . $request->ip());
        });

        RateLimiter::for('telegram-test', function (Request $request) {
            $userId = optional($request->user())->getAuthIdentifier();

            return Limit::perMinute(3)->by(sprintf(
                'telegram-test:%s|%s',
                $userId ?: 'guest',
                $request->ip()
            ));
        });

        RateLimiter::for('billing-setup-intent', function (Request $request) {
            return Limit::perMinute(5)->by($this->billingThrottleKey($request, 'setup-intent'));
        });

        RateLimiter::for('billing-payment-method', function (Request $request) {
            return Limit::perMinute(5)->by($this->billingThrottleKey($request, 'payment-method'));
        });

        RateLimiter::for('billing-subscription-cancel', function (Request $request) {
            return Limit::perMinute(3)->by($this->billingThrottleKey($request, 'cancel'));
        });

        RateLimiter::for('billing-subscription-resume', function (Request $request) {
            return Limit::perMinute(3)->by($this->billingThrottleKey($request, 'resume'));
        });
    }

    protected function billingThrottleKey(Request $request, string $action): string
    {
        return sprintf(
            'billing:%s:%s|%s',
            $action,
            optional($request->user())->getAuthIdentifier() ?: 'guest',
            $request->ip()
        );
    }

    /**
     * Remove index.php from URL
     *
     * @return response()
     */
    protected function removeIndexFromUrl()
    {
        if (Str::contains(request()->getRequestUri(), '/index.php/')) {
            $url = str_replace('index.php/', '', request()->getRequestUri());
            if (strlen($url) > 0) {
                header("Location: $url", true, 301);
                exit;
            }
        }
    }
}
