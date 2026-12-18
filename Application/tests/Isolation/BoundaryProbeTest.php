<?php

namespace Tests\Isolation;

use Tests\TestCase;

final class BoundaryProbeTest extends TestCase
{
    public function test_guest_boots_the_actual_harness_with_the_synthetic_profile(): void
    {
        $this->assertSame('13.48.0', $this->app->version());
        $this->assertTrue($this->app->isBooted());
        $this->assertSame('testing', $this->app->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
        $this->assertSame(1, (int) $this->app['db']->connection()->getPdo()->query('SELECT 1')->fetchColumn());
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('base64:' . base64_encode(implode('', array_map(chr(...), range(1, 32)))), config('app.key'));

        foreach (['HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY', 'NO_PROXY', 'DATABASE_URL', 'DB_URL', 'DB_PASSWORD', 'APP_BASE_PATH'] as $name) {
            $this->assertFalse(getenv($name), $name);
        }
        $this->assertFalse($this->app->configurationIsCached());
    }
}
