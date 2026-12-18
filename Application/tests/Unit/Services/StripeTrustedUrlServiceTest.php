<?php

namespace Tests\Unit\Services;

use App\Services\StripeTrustedUrlService;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class StripeTrustedUrlServiceTest extends TestCase
{
    public function test_untrusted_urls_are_rejected_and_logged(): void
    {
        Log::spy();

        $service = app(StripeTrustedUrlService::class);

        $this->assertNull($service->sanitize('https://evil.example.com/invoice/123', 'invoice_pdf', [
            'invoice_id' => 'in_123',
        ]));

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) {
            return $message === 'Rejected untrusted Stripe billing URL.'
                && ($context['invoice_id'] ?? null) === 'in_123';
        })->once();
    }

    public function test_trusted_stripe_urls_are_allowed(): void
    {
        $service = app(StripeTrustedUrlService::class);

        $url = 'https://invoice.stripe.com/i/acct_123/test_invoice';

        $this->assertSame($url, $service->sanitize($url, 'hosted_invoice_url'));
    }
}
