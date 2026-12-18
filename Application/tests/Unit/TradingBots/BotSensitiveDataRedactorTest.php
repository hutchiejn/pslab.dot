<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotSensitiveDataRedactor;
use PHPUnit\Framework\TestCase;

class BotSensitiveDataRedactorTest extends TestCase
{
    public function test_redacts_sensitive_array_keys_recursively(): void
    {
        $redactor = new BotSensitiveDataRedactor();

        $redacted = $redactor->redact([
            'request' => [
                'api_key' => 'public-key-value',
                'secret' => 'super-secret-value',
                'signature' => 'signed-value',
                'symbol' => 'BTCUSDT',
            ],
            'headers' => [
                'X-MBX-APIKEY' => 'binance-key',
                'X-BAPI-SIGN' => 'bybit-signature',
            ],
        ]);

        $this->assertSame('[redacted]', $redacted['request']['api_key']);
        $this->assertSame('[redacted]', $redacted['request']['secret']);
        $this->assertSame('[redacted]', $redacted['request']['signature']);
        $this->assertSame('BTCUSDT', $redacted['request']['symbol']);
        $this->assertSame('[redacted]', $redacted['headers']['X-MBX-APIKEY']);
        $this->assertSame('[redacted]', $redacted['headers']['X-BAPI-SIGN']);
    }

    public function test_redacts_sensitive_query_string_and_message_fragments(): void
    {
        $redactor = new BotSensitiveDataRedactor();

        $message = 'Request failed for https://api.test/order?symbol=BTCUSDT&signature=abc123&api_key=key123 password=secret123';

        $redacted = $redactor->redact($message);

        $this->assertStringContainsString('symbol=BTCUSDT', $redacted);
        $this->assertStringNotContainsString('abc123', $redacted);
        $this->assertStringNotContainsString('key123', $redacted);
        $this->assertStringNotContainsString('secret123', $redacted);
        $this->assertStringContainsString('signature=[redacted]', $redacted);
        $this->assertStringContainsString('api_key=[redacted]', $redacted);
        $this->assertStringContainsString('password=[redacted]', $redacted);
    }
}
