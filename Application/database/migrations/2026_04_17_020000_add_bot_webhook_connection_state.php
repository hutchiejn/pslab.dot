<?php

use App\Models\Bot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->string('webhook_connection_status', 20)
                ->default(Bot::WEBHOOK_CONNECTION_PENDING)
                ->after('inherited_position_type');
            $table->timestamp('webhook_verified_at')
                ->nullable()
                ->after('webhook_connection_status');
            $table->timestamp('admin_activated_at')
                ->nullable()
                ->after('webhook_verified_at');
        });

        DB::table('bots')
            ->where('status', 1)
            ->update([
                'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
                'webhook_verified_at' => now(),
                'admin_activated_at' => now(),
            ]);

        DB::table('bots')
            ->where('status', 0)
            ->update([
                'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_PENDING,
                'webhook_verified_at' => null,
                'admin_activated_at' => null,
            ]);
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->dropColumn(['webhook_connection_status', 'webhook_verified_at', 'admin_activated_at']);
        });
    }
};
