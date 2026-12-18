<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_notification_customers', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('country_code')->constrained('plans')->nullOnDelete();
        });

        $planIdsByName = DB::table('plans')
            ->get(['id', 'name'])
            ->mapWithKeys(function ($plan) {
                return [mb_strtolower(trim((string) $plan->name)) => (int) $plan->id];
            });

        DB::table('sales_notification_customers')
            ->get(['id', 'subscribed_plan'])
            ->each(function ($customer) use ($planIdsByName) {
                $planId = $planIdsByName->get(mb_strtolower(trim((string) $customer->subscribed_plan)));

                if ($planId) {
                    DB::table('sales_notification_customers')
                        ->where('id', $customer->id)
                        ->update(['plan_id' => $planId]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('sales_notification_customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
        });
    }
};
