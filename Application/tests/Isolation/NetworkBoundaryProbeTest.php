<?php

namespace Tests\Isolation;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class NetworkBoundaryProbeTest extends TestCase
{
    public function test_database_queue_worker_child_cannot_leave_the_guest(): void
    {
        $migrations = glob(database_path('migrations/*_create_jobs_table.php'));
        (require $migrations[0])->up();
        Queue::connection('database')->push(new NetworkBoundaryJob(), '', 'synthetic');
        $this->app['queue.worker']->runNextJob('database', 'synthetic', new WorkerOptions(sleep: 0, maxTries: 1));
        $actual = NetworkBoundaryJob::$outcome;
        $this->assertNotNull($actual);
        $this->assertSame(0, $actual['exit']);
        $this->assertSame(0, $actual['pending']);
        $this->assertNotEmpty($actual['checks']);
        $this->assertNotContains(false, $actual['checks'], json_encode($actual));
        $this->assertSame(0, Queue::connection('database')->size('synthetic'));
        echo json_encode($actual['checks'], JSON_THROW_ON_ERROR).PHP_EOL;
    }
}

final class NetworkBoundaryJob implements ShouldQueue
{
    use Queueable;

    public static ?array $outcome = null;

    public function handle(): void
    {
        $process = new Process([PHP_BINARY, '-c', php_ini_loaded_file(),
            'tests/Isolation/network-stream.php', getenv('PSLAB_LOOPBACK_BASE')], base_path(), timeout: 20);
        $exit = $process->run();
        self::$outcome = ['exit' => $exit, 'pending' => Queue::connection('database')->size('other-synthetic'),
            'checks' => json_decode($process->getOutput(), true), 'errors' => $process->getErrorOutput()];
    }
}
