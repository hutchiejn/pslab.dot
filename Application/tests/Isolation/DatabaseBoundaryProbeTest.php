<?php

namespace Tests\Isolation;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseBoundaryProbeTest extends TestCase
{
    public static function rejectedConfigurations(): array
    {
        return [
            'missing target' => ['database.connections.sqlite.database', null],
            'different driver' => ['database.default', 'mysql'],
            'wrong database' => ['database.connections.sqlite.database', 'synthetic-unsafe.sqlite'],
            'unsafe URL' => ['database.connections.sqlite.url', 'mysql://synthetic.invalid'],
            'primary read override' => ['database.connections.sqlite.read', ['host' => 'synthetic.invalid']],
            'secondary host' => ['database.connections.mysql.host', 'synthetic.invalid'],
            'secondary password' => ['database.connections.mysql.password', 'synthetic-wrong-password'],
            'unknown connection' => ['database.connections.extra', ['driver' => 'mysql']],
        ];
    }

    #[DataProvider('rejectedConfigurations')]
    public function test_configuration_is_rejected_before_providers(string $key, mixed $value): void
    {
        require __DIR__.'/preflight.php';
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($key, $value): void {
            $app['config']->set($key, $value);
        });
        $app->beforeBootstrapping(RegisterProviders::class, static function (): void {
            self::fail('Provider registration started before the synthetic database fault was rejected.');
        });
        DatabaseGuard::sqliteBeforeProviders($app, ':memory:');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The isolated test harness refused');
        $app->make(Kernel::class)->bootstrap();
    }
}
