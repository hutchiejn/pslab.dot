<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CronJobSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_cronjob_route_rejects_requests_when_cron_key_is_empty(): void
    {
        $this->storeCronSettings('');

        Artisan::shouldReceive('call')->never();

        $response = $this->getJson(route('cronjob'));

        $response->assertForbidden();
        $response->assertJsonPath('status', 'error');
    }

    public function test_public_cronjob_route_rejects_missing_key_when_a_key_is_configured(): void
    {
        $this->storeCronSettings('configured-secret');

        Artisan::shouldReceive('call')->never();

        $response = $this->getJson(route('cronjob'));

        $response->assertForbidden();
        $response->assertJsonPath('status', 'error');
    }

    public function test_public_cronjob_route_rejects_wrong_key(): void
    {
        $this->storeCronSettings('configured-secret');

        Artisan::shouldReceive('call')->never();

        $response = $this->getJson(route('cronjob', ['key' => 'wrong-secret']));

        $response->assertForbidden();
        $response->assertJsonPath('status', 'error');
    }

    public function test_public_cronjob_route_runs_scheduler_only_with_matching_key(): void
    {
        $this->storeCronSettings('configured-secret');

        Artisan::shouldReceive('call')
            ->once()
            ->with('schedule:run')
            ->andReturn(0);

        $response = $this->getJson(route('cronjob', ['key' => 'configured-secret']));

        $response->assertOk();
        $response->assertJsonPath('status', 'success');

        $stored = DB::table('settings')->where('key', 'cronjob')->value('value');
        $decoded = json_decode($stored, true);
        $this->assertSame('configured-secret', $decoded['key'] ?? null);
        $this->assertNotEmpty($decoded['last_execution'] ?? null);
    }

    private function storeCronSettings(string $key): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'cronjob'],
            ['value' => json_encode(['key' => $key, 'last_execution' => ''])]
        );

        $this->resetSettingsCache();
    }
}
