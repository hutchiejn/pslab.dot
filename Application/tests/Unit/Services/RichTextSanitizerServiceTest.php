<?php

namespace Tests\Unit\Services;

use App\Services\RichTextSanitizerService;
use Tests\TestCase;

class RichTextSanitizerServiceTest extends TestCase
{
    public function test_it_removes_executable_html_and_preserves_safe_formatting(): void
    {
        $sanitizer = app(RichTextSanitizerService::class);

        $html = '<p class="intro">Safe <strong>copy</strong></p>'
            . '<img src="https://example.com/chart.png" onerror="alert(1)">'
            . '<script>alert("xss")</script>'
            . '<a href="javascript:alert(1)" target="_blank">bad</a>'
            . '<a href="https://tradingview.com" target="_blank">good</a>';

        $sanitized = $sanitizer->sanitize($html);

        $this->assertStringContainsString('<p class="intro">Safe <strong>copy</strong></p>', $sanitized);
        $this->assertStringContainsString('<img src="https://example.com/chart.png" alt="">', $sanitized);
        $this->assertStringContainsString('<a target="_blank" rel="noopener noreferrer">bad</a>', $sanitized);
        $this->assertStringContainsString('<a href="https://tradingview.com" target="_blank" rel="noopener noreferrer">good</a>', $sanitized);
        $this->assertStringNotContainsString('<script>', $sanitized);
        $this->assertStringNotContainsString('onerror=', $sanitized);
        $this->assertStringNotContainsString('javascript:alert(1)', $sanitized);
    }
}
