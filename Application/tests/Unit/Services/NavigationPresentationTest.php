<?php
namespace Tests\Unit\Services;
use App\Services\Navigation\NavigationPresentation;
use PHPUnit\Framework\TestCase;
final class NavigationPresentationTest extends TestCase
{
    public function test_descendant_active_state_respects_path_and_host_boundaries(): void
    {
        $this->assertTrue(NavigationPresentation::active('/tools', 'https://example.test/tools/risk'));
        $this->assertFalse(NavigationPresentation::active('/tools', 'https://example.test/toolset'));
        $this->assertFalse(NavigationPresentation::active('https://other.test/tools', 'https://example.test/tools/risk'));
        $this->assertFalse(NavigationPresentation::active('/', 'https://example.test/tools'));
        $this->assertFalse(NavigationPresentation::active('http://example.test/tools', 'https://example.test/tools/risk'));
        $this->assertFalse(NavigationPresentation::active('https://example.test:8443/tools', 'https://example.test/tools/risk'));
        $this->assertTrue(NavigationPresentation::active('https://EXAMPLE.test:443/tools', 'https://example.test/tools/risk'));
    }
}
