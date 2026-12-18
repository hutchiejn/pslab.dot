<?php

namespace Tests\Feature\Assets;

use App\Models\PaymentGateway;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class GatewayCredentialVisibilityTest extends TestCase
{
    public function test_gateway_credentials_render_masked_with_separate_accessible_toggles(): void
    {
        config(['system.demo_mode' => false]);
        $gateway = new PaymentGateway(['name' => 'Fixture Gateway', 'credentials' => ['api_key' => 'fixture-key', 'secret_key' => 'fixture-secret']]);
        $gateway->id = 99;
        $source = file_get_contents(resource_path('views/admin/settings/gateways/edit.blade.php'));
        // Render the actual form without the unrelated admin dashboard shell.
        $source = str_replace("@extends('admin.layouts.form')", '', $source);
        $html = Blade::render($source . " @yield('content')", ['gateway' => $gateway]);
        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $fields = $xpath->query('//input[starts-with(@name,"credentials[")]');
        $this->assertCount(2, $fields);
        foreach ($fields as $index => $input) {
            $this->assertSame('password', $input->getAttribute('type'));
            $this->assertSame('off', $input->getAttribute('autocomplete'));
            $this->assertSame(['fixture-key', 'fixture-secret'][$index], $input->getAttribute('value'));
            $id = $input->getAttribute('id');
            $this->assertCount(1, $xpath->query('//label[@for="' . $id . '"]'));
            $button = $xpath->query('//button[@aria-controls="' . $id . '"]')->item(0);
            $this->assertNotNull($button);
            $this->assertSame('button', $button->getAttribute('type'));
            $this->assertSame('false', $button->getAttribute('aria-pressed'));
            $this->assertSame('Show', trim($button->textContent));
        }
    }
}
