<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_positions', function (Blueprint $table) {
            $table->decimal('gross_pnl', 24, 8)->nullable()->after('pnl');
            $table->string('close_status', 40)->nullable()->after('close_source');
            $table->string('close_client_order_id', 64)->nullable()->after('close_status');
            $table->string('close_exchange_order_id', 128)->nullable()->after('close_client_order_id');
            $table->timestamp('close_requested_at')->nullable()->after('close_exchange_order_id');
            $table->timestamp('close_synced_at')->nullable()->after('close_requested_at');
            $table->text('close_sync_error')->nullable()->after('close_synced_at');
            $table->decimal('close_fee_amount', 24, 8)->nullable()->after('close_sync_error');
            $table->string('close_fee_asset', 20)->nullable()->after('close_fee_amount');
        });
    }

    public function down(): void
    {
        Schema::table('bot_positions', function (Blueprint $table) {
            $table->dropColumn([
                'gross_pnl',
                'close_status',
                'close_client_order_id',
                'close_exchange_order_id',
                'close_requested_at',
                'close_synced_at',
                'close_sync_error',
                'close_fee_amount',
                'close_fee_asset',
            ]);
        });
    }
};
