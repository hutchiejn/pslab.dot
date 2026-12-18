<?php

namespace Tests\Unit\Services;

use App\Services\FingerprintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class FingerprintServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_limit_uses_ip_counter_even_when_fingerprint_changes(): void
    {
        Config::set('app.tools_free_mode', false);
        Config::set('app.tool_guest_limit', 2);

        $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.10');

        $service = app(FingerprintService::class);

        $firstCheck = $service->checkUsageLimit('strategy-analyzer', 'fingerprint-one');
        $this->assertTrue($firstCheck['allowed']);

        $service->logUsage('strategy-analyzer', 'calculate', 'fingerprint-one', null, [
            'method' => 'POST',
            'path' => 'api/strategy-metrics',
            'has_file' => false,
        ]);

        $secondCheck = $service->checkUsageLimit('strategy-analyzer', 'fingerprint-two');
        $this->assertTrue($secondCheck['allowed']);

        $service->logUsage('strategy-analyzer', 'calculate', 'fingerprint-two', null, [
            'method' => 'POST',
            'path' => 'api/strategy-metrics',
            'has_file' => false,
        ]);

        $thirdCheck = $service->checkUsageLimit('strategy-analyzer', 'fingerprint-three');

        $this->assertFalse($thirdCheck['allowed']);
        $this->assertSame(2, $thirdCheck['used']);
        $this->assertSame(0, $thirdCheck['remaining']);
        $this->assertSame('anonymous_fingerprint_ip', $thirdCheck['reason']);
    }
}
