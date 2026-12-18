<?php

use App\Http\Controllers\Gateways\StripeCheckoutController;
use App\Models\Country;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

final class StripeBillingFixture implements ClientInterface
{
    private const CUSTOMER = 'cus_pslab_browser';
    private const SESSION = 'cs_test_pslab_browser';
    private const SUBSCRIPTION = 'sub_pslab_browser';
    private const CARD = 'pm_pslab_browser';

    public function __construct(private readonly string $directory)
    {
    }

    public static function seed(User $buyer, Plan $plan, string $token): array
    {
        foreach ([
            '2021_11_03_225531_create_countries_table.php' => CreateCountriesTable::class,
            '2022_03_07_231527_create_taxes_table.php' => CreateTaxesTable::class,
            '2024_11_01_181001_create_oauth_providers_table.php' => null,
            '2026_03_24_120300_add_stripe_tracking_fields_to_transactions_table.php' => null,
            '2026_11_11_000001_add_stripe_trial_dates_to_subscriptions.php' => null,
            '2026_11_12_000001_add_stripe_trial_claims.php' => null,
            '2026_11_12_000002_add_browser_tokens_to_stripe_trial_claims.php' => null,
        ] as $file => $class) {
            $migration = require database_path('migrations/'.$file);
            ($class === null ? $migration : new $class())->up();
        }

        DB::table('subscriptions')->where('user_id', $buyer->id)->delete();
        $buyer->update(['stripe_customer_id' => self::CUSTOMER]);
        $plan->forceFill(['stripe_price_id' => 'price_pslab_browser', 'price' => 24, 'trial_days' => 7])->save();
        $country = Country::create([
            'code' => 'PH', 'name' => 'Philippines', 'capital' => 'Manila', 'continent' => 'Asia',
            'continent_code' => 'AS', 'phone' => '63', 'currency' => 'PHP', 'symbol' => 'PHP', 'alpha_3' => 'PHL',
        ]);
        DB::table('payment_gateways')->insert([
            'name' => 'Stripe', 'alias' => 'stripe_checkout', 'handler' => StripeCheckoutController::class,
            'logo' => 'images/icon-logo.svg', 'min' => 1, 'fees' => 0, 'test_mode' => true, 'status' => true,
            'supported_currencies' => json_encode([settings('currency')->code], JSON_THROW_ON_ERROR),
            'credentials' => json_encode([
                'secret_key' => 'sk_test_pslab_browser', 'publishable_key' => 'pk_test_pslab_browser',
                'webhook_secret' => 'whsec_'.$token,
            ], JSON_THROW_ON_ERROR),
        ]);

        return [
            'email' => $buyer->email, 'plan' => $plan->name, 'countryId' => $country->id,
            'login' => route('login', absolute: false),
            'pricing' => route('pricing', absolute: false),
            'subscribe' => route('subscribe', [$plan, 'subscribe'], false),
            'checkoutReturn' => route('ipn.stripe_checkout', ['session_id' => self::SESSION], false),
            'webhook' => route('stripe.webhook', absolute: false),
            'subscription' => route('user.settings.subscription', absolute: false),
            'billing' => route('user.settings.billing', absolute: false),
            'cancel' => route('user.settings.billing.cancel', absolute: false),
            'bots' => route('user.bots.index', absolute: false),
            'ids' => ['customer' => self::CUSTOMER, 'session' => self::SESSION,
                'subscription' => self::SUBSCRIPTION, 'card' => self::CARD, 'price' => $plan->stripe_price_id],
        ];
    }

    public function boot(): void
    {
        Carbon::setTestNow(Carbon::createFromTimestampUTC($this->state()['now']));
        config(['session.lifetime' => 144000]);
        Notification::fake();
        // The real payment gateway scope uses MySQL's JSON membership check.
        DB::connection()->getPdo()->sqliteCreateFunction('JSON_CONTAINS',
            fn (string $document, string $candidate) => !array_diff(json_decode($candidate, true), json_decode($document, true)),
            2
        );
        ApiRequestor::setHttpClient($this);
    }

    public function request($method, $absUrl, $headers, $params, $hasFile): array
    {
        $url = parse_url($absUrl);
        if (($url['scheme'] ?? '') !== 'https' || ($url['host'] ?? '') !== 'api.stripe.com' || $hasFile) {
            throw new RuntimeException('Unexpected Stripe fixture destination.');
        }
        $state = $this->state();
        $path = $url['path'];
        $customer = ['id' => self::CUSTOMER, 'object' => 'customer'];
        $card = ['id' => self::CARD, 'object' => 'payment_method', 'customer' => self::CUSTOMER, 'type' => 'card',
            'card' => ['fingerprint' => 'pslab-browser-card', 'brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2099]];
        $data = match ([$method, $path]) {
            ['get', '/v1/customers/'.self::CUSTOMER] => $customer,
            ['get', '/v1/payment_methods/'.self::CARD] => $card,
            ['get', '/v1/payment_methods'] => ['object' => 'list', 'data' => [$card], 'has_more' => false],
            ['post', '/v1/checkout/sessions'] => $this->createCheckout($params),
            ['get', '/v1/checkout/sessions/'.self::SESSION] => $state['checkout'],
            ['get', '/v1/subscriptions/'.self::SUBSCRIPTION] => $state['subscription'],
            ['post', '/v1/subscriptions/'.self::SUBSCRIPTION] => $this->cancelAtPeriodEnd($state, $params),
            ['get', '/v1/invoices'] => [
                'object' => 'list', 'has_more' => false,
                'data' => array_values(array_filter($state['invoices'] ?? [], fn ($invoice) =>
                    !isset($params['status']) || $invoice['status'] === $params['status'])),
            ],
            default => $method === 'get' && str_starts_with($path, '/v1/invoices/')
                ? ($state['invoices'][basename($path)] ?? null) : null,
        };
        if ($data === null) {
            throw new RuntimeException('No response for Stripe fixture request '.$method.' '.$path);
        }
        return [json_encode($data, JSON_THROW_ON_ERROR), 200, ['Request-Id' => 'req_pslab_browser']];
    }

    private function createCheckout(array $params): array
    {
        file_put_contents($this->directory.'/stripe-checkout.json', json_encode($params, JSON_THROW_ON_ERROR));
        return ['id' => self::SESSION, 'object' => 'checkout.session', 'status' => 'open',
            'url' => config('app.url').'/__qa/stripe-checkout'];
    }

    private function cancelAtPeriodEnd(array $state, array $params): array
    {
        if (filter_var($params['cancel_at_period_end'] ?? false, FILTER_VALIDATE_BOOL) !== true) {
            throw new RuntimeException('Expected a period-end cancellation request.');
        }
        $state['subscription']['cancel_at_period_end'] = true;
        $state['subscription']['cancel_at'] = $state['subscription']['current_period_end'];
        file_put_contents($this->directory.'/stripe-state.json', json_encode($state, JSON_THROW_ON_ERROR));
        return $state['subscription'];
    }

    private function state(): array
    {
        return json_decode(file_get_contents($this->directory.'/stripe-state.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
