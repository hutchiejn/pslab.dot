<?php

namespace Tests\Isolation;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use RuntimeException;

final class PrivateResources
{
    public static function configureBeforeProviders(Application $app): void
    {
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app): void {
            $config = $app['config'];
            if ($config->get('filesystems.default') !== 'local' || $config->get('mail.default') !== 'array'
                || $config->get('broadcasting.default') !== 'null' || $config->get('logging.default') !== 'stderr') {
                throw new RuntimeException('The test runner refused a nonlocal storage or delivery default.');
            }

            $config->set('filesystems.disks', [
                'direct' => ['driver' => 'local', 'root' => dirname($app->basePath())],
                'local' => ['driver' => 'local', 'root' => $app->storagePath('app')],
                'public' => ['driver' => 'local', 'root' => $app->storagePath('app/public'), 'visibility' => 'public'],
            ]);
            $config->set('mail.mailers', ['array' => ['transport' => 'array']]);
            $config->set('mail.from', ['address' => 'sender@example.invalid', 'name' => 'Synthetic sender']);
            $config->set('broadcasting.connections', ['null' => ['driver' => 'null']]);
            $config->set('logging.channels', array_intersect_key($config->get('logging.channels', []),
                array_flip(['stack', 'single', 'daily', 'stderr', 'null', 'emergency'])));
            $config->set('session.cookie', 'pslab_synthetic_session');
            $config->set('session.domain', null);
        });
    }
}
