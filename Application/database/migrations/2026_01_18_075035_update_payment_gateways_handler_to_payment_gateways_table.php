<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('payment_gateways')->where('name', 'Paypal')->update([
            'handler' => 'App\Http\Controllers\Gateways\PaypalExpressController'
        ]);

        DB::table('payment_gateways')->where('name', 'Stripe')->update([
            'handler' => 'App\Http\Controllers\Gateways\StripeCheckoutController'
        ]);

        DB::table('payment_gateways')->where('name', 'Mollie')->update([
            'handler' => 'App\Http\Controllers\Gateways\MollieController'
        ]);

        DB::table('payment_gateways')->where('name', 'Razorpay')->update([
            'handler' => 'App\Http\Controllers\Gateways\RazorpayController'
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {

    }
};
