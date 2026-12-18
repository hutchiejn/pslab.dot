<?php

namespace Tests\Isolation;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use PDO;
use RuntimeException;

final class DatabaseGuard
{
    public static function selectedBeforeProviders(Application $app): void
    {
        self::sqliteBeforeProviders($app, ':memory:');
        if (getenv('PSLAB_DB_PROFILE') !== 'mariadb') {
            return;
        }

        $file = 'C:\\pslab-test\\maria-profile.json';
        $profile = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $runId = getenv('PSLAB_ISOLATED_RUN');
        if (!is_array($profile) || ($profile['run_id'] ?? null) !== $runId
            || !is_int($profile['port'] ?? null) || $profile['port'] < 49152 || $profile['port'] > 65535
            || !is_string($profile['password'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $profile['password'])
            || realpath('C:\\pslab-test\\tmp\\mariadb-data') !== 'C:\\pslab-test\\tmp\\mariadb-data') {
            throw new RuntimeException('The isolated test harness requires the guest-provisioned MariaDB profile.');
        }

        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($profile, $runId): void {
            $config = $app['config'];
            $config->set('database.default', 'mysql');
            $config->set('database.connections', ['mysql' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => $profile['port'],
                'database' => 'pslab-test-'.substr($runId, 0, 12),
                'username' => 'pslab_test',
                'password' => $profile['password'],
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'options' => [PDO::ATTR_TIMEOUT => 5],
            ]]);
        });
    }

    public static function sqliteBeforeProviders(Application $app, string $database, ?string $fixtureDirectory = null): void
    {
        if ($app->configurationIsCached()) {
            throw new RuntimeException('The isolated test harness refuses cached Laravel configuration.');
        }

        $scratch = realpath('C:\\pslab-test\\tmp');
        $parent = $database === ':memory:' ? null : realpath(dirname($database));
        if ($database !== ':memory:') {
            $approved = $fixtureDirectory === null
                ? $scratch && $parent && str_starts_with($parent, $scratch.DIRECTORY_SEPARATOR) && basename($database) === 'trading.sqlite'
                : $parent === $fixtureDirectory && match (basename($database)) {
                    'admin-forms.sqlite' => str_starts_with(basename($fixtureDirectory), 'admin-forms-'),
                    'trading.sqlite' => str_starts_with(basename($fixtureDirectory), 'pslab-trading-'),
                    default => false,
                };
            if (!$approved || realpath($database) !== $database) {
                throw new RuntimeException('The isolated test harness requires its disposable SQLite database.');
            }
        }

        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($database): void {
            $config = $app['config'];
            $connections = $config->get('database.connections', []);
            $sqlite = $connections['sqlite'] ?? [];

            if ($config->get('database.default') !== 'sqlite' || ($sqlite['driver'] ?? null) !== 'sqlite'
                || ($sqlite['database'] ?? null) !== $database || !empty($sqlite['url'])
                || !empty($sqlite['host']) || !empty($sqlite['port']) || !empty($sqlite['unix_socket'])
                || isset($sqlite['read']) || isset($sqlite['write'])
                || !empty($sqlite['username']) || !empty($sqlite['password'])) {
                throw new RuntimeException('The isolated test harness refused the resolved SQLite connection.');
            }

            $defaults = ['mysql' => '127.0.0.1', 'pgsql' => '127.0.0.1', 'sqlsrv' => 'localhost'];
            foreach ($connections as $name => $connection) {
                if ($name === 'sqlite') {
                    continue;
                }
                if (!isset($defaults[$name]) || ($connection['driver'] ?? null) !== $name
                    || ($connection['host'] ?? null) !== $defaults[$name] || ($connection['database'] ?? null) !== $database
                    || ($connection['username'] ?? null) !== 'forge' || ($connection['password'] ?? null) !== ''
                    || !empty($connection['url']) || !empty($connection['unix_socket'])
                    || isset($connection['read']) || isset($connection['write'])) {
                    throw new RuntimeException('The isolated test harness refused a secondary database connection.');
                }
            }

            // Disable the framework's unused defaults before services can resolve them.
            $config->set('database.connections', ['sqlite' => $sqlite]);
        });
    }
}
