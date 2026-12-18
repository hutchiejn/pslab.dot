<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use RuntimeException;
use Tests\Isolation\DatabaseGuard;
use Tests\Isolation\ExternalTransports;
use Tests\Isolation\PrivateResources;
use Tests\Isolation\QueueResources;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        require __DIR__.'/Isolation/preflight.php';

        $app = require __DIR__.'/../bootstrap/app.php';

        DatabaseGuard::selectedBeforeProviders($app);
        QueueResources::configureBeforeProviders($app);
        PrivateResources::configureBeforeProviders($app);
        ExternalTransports::restrictBeforeProviderBoot($app);

        $app->make(Kernel::class)->bootstrap();

        // PSLAB_PHASE1_TEST_DATABASE_GUARD_V1
        // This executes immediately after Laravel bootstraps and before Laravel's
        // RefreshDatabase/DatabaseMigrations test traits can mutate the schema.
        $this->assertSafeTestingDatabase($app);

        return $app;
    }

    private function assertSafeTestingDatabase($app): void
    {
        if (!$app->environment('testing')) {
            throw new RuntimeException(
                'PHPUnit refused to run because APP_ENV is not testing.'
            );
        }

        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($connection === 'sqlite' && $database === ':memory:') {
            return;
        }

        if (!$this->databaseNameLooksDisposable($database)) {
            throw new RuntimeException(
                sprintf(
                    'PHPUnit refused to use database "%s" on connection "%s". '.
                    'Use an in-memory SQLite database or a dedicated database whose name contains test/testing.',
                    $database,
                    $connection
                )
            );
        }
    }

    private function databaseNameLooksDisposable(string $database): bool
    {
        if ($database === '') {
            return false;
        }

        $normalized = str_replace('\\', '/', $database);
        $name = pathinfo(basename($normalized), PATHINFO_FILENAME);

        return preg_match('/(?:^|[_-])(?:test|testing)(?:[_-]|$)/i', $name) === 1;
    }
}
