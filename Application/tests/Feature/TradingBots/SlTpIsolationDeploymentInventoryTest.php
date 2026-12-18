<?php

namespace Tests\Feature\TradingBots;

use App\Services\TradingBots\SlTpIsolationDeploymentInventory;
use DomainException;
use Illuminate\Cache\CacheManager;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Isolated, read-only deployment inventory. Never creates trading orders. */
class SlTpIsolationDeploymentInventoryTest extends TestCase
{
    private const CONNECTION = 'sltp_deployment_inventory_test';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'database.default' => self::CONNECTION,
            'database.connections.' . self::CONNECTION => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'cache.stores.database' => [
                'driver' => 'database', 'table' => 'cache',
                'connection' => self::CONNECTION, 'lock_connection' => self::CONNECTION,
            ],
            'queue.connections.database' => [
                'driver' => 'database', 'connection' => self::CONNECTION,
                'table' => 'jobs', 'queue' => 'default', 'retry_after' => 420,
                'after_commit' => false,
            ],
        ]);

        $database = app(DatabaseManager::class);
        $database->purge(self::CONNECTION);
        $schema = $database->connection(self::CONNECTION)->getSchemaBuilder();
        $schema->create('cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });
        $schema->create('cache_locks', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });
        $schema->create('jobs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        $schema->create('bot_order_executions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id');
            $table->string('status');
        });
        $schema->create('bot_scale_in_executions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id');
            $table->string('status');
        });
        $schema->create('bot_positions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id');
            $table->string('close_status')->nullable();
        });
        $schema->create('sl_tp_no_submission_recovery_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->string('recovery_id', 36);
            $table->string('event_type', 32);
            $table->string('run_id', 36);
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('target_id');
            $table->unsignedBigInteger('position_id');
            $table->unsignedBigInteger('account_id');
            $table->char('claim_sha256', 64);
            $table->longText('evidence_ciphertext');
            $table->timestamp('recorded_at');
            $table->unique(['recovery_id', 'event_type'], 'sltp_recovery_unique_event');
        });
        app(CacheManager::class)->forgetDriver('database');
    }

    protected function tearDown(): void
    {
        app(CacheManager::class)->forgetDriver('database');
        app(DatabaseManager::class)->purge(self::CONNECTION);
        parent::tearDown();
    }

    public function test_empty_inventory_is_clear_but_never_grants_deployment_authorization(): void
    {
        $report = $this->inspect();
        $this->assertTrue($report['inventory_clear']);
        $this->assertFalse($report['deployment_authorized']);
        $this->assertFalse($report['worker_processes_checked']);
        $this->assertFalse($report['exchange_state_checked']);
        $this->assertSame('append_only_application_database_table', $report['recovery_audit_storage']);
        $this->assertSame([], $report['blockers']);
        Http::assertNothingSent();
    }

    public function test_stored_and_reserved_isolated_jobs_block_inventory_but_other_queues_do_not(): void
    {
        $this->table('jobs')->insert([
            ['queue' => 'default', 'payload' => '{}', 'attempts' => 0,
                'reserved_at' => null, 'available_at' => time(), 'created_at' => time()],
            ['queue' => 'sltp-isolated-testnet-legacy', 'payload' => 'malformed', 'attempts' => 1,
                'reserved_at' => time(), 'available_at' => time(), 'created_at' => time()],
        ]);
        $report = $this->inspect();
        $this->assertSame(1, $report['counts']['isolated_queue_rows']);
        $this->assertSame(1, $report['counts']['isolated_reserved_rows']);
        $this->assertContains('isolated_queue_rows', $report['blockers']);
        $this->assertFalse($report['inventory_clear']);
    }

    public function test_position_claim_blocks_inventory_even_when_cache_row_expired(): void
    {
        $this->cacheRow('previousprefix:sltp-isolation-position-claim:7:9:901', time() - 600);
        $report = $this->inspect();
        $this->assertSame(1, $report['counts']['position_claim_cache_rows']);
        $this->assertContains('position_claim_cache_rows', $report['blockers']);
        $this->assertFalse($report['inventory_clear']);
    }

    public function test_unexpired_run_blocks_but_expired_run_is_informational(): void
    {
        $this->cacheRow('oldprefix:sltp-isolation-run:example', time() - 600);
        $this->assertTrue($this->inspect()['inventory_clear']);
        $this->cacheRow('newprefix:sltp-isolation-run:another', time() + 600);
        $report = $this->inspect();
        $this->assertSame(2, $report['counts']['run_cache_rows']);
        $this->assertSame(1, $report['counts']['unexpired_run_cache_rows']);
        $this->assertContains('unexpired_run_cache_rows', $report['blockers']);
    }

    public function test_unresolved_close_and_scale_in_records_block_only_approved_scopes(): void
    {
        foreach ([
            ['table' => 'bot_order_executions', 'bot_id' => 7, 'target' => 9, 'status' => 'submitted'],
            ['table' => 'bot_order_executions', 'bot_id' => 7, 'target' => 10, 'status' => 'completed'],
            ['table' => 'bot_order_executions', 'bot_id' => 8, 'target' => 9, 'status' => 'unknown'],
            ['table' => 'bot_scale_in_executions', 'bot_id' => 7, 'target' => 10, 'status' => 'prepared'],
            ['table' => 'bot_scale_in_executions', 'bot_id' => 7, 'target' => 11, 'status' => 'submitted'],
        ] as $item) {
            $this->table($item['table'])->insert([
                'bot_id' => $item['bot_id'],
                'bot_execution_target_id' => $item['target'],
                'status' => $item['status'],
            ]);
        }
        $report = $this->inspect();
        $this->assertSame(1, $report['counts']['unresolved_close_executions']);
        $this->assertSame(1, $report['counts']['unresolved_scale_in_executions']);
        $this->assertFalse($report['inventory_clear']);
    }

    public function test_pending_position_close_blocks_deployment_inventory(): void
    {
        $this->table('bot_positions')->insert([
            'bot_id' => 7, 'bot_execution_target_id' => 10,
            'close_status' => 'pending_sync',
        ]);
        $report = $this->inspect();
        $this->assertSame(1, $report['counts']['pending_or_failed_close_positions']);
        $this->assertContains('pending_or_failed_close_positions', $report['blockers']);
    }

    public function test_recovery_audit_count_is_informational_and_never_approval(): void
    {
        $this->cacheRow('oldprefix:sltp-isolation-no-submission-recovery:7:9:901:run', PHP_INT_MAX);
        $report = $this->inspect();
        $this->assertSame(1, $report['counts']['recovery_audit_cache_rows']);
        $this->assertTrue($report['inventory_clear']);
        $this->assertFalse($report['deployment_authorized']);
    }

    public function test_unreconciled_durable_recovery_authorization_blocks_deployment(): void
    {
        $this->table('sl_tp_no_submission_recovery_audit_events')->insert([
            'recovery_id' => 'e345d001-0000-4000-8000-000000000001',
            'event_type' => 'release_authorized',
            'run_id' => 'e345d001-0000-4000-8000-000000000002',
            'bot_id' => 7, 'target_id' => 9, 'position_id' => 901,
            'account_id' => 9, 'claim_sha256' => str_repeat('a', 64),
            'evidence_ciphertext' => 'encrypted-placeholder',
            'recorded_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $report = $this->inspect();
        $this->assertSame(1, $report['counts']['durable_recovery_audit_events']);
        $this->assertSame(1, $report['counts']['unreconciled_recovery_authorizations']);
        $this->assertContains('unreconciled_recovery_authorizations', $report['blockers']);
        $this->assertFalse($report['inventory_clear']);
    }

    public function test_completed_durable_recovery_events_are_informational(): void
    {
        foreach (['release_authorized', 'claim_released'] as $event) {
            $this->table('sl_tp_no_submission_recovery_audit_events')->insert([
                'recovery_id' => 'e345d001-0000-4000-8000-000000000001',
                'event_type' => $event,
                'run_id' => 'e345d001-0000-4000-8000-000000000002',
                'bot_id' => 7, 'target_id' => 9, 'position_id' => 901,
                'account_id' => 9, 'claim_sha256' => str_repeat('a', 64),
                'evidence_ciphertext' => 'encrypted-placeholder',
                'recorded_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
        $report = $this->inspect();
        $this->assertSame(2, $report['counts']['durable_recovery_audit_events']);
        $this->assertSame(0, $report['counts']['unreconciled_recovery_authorizations']);
        $this->assertTrue($report['inventory_clear']);
        $this->assertFalse($report['deployment_authorized']);
    }

    public function test_inventory_performs_no_cache_expiry_deletion_or_queue_mutation(): void
    {
        $this->cacheRow('sltp-isolation-position-claim:7:9:901', time() - 1000);
        $this->table('jobs')->insert([
            'queue' => 'sltp-isolated-testnet-old', 'payload' => 'invalid',
            'attempts' => 0, 'reserved_at' => null,
            'available_at' => time(), 'created_at' => time(),
        ]);
        $beforeCache = $this->table('cache')->get()->toArray();
        $beforeJobs = $this->table('jobs')->get()->toArray();
        $this->inspect();
        $this->assertEquals($beforeCache, $this->table('cache')->get()->toArray());
        $this->assertEquals($beforeJobs, $this->table('jobs')->get()->toArray());
        Http::assertNothingSent();
    }

    public function test_missing_persistence_table_fails_closed(): void
    {
        app(DatabaseManager::class)->connection(self::CONNECTION)->getSchemaBuilder()
            ->drop('bot_scale_in_executions');
        $this->expectException(DomainException::class);
        $this->inspect();
    }

    private function inspect(): array
    {
        return app(SlTpIsolationDeploymentInventory::class)->inspect();
    }

    private function table(string $name)
    {
        return app(DatabaseManager::class)->connection(self::CONNECTION)->table($name);
    }

    private function cacheRow(string $key, int $expiration): void
    {
        $this->table('cache')->insert([
            'key' => $key, 'value' => 'encrypted-placeholder', 'expiration' => $expiration,
        ]);
    }
}
