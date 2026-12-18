<?php

namespace Tests\Isolation;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Http\Client\Factory;
use RuntimeException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\StreamingClientInterface;

final class ExternalTransports implements ClientInterface, StreamingClientInterface
{
    public static function restrictBeforeProviderBoot(Application $app): void
    {
        $app->afterBootstrapping(RegisterProviders::class, static function (Application $app): void {
            $app->make(Factory::class)->preventStrayRequests();
            $denied = new self();
            ApiRequestor::setHttpClient($denied);
            ApiRequestor::setStreamingHttpClient($denied);
        });
    }

    public function request($method, $absUrl, $headers, $params, $hasFile): array
    {
        throw new RuntimeException('No Stripe HTTP fixture registered for this isolated test.');
    }

    public function requestStream($method, $absUrl, $headers, $params, $hasFile, $readBodyChunkCallable): array
    {
        throw new RuntimeException('No Stripe streaming fixture registered for this isolated test.');
    }
}
