<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentGatewaysTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $gateways = [
            [
                'id' => 1,
                'name' => 'Paypal',
                'alias' => 'paypal_express',
                'handler' => 'App\\Http\\Controllers\\Gateways\\PaypalExpressController',
                'logo' => 'images/payments/l6yGIXyP6SbqTrA_1641691269.png',
                'supported_currencies' => '["AUD","BRL","CAD","CZK","DKK","EUR","HKD","HUF","INR","ILS","JPY","MYR","MXN","TWD","NZD","NOK","PHP","PLN","GBP","RUB","SGD","SEK","CHF","THB","USD"]',
                'fees' => 0,
                'min' => 0.00,
                'test_mode' => 0,
                'credentials' => '{"client_id":"","client_secret":""}',
                'instructions' => '<ul class="mb-0"> 
<li>You can get the Api Keys from : <a target="__blank" href="https://developer.paypal.com/developer/applications/create">https://developer.paypal.com/developer/applications/create</a>&nbsp;</li> 
</ul>',
                'status' => 0,
                'created_at' => '2022-01-08 20:05:29',
                'updated_at' => '2023-08-14 16:51:13',
            ],
            [
                'id' => 2,
                'name' => 'Stripe',
                'alias' => 'stripe_checkout',
                'handler' => 'App\\Http\\Controllers\\Gateways\\StripeCheckoutController',
                'logo' => 'images/payments/ufBAiDA1bT2sZ4O_1655769600.png',
                'supported_currencies' => '["USD","AUD","BRL","CAD","CHF","DKK","EUR","GBP","HKD","INR","JPY","MXN","MYR","NOK","NZD","PLN","SEK","SGD"]',
                'fees' => 0,
                'min' => 0.50,
                'test_mode' => null,
                'credentials' => '{"publishable_key":"pk_test_51Rm91WDEn2YMVy86Qo5oUgqLjRyHhCjFaePEE27RJ1I929BfSSvZ6B8kWlI3RyLcJ5YQA8AiheZZDdxXpqE3jq8m00Zn4gmUJU","secret_key":"sk_test_51Rm91WDEn2YMVy860Bb27PSzfQ3jiblvJHbpYcwOUhq8YsRS315qu3ly7YaVQqdK7pDi2yS4OypIIORZxfezB3Mh00TsC2MIqk","webhook_secret":""}',
                'instructions' => '<ul class="mb-0"> <li>You can get the API keys from : <a target="__blank" href="https://dashboard.stripe.com/apikeys">https://dashboard.stripe.com/apikeys</a>&nbsp;</li>
</ul>',
                'status' => 1,
                'created_at' => '2022-01-08 20:05:29',
                'updated_at' => '2026-01-12 02:32:17',
            ],
            [
                'id' => 3,
                'name' => 'Mollie',
                'alias' => 'mollie',
                'handler' => 'App\\Http\\Controllers\\Gateways\\MollieController',
                'logo' => 'images/payments/mollie.png',
                'supported_currencies' => '["AED","AUD","BGN","BRL","CAD","CHF","CZK","DKK","EUR","GBP","HKD","HRK","HUF","ILS","ISK","JPY","MXN","MYR","NOK","NZD","PHP","PLN","RON","RUB","SEK","SGD","THB","TWD","USD","ZAR"]',
                'fees' => 0,
                'min' => 0.00,
                'test_mode' => null,
                'credentials' => '{"api_key":null}',
                'instructions' => '<ul class="mb-0"> <li>You can get the API key from : <a target="__blank" href="https://www.mollie.com/dashboard">https://www.mollie.com/dashboard</a>&nbsp;</li>
</ul>',
                'status' => 0,
                'created_at' => '2022-01-08 18:05:29',
                'updated_at' => '2023-06-10 14:50:06',
            ],
            [
                'id' => 4,
                'name' => 'Razorpay',
                'alias' => 'razorpay',
                'handler' => 'App\\Http\\Controllers\\Gateways\\RazorpayController',
                'logo' => 'images/payments/E9tyZzO5PqhB34H_1670195643.png',
                'supported_currencies' => '["AUD","BRL","CAD","CZK","DKK","EUR","GBP","HKD","HUF","ILS","INR","JPY","MXN","MYR","NOK","NZD","PHP","PLN","RUB","SEK","SGD","THB","TRY","USD","ZAR"]',
                'fees' => 0,
                'min' => 0.00,
                'test_mode' => null,
                'credentials' => '{"key_id":"","key_secret":""}',
                'instructions' => '<ul class="mb-0"> <li>You can get the API keys from : <a target="__blank" href="https://dashboard.razorpay.com/app/keys">https://dashboard.razorpay.com/app/keys</a>&nbsp;</li>
</ul>',
                'status' => 0,
                'created_at' => '2022-01-08 18:05:29',
                'updated_at' => '2023-11-10 12:41:15',
            ],
        ];

        foreach ($gateways as $gateway) {
            $exists = DB::table('payment_gateways')->where('alias', $gateway['alias'])->exists();
            if (!$exists) {
                DB::table('payment_gateways')->insert($gateway);
            }
        }
    }
}
