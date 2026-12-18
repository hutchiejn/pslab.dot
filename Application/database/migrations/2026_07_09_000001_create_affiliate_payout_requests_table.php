<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('affiliate_payout_requests')) {
            Schema::create('affiliate_payout_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('affiliate_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('payout_method', 50);
                $table->longText('payout_details_snapshot')->nullable();
                $table->decimal('total_amount', 12, 2);
                $table->string('currency', 10)->default('USD');
                $table->string('status', 20)->default('pending');
                $table->text('admin_notes')->nullable();
                $table->string('payout_reference')->nullable();
                $table->timestamp('requested_at')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                $table->index(['affiliate_user_id', 'status']);
            });
        }

        if (Schema::hasTable('affiliate_commissions') && !Schema::hasColumn('affiliate_commissions', 'affiliate_payout_request_id')) {
            Schema::table('affiliate_commissions', function (Blueprint $table) {
                $table->foreignId('affiliate_payout_request_id')
                    ->nullable()
                    ->after('source_type')
                    ->constrained('affiliate_payout_requests')
                    ->nullOnDelete();

                $table->index(['affiliate_user_id', 'affiliate_payout_request_id'], 'affiliate_commissions_affiliate_payout_idx');
            });
        }

        $affiliateSettings = DB::table('settings')->where('key', 'affiliate')->value('value');
        $decoded = is_string($affiliateSettings) ? json_decode($affiliateSettings, true) : [];

        if (is_array($decoded) && !array_key_exists('minimum_payout_request_amount', $decoded)) {
            $decoded['minimum_payout_request_amount'] = '50';

            DB::table('settings')
                ->where('key', 'affiliate')
                ->update(['value' => json_encode($decoded)]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('affiliate_commissions') && Schema::hasColumn('affiliate_commissions', 'affiliate_payout_request_id')) {
            Schema::table('affiliate_commissions', function (Blueprint $table) {
                $table->dropConstrainedForeignId('affiliate_payout_request_id');
            });
        }

        Schema::dropIfExists('affiliate_payout_requests');
    }
};
