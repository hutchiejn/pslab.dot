<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ProductionRuntimeSafetyTest extends TestCase
{
    // PSLAB_PHASE2_RUNTIME_SAFETY_TEST_V1
    private function appRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public function test_allow_br_escapes_html_before_adding_line_breaks(): void
    {
        $rendered = allowBr("<script>alert('xss')</script>\nsecond line");

        self::assertStringNotContainsString('<script>', $rendered);
        self::assertStringContainsString('&lt;script&gt;', $rendered);
        self::assertStringContainsString('&lt;/script&gt;', $rendered);
        self::assertMatchesRegularExpression('/<br\s*\/?' . '>/i', $rendered);
        self::assertStringContainsString('second line', $rendered);
    }

    public function test_queue_retry_after_is_above_longest_current_job_timeout(): void
    {
        $queue = (string) file_get_contents($this->appRoot().'/config/queue.php');

        self::assertStringContainsString('PSLAB_PHASE2_QUEUE_RETRY_SAFETY_V1', $queue);
        self::assertStringContainsString("env('QUEUE_RETRY_AFTER', 420)", $queue);

        preg_match_all('/public int \$timeout = (\d+);/', $this->jobSources(), $matches);
        self::assertNotEmpty($matches[1]);
        self::assertLessThan(420, max(array_map('intval', $matches[1])));
    }

    public function test_production_runtime_gate_and_deployment_templates_exist(): void
    {
        $command = (string) file_get_contents(
            $this->appRoot().'/app/Console/Commands/CheckProductionRuntime.php'
        );

        self::assertStringContainsString('PSLAB_PHASE2_PRODUCTION_RUNTIME_CHECK_V1', $command);
        self::assertStringContainsString("'CACHE_DRIVER'", $command);
        self::assertStringContainsString("'SESSION_SECURE_COOKIE'", $command);
        self::assertStringContainsString('database retry_after', $command);

        self::assertFileExists($this->appRoot().'/deploy/production.env.example');
        self::assertFileExists($this->appRoot().'/deploy/supervisor/pscriptlab-worker.conf.example');
        self::assertFileExists($this->appRoot().'/deploy/supervisor/pscriptlab-scheduler.conf.example');

        $env = (string) file_get_contents($this->appRoot().'/deploy/production.env.example');
        self::assertMatchesRegularExpression('/^APP_ENV=production$/m', $env);
        self::assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $env);
        self::assertMatchesRegularExpression('/^CACHE_DRIVER=redis$/m', $env);
        self::assertMatchesRegularExpression('/^QUEUE_CONNECTION=database$/m', $env);
        self::assertMatchesRegularExpression('/^QUEUE_RETRY_AFTER=420$/m', $env);
        self::assertMatchesRegularExpression('/^SESSION_SECURE_COOKIE=true$/m', $env);
    }

    private function jobSources(): string
    {
        $sources = '';
        foreach (glob($this->appRoot().'/app/Jobs/*.php') ?: [] as $path) {
            if (str_ends_with($path, '.bak')) {
                continue;
            }
            $sources .= "\n".(string) file_get_contents($path);
        }

        return $sources;
    }
}