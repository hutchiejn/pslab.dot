<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ProductionCriticalRemediationTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_sensitive_and_operational_files_are_not_present_in_web_root(): void
    {
        $paths = [
            'check_exchanges.php',
            'create-admin.php',
            'index28.php',
            'php_error.log',
            'pscriptlab.sql',
            'pscriptlab.test-key.pem',
            'Application/clear_production_cache.php',
            'Application/regenerate_production_data.php',
            'Application/list_users.php',
            'Application/debug_access_status.php',
            'Application/check_production_data.php',
            'Application/test-spot-api.php',
            'Application/public/clear-opcache.php',
        ];

        foreach ($paths as $relative) {
            self::assertFileDoesNotExist(
                $this->root().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative),
                $relative.' must not be shipped in the web root.'
            );
        }
    }

    public function test_web_server_hardening_markers_are_present(): void
    {
        $rootHtaccess = (string) file_get_contents($this->root().'/.htaccess');
        $publicHtaccess = (string) file_get_contents($this->root().'/Application/public/.htaccess');
        $webConfig = (string) file_get_contents($this->root().'/web.config');

        self::assertStringContainsString('PSLAB_PHASE1_CRITICAL_WEBROOT_HARDENING_V1', $rootHtaccess);
        self::assertStringContainsString('^(?!index\\.php$).*\\.php$', $rootHtaccess);
        self::assertStringContainsString('PSLAB_PHASE1_PUBLIC_PHP_HARDENING_V1', $publicHtaccess);
        self::assertStringContainsString('PSLAB_PHASE1_CRITICAL_IIS_HARDENING_V1', $webConfig);
        self::assertStringContainsString('<add segment="Application" />', $webConfig);
    }

    public function test_example_environment_has_no_reusable_application_key(): void
    {
        $env = (string) file_get_contents($this->root().'/Application/.env.example');
        self::assertMatchesRegularExpression('/^APP_KEY=\s*$/m', $env);
    }

    public function test_phpunit_is_pinned_to_a_dedicated_testing_database_and_has_runtime_guard(): void
    {
        $xml = simplexml_load_file($this->root().'/Application/phpunit.xml');
        self::assertNotFalse($xml);

        $values = [];
        foreach ($xml->php->server as $server) {
            $values[(string) $server['name']] = (string) $server['value'];
        }

        self::assertSame('testing', $values['APP_ENV'] ?? null);
        // Neither PHPUnit nor the developer host selects a database anymore.
        // The approved runner proves an isolated SQLite (or guest MariaDB) profile.
        self::assertArrayNotHasKey('DB_CONNECTION', $values);
        self::assertArrayNotHasKey('DB_DATABASE', $values);
        self::assertSame('tests/Isolation/phpunit-bootstrap.php', (string) $xml['bootstrap']);
        $preflight = (string) file_get_contents($this->root().'/Application/tests/Isolation/preflight.php');
        self::assertStringContainsString("getenv('DB_CONNECTION') !== 'sqlite'", $preflight);
        self::assertStringContainsString("getenv('DB_DATABASE') !== ':memory:'", $preflight);

        $guard = (string) file_get_contents($this->root().'/Application/tests/CreatesApplication.php');
        self::assertStringContainsString('PSLAB_PHASE1_TEST_DATABASE_GUARD_V1', $guard);
        self::assertStringContainsString('assertSafeTestingDatabase', $guard);
        self::assertStringContainsString('DatabaseGuard::selectedBeforeProviders', $guard);
    }
}