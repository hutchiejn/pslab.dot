<?php

namespace Tests\Isolation;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

final class QueueBoundaryProbeTest extends TestCase
{
    public function test_real_queue_cache_and_scheduler_use_guest_resources(): void
    {
        $database = config('database.default');
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame($database, config('queue.connections.database.connection'));
        $this->assertSame($database, config('queue.failed.database'));
        $this->assertSame($database, config('queue.batching.database'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        foreach (['jobs', 'failed_jobs', 'cache'] as $table) {
            $migrations = glob(database_path("migrations/*_create_{$table}_table.php"));
            (require $migrations[0])->up();
        }
        Schema::create('job_batches', static function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->text('failed_job_ids');
            $table->text('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });
        Schema::create('queue_boundary_marks', static fn (Blueprint $table) => $table->string('name'));

        Bus::dispatchSync(new QueueBoundaryJob('sync'));
        (new QueueBoundaryJob('direct'))->handle();
        Bus::chain([new QueueBoundaryJob('chain first'), new QueueBoundaryJob('chain second')])
            ->onConnection('database')->onQueue('synthetic')->dispatch();
        $batch = Bus::batch([new QueueBoundaryJob('batch')])->onConnection('database')->onQueue('synthetic')->dispatch();
        $this->assertSame(2, DB::table('jobs')->count());

        $worker = $this->app['queue.worker'];
        $options = new WorkerOptions(sleep: 0, maxTries: 1);
        for ($index = 0; $index < 3; $index++) {
            $worker->runNextJob('database', 'synthetic', $options);
        }
        $this->assertSame(0, $batch->fresh()->pendingJobs);
        $this->assertSame(['batch', 'chain first', 'chain second', 'direct', 'sync'], DB::table('queue_boundary_marks')->orderBy('name')->pluck('name')->all());
        $retry = Queue::connection('database');
        $retry->push(new QueueBoundaryJob('retry'), '', 'synthetic');
        $reservation = $retry->pop('synthetic');
        $reservation->release(0);
        $reservation = $retry->pop('synthetic');
        $this->assertSame(2, $reservation->attempts());
        $uuid = $this->app['queue.failer']->log('database', 'synthetic', $reservation->getRawBody(), new RuntimeException('synthetic failure'));
        $this->assertSame('synthetic', $this->app['queue.failer']->find($uuid)->queue);
        $reservation->delete();
        $this->assertSame(0, $retry->size('synthetic'));

        $cache = Cache::store('database');
        $cache->put('synthetic', 'private', 30);
        $this->assertSame('private', $cache->get('synthetic'));
        $this->verifySchedulerMutex('database');
        $cache->flush();
        $this->assertNull($cache->get('synthetic'));

        try {
            Queue::connection('sqs');
            $this->fail('The unsupported queue transport was selected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('has not been configured', $exception->getMessage());
        }
        if (getenv('PSLAB_QUEUE_PROBE') !== 'redis') {
            $this->assertArrayNotHasKey('redis', config('queue.connections'));
            $this->assertSame([], config('database.redis'));

            return;
        }

        $this->assertSame('6.3.0', phpversion('redis'));
        $this->assertSame('127.0.0.1', config('database.redis.default.host'));
        $key = 'control:'.Str::uuid();
        Redis::connection('default')->set($key, 'keep');
        Cache::store('redis')->put('synthetic', 'private', 30);
        $this->assertSame('private', Cache::store('redis')->get('synthetic'));
        $this->assertNull(Redis::connection('cache')->get($key));
        $this->verifySchedulerMutex('redis');
        Cache::store('redis')->flush();
        $this->assertSame('keep', Redis::connection('default')->get($key));
        $this->assertNull(Cache::store('redis')->get('synthetic'));
        $redisQueue = Queue::connection('redis');
        $redisQueue->push(new QueueBoundaryJob('redis'), '', 'synthetic');
        $this->assertSame(1, $redisQueue->size('synthetic'));
        $worker->runNextJob('redis', 'synthetic', $options);
        $this->assertTrue(DB::table('queue_boundary_marks')->where('name', 'redis')->exists());
        $this->assertSame(0, $redisQueue->size('synthetic'));
    }

    private function verifySchedulerMutex(string $store): void
    {
        $schedule = new Schedule();
        $schedule->useCache($store);
        $event = $schedule->call(static fn () => null)->name('synthetic')->withoutOverlapping();
        $this->assertTrue($event->mutex->create($event));
        $this->assertFalse($event->mutex->create($event));
        $event->mutex->forget($event);
        $this->assertFalse($event->mutex->exists($event));
    }
}

final class QueueBoundaryJob implements ShouldQueue
{
    use Batchable, InteractsWithQueue, Queueable;

    public function __construct(public string $name) {}

    public function handle(): void
    {
        DB::table('queue_boundary_marks')->insert(['name' => $this->name]);
    }
}
