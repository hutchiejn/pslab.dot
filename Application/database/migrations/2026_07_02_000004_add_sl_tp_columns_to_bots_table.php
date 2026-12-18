<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->string('stop_loss_type', 20)->nullable()->after('copier_count');
            $table->decimal('stop_loss_value', 20, 8)->nullable()->after('stop_loss_type');
            $table->string('take_profit_type', 20)->nullable()->after('stop_loss_value');
            $table->decimal('take_profit_value', 20, 8)->nullable()->after('take_profit_type');
            $table->boolean('sl_tp_active')->default(false)->after('take_profit_value');
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->dropColumn([
                'stop_loss_type',
                'stop_loss_value',
                'take_profit_type',
                'take_profit_value',
                'sl_tp_active',
            ]);
        });
    }
};
