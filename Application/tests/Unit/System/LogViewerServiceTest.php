<?php

namespace Tests\Unit\System;

use App\Services\System\LogViewerService;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\TestCase;

class LogViewerServiceTest extends TestCase
{
    private string $directory;
    private LogViewerService $logs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path('framework/testing/log-viewer-' . uniqid());
        File::ensureDirectoryExists($this->directory);
        $this->logs = new LogViewerService($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_it_reads_multiline_entries_newest_first_and_filters_server_side(): void
    {
        File::put($this->directory . '/laravel.log', implode("\n", [
            '[2026-09-20 08:00:00] production.INFO: Old message',
            '[2026-09-21 09:00:00] production.ERROR: Needle failure',
            '#0 /var/www/app.php(10): run()',
            '#1 {main}',
            '[2026-09-22 10:00:00] local.WARNING: New warning',
            '',
        ]));

        $result = $this->logs->read('laravel.log', [
            'q' => 'needle',
            'level' => 'ERROR',
            'environment' => 'production',
            'from' => '2026-09-21',
            'to' => '2026-09-21',
        ]);

        $this->assertCount(1, $result['entries']);
        $this->assertSame('ERROR', $result['entries'][0]['level']);
        $this->assertStringContainsString('#1 {main}', $result['entries'][0]['message']);
    }

    public function test_cursor_pagination_continues_before_the_last_returned_entry(): void
    {
        File::put($this->directory . '/laravel.log', implode("\n", [
            '[2026-09-20 08:00:00] production.INFO: First',
            '[2026-09-21 09:00:00] production.ERROR: Second',
            '[2026-09-22 10:00:00] production.WARNING: Third',
            '',
        ]));

        $newest = $this->logs->read('laravel.log', [], 0, 1);
        $older = $this->logs->read('laravel.log', [], $newest['next_cursor'], 1);

        $this->assertSame('Third', $newest['entries'][0]['message']);
        $this->assertSame('Second', $older['entries'][0]['message']);
        $this->assertNotSame($newest['entries'][0]['offset'], $older['entries'][0]['offset']);
    }

    public function test_plain_worker_logs_are_returned_as_individual_lines(): void
    {
        File::put($this->directory . '/worker.log', "worker started\njob completed\n");

        $result = $this->logs->read('worker.log');

        $this->assertSame(['job completed', 'worker started'], array_column($result['entries'], 'message'));
        $this->assertSame(['RAW', 'RAW'], array_column($result['entries'], 'level'));
    }

    public function test_it_reassembles_an_entry_that_crosses_internal_read_chunks(): void
    {
        $longContext = str_repeat('x', 70000);
        File::put($this->directory . '/laravel.log', implode("\n", [
            '[2026-09-21 09:00:00] production.ERROR: Large exception',
            $longContext,
            '[2026-09-22 10:00:00] production.INFO: Newest entry',
            '',
        ]));

        $result = $this->logs->read('laravel.log', [], 0, 2);

        $this->assertSame('Newest entry', $result['entries'][0]['message']);
        $this->assertStringContainsString($longContext, $result['entries'][1]['message']);
    }

    public function test_it_lists_only_real_log_files_and_rejects_path_traversal(): void
    {
        File::put($this->directory . '/laravel.log', 'safe');
        File::put($this->directory . '/secret.txt', 'not a log');

        $this->assertSame(['laravel.log'], array_column($this->logs->files(), 'name'));

        $this->expectException(InvalidArgumentException::class);
        $this->logs->path('../laravel.log');
    }

    public function test_clear_truncates_the_file_without_deleting_it(): void
    {
        $path = $this->directory . '/laravel.log';
        File::put($path, '[2026-09-22 10:00:00] production.ERROR: Failure');

        $this->logs->clear('laravel.log');

        $this->assertFileExists($path);
        $this->assertSame(0, filesize($path));
    }
}
