<?php

namespace Tests;

use App\Models\Settings;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use ReflectionProperty;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } catch (Throwable $exception) {
            HandleExceptions::flushState($this);

            throw $exception;
        }
    }

    protected function resetSettingsCache(): void
    {
        (new ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        Settings::flushCache();
    }
}
