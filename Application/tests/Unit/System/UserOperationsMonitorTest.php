<?php

namespace Tests\Unit\System;

use App\Models\BotScaleInExecution;
use App\Models\User;
use App\Services\System\SystemOperationsMonitorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class UserOperationsMonitorTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();

        Schema::dropIfExists('system_operation_runs');
        Schema::dropIfExists('system_scheduled_tasks');

        Schema::create('system_scheduled_tasks', function (Blueprint $table) {
            $table->id();
            $table->char('task_key', 64)->unique();
            $table->string('name');
            $table->text('command')->nullable();
            $table->string('expression', 100);
            $table->string('timezone', 100)->nullable();
            $table->string('last_status', 30)->nullable()->index();
            $table->timestamp('last_started_at')->nullable()->index();
            $table->timestamp('last_finished_at')->nullable();
            $table->timestamp('last_failed_at')->nullable();
            $table->timestamp('last_skipped_at')->nullable();
            $table->unsignedInteger('last_duration_ms')->nullable();
            $table->text('last_error_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('system_operation_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->index();
            $table->string('operation_key', 191)->nullable()->index();
            $table->string('name');
            $table->string('connection', 100)->nullable()->index();
            $table->string('queue', 100)->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('bot_id')->nullable()->index();
            $table->string('context_label', 120)->nullable();
            $table->string('status', 30)->index();
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_summary')->nullable();
            $table->timestamps();
        });
    }

    public function test_user_dashboard_only_returns_owned_bot_operations_and_tagged_queue_runs(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $now = now();

        $exchangeId = DB::table('exchanges')->insertGetId([
            'name' => 'Bitget Spot',
            'driver' => 'bitget_spot',
            'vendor' => 'bitget',
            'market_type' => 'spot',
            'is_visible' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $account = fn (int $userId, string $name) => DB::table('exchange_api_keys')->insertGetId([
            'user_id' => $userId,
            'exchange_id' => $exchangeId,
            'name' => $name,
            'is_live' => true,
            'key' => 'encrypted-placeholder',
            'secret' => 'encrypted-placeholder',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $bot = fn (int $userId, int $accountId, string $hash, string $name) => DB::table('bots')->insertGetId([
            'user_id' => $userId,
            'exchange_api_key_id' => $accountId,
            'hash' => $hash,
            'name' => $name,
            'symbol' => 'BTCUSDT',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $ownedBotId = $bot($user->id, $account($user->id, 'Owned'), 'owned-bot-hash-0000000000000001', 'Owned Bot');
        $otherBotId = $bot($otherUser->id, $account($otherUser->id, 'Other'), 'other-bot-hash-0000000000000002', 'Other Bot');

        foreach ([[$ownedBotId, 'owned'], [$otherBotId, 'other']] as [$botId, $prefix]) {
            DB::table('bot_scale_in_executions')->insert([
                'bot_id' => $botId,
                'execution_key' => $prefix . '-execution-key',
                'client_order_id' => $prefix . '-client-order',
                'source' => 'manual',
                'position_type' => 'long',
                'status' => BotScaleInExecution::STATUS_UNKNOWN,
                'requested_margin' => 10,
                'contracts_before' => 0.01,
                'entry_price_before' => 50000,
                'status_message' => $prefix . ' message',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('system_operation_runs')->insert([
            'kind' => 'queue',
            'operation_key' => 'owned-run',
            'name' => 'ReconcilePendingScaleIn',
            'connection' => 'database',
            'queue' => 'bot-webhooks',
            'user_id' => $user->id,
            'bot_id' => $ownedBotId,
            'context_label' => 'Scale-In reconciliation',
            'status' => 'running',
            'attempt' => 1,
            'error_summary' => null,
            'started_at' => $now,
            'finished_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('system_operation_runs')->insert([
            'kind' => 'queue',
            'operation_key' => 'other-run',
            'name' => 'ReconcilePendingScaleIn',
            'connection' => 'database',
            'queue' => 'bot-webhooks',
            'user_id' => $otherUser->id,
            'bot_id' => $otherBotId,
            'context_label' => 'Other private operation',
            'status' => 'failed',
            'attempt' => 1,
            'error_summary' => 'other-user-secret',
            'started_at' => $now,
            'finished_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $dashboard = app(SystemOperationsMonitorService::class)->userDashboard($user->id);

        $this->assertCount(1, $dashboard['operations']);
        $this->assertSame('Owned Bot', $dashboard['operations']->first()->bot->display_name);
        $this->assertCount(1, $dashboard['recentRuns']);
        $this->assertSame('Scale-In reconciliation', $dashboard['recentRuns']->first()->label);

        $serialized = json_encode($dashboard);
        $this->assertStringNotContainsString('Other Bot', $serialized);
        $this->assertStringNotContainsString('Other private operation', $serialized);
        $this->assertStringNotContainsString('other-user-secret', $serialized);
        $this->assertStringNotContainsString('client-order', $serialized);
    }
}
