<?php

namespace Tests\Unit\Services;

use App\Services\ToolAuthenticationService;
use App\Services\TradingviewToolDomainService;
use PHPUnit\Framework\TestCase;

class ToolAuthenticationServiceTest extends TestCase
{
    public function test_unlimited_usage_info_matches_usage_limit_contract(): void
    {
        $service = new ToolAuthenticationService(
            $this->createMock(TradingviewToolDomainService::class)
        );

        $usageInfo = $service->unlimitedUsageInfo();

        $this->assertArrayHasKey('allowed', $usageInfo);
        $this->assertTrue($usageInfo['allowed']);
        $this->assertSame(-1, $usageInfo['remaining']);
        $this->assertSame(-1, $usageInfo['limit']);
        $this->assertSame(0, $usageInfo['used']);
        $this->assertSame('admin_unlimited', $usageInfo['reason']);
    }
}
