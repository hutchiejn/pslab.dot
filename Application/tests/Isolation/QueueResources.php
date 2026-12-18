<?php

namespace Tests\Isolation;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use RuntimeException;

final class QueueResources
{
    public static function configureBeforeProviders(Application $app, bool $browser = false): void
    {
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($browser): void {
            $config = $app['config'];
            $database = $config->get('database.default');
            $queue = $config->get('queue.connections.database', []);
            $cache = $config->get('cache.stores.database', []);
            if ($config->get('queue.default') !== ($browser ? 'database' : 'sync') || $config->get('cache.default') !== 'array'
                || $config->get('session.driver') !== ($browser ? 'file' : 'array')
                || ($queue['driver'] ?? null) !== 'database' || ($queue['table'] ?? null) !== 'jobs'
                || ($cache['driver'] ?? null) !== 'database' || ($cache['table'] ?? null) !== 'cache'
                || (($queue['connection'] ?? null) !== null && $queue['connection'] !== $database)
                || (($cache['connection'] ?? null) !== null && $cache['connection'] !== $database)
                || (($cache['lock_connection'] ?? null) !== null && $cache['lock_connection'] !== $database)) {
                throw new RuntimeException('The test runner refused an unapproved queue, cache or session target.');
            }

            $queue['connection'] = $database;
            $cache['connection'] = $cache['lock_connection'] = $database;
            $config->set('queue.connections', ['sync' => ['driver' => 'sync'], 'database' => $queue]);
            $config->set('queue.failed', ['driver' => 'database-uuids', 'database' => $database, 'table' => 'failed_jobs']);
            $config->set('queue.batching', ['driver' => 'database', 'database' => $database, 'table' => 'job_batches']);
            $config->set('cache.stores', ['array' => ['driver' => 'array'], 'database' => $cache]);
            $config->set('database.redis', []);

            if (getenv('PSLAB_QUEUE_PROBE') === 'redis') {
                self::configureRedis($config);
            }
        });
    }

    private static function configureRedis($config): void
    {
        $file = 'C:\\pslab-test\\redis-profile.json';
        $profile = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!extension_loaded('redis') || !is_array($profile) || ($profile['run_id'] ?? null) !== getenv('PSLAB_ISOLATED_RUN')
            || !is_int($profile['port'] ?? null) || $profile['port'] < 49152 || $profile['port'] > 65535
            || !is_string($profile['password'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $profile['password'])) {
            throw new RuntimeException('The test runner requires a guest-provisioned Redis profile.');
        }

        $redis = ['host' => '127.0.0.1', 'port' => $profile['port'], 'password' => $profile['password'], 'timeout' => 2.0, 'read_timeout' => 2.0];
        $config->set('database.redis', ['client' => 'phpredis', 'default' => $redis + ['database' => 0], 'cache' => $redis + ['database' => 1]]);
        $config->set('queue.connections.redis', ['driver' => 'redis', 'connection' => 'default', 'queue' => 'synthetic', 'retry_after' => 10]);
        $config->set('cache.stores.redis', ['driver' => 'redis', 'connection' => 'cache', 'lock_connection' => 'default']);
    }
}
