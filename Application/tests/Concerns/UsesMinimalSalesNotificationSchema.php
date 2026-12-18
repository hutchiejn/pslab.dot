<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait UsesMinimalSalesNotificationSchema
{
    use UsesMinimalBillingSchema;

    protected function bootMinimalSalesNotificationSchema(): void
    {
        $this->bootMinimalBillingSchema();

        putenv('FILESYSTEM_DRIVER=local');
        $_ENV['FILESYSTEM_DRIVER'] = 'local';
        $_SERVER['FILESYSTEM_DRIVER'] = 'local';

        foreach ([
            'sales_notification_customers',
            'sales_notification_settings',
            'countries',
            'storage_providers',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('storage_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('alias')->unique();
            $table->string('symbol')->nullable();
            $table->string('logo')->nullable();
            $table->text('credentials')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        DB::table('storage_providers')->insert([
            'name' => 'Local',
            'alias' => 'local',
            'symbol' => 'L',
            'logo' => null,
            'credentials' => json_encode(['url' => '']),
            'status' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('code', 2)->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('sales_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name_format')->default('initial');
            $table->string('position_vertical')->default('bottom');
            $table->string('position_horizontal')->default('left');
            $table->unsignedInteger('delay_seconds')->default(8);
            $table->unsignedInteger('display_seconds')->default(3);
            $table->boolean('limit_once_per_ip')->default(true);
            $table->unsignedInteger('recent_subscriptions_base')->default(14);
            $table->string('sound_path')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->string('mode')->default('manual');
            $table->timestamps();
        });

        Schema::create('sales_notification_customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('country_code', 2);
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->string('subscribed_plan');
            $table->decimal('subscribed_price', 10, 2);
            $table->unsignedTinyInteger('rating')->default(5);
            $table->timestamps();
        });

        DB::table('sales_notification_settings')->insert([
            'name_format' => 'initial',
            'position_vertical' => 'bottom',
            'position_horizontal' => 'left',
            'delay_seconds' => 8,
            'display_seconds' => 3,
            'limit_once_per_ip' => false,
            'recent_subscriptions_base' => 14,
            'sound_path' => null,
            'is_enabled' => true,
            'mode' => 'manual',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('countries')->insert([
            'code' => 'US',
            'name' => 'United States',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
