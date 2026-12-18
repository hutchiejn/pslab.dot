<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Bitget\BitgetManualCoinAccountModeGuard as Guard;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BitgetManualCoinAccountModeGuardTest extends TestCase
{
    private const VALID_CONFIGURATION = [
        'marginCoin' => 'USDT',
        'marginMode' => 'isolated',
        'posMode' => 'one_way_mode',
        'assetMode' => 'single',
    ];

    public function test_it_accepts_only_a_complete_classic_account_mode(): void
    {
        Guard::assertCertified(self::VALID_CONFIGURATION);
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string, string}> */
    public static function requiredFields(): iterable
    {
        yield 'margin currency' => ['marginCoin', 'USDT'];
        yield 'margin mode' => ['marginMode', 'isolated'];
        yield 'position mode' => ['posMode', 'one_way_mode'];
        yield 'asset mode' => ['assetMode', 'single'];
    }

    #[DataProvider('requiredFields')]
    public function test_it_reports_a_missing_required_field_without_relaxing_certification(string $field, string $required): void
    {
        $configuration = self::VALID_CONFIGURATION;
        unset($configuration[$field]);

        try {
            Guard::assertCertified($configuration);
            self::fail('A missing required field must block certification.');
        } catch (DomainException $exception) {
            self::assertStringContainsString($field.' missing', $exception->getMessage());
            self::assertStringContainsString('requires '.$required, $exception->getMessage());
        }
    }

    #[DataProvider('requiredFields')]
    public function test_it_reports_a_mismatch_without_echoing_received_values(string $field, string $required): void
    {
        $configuration = self::VALID_CONFIGURATION;
        $configuration[$field] = 'SENSITIVE_UNEXPECTED_ACCOUNT_VALUE';

        try {
            Guard::assertCertified($configuration);
            self::fail('A mismatched required field must block certification.');
        } catch (DomainException $exception) {
            self::assertStringContainsString($field.' mismatch', $exception->getMessage());
            self::assertStringContainsString('requires '.$required, $exception->getMessage());
            self::assertStringNotContainsString('SENSITIVE_UNEXPECTED_ACCOUNT_VALUE', $exception->getMessage());
        }
    }

    public function test_null_is_treated_as_missing_and_blocks_certification(): void
    {
        $configuration = self::VALID_CONFIGURATION;
        $configuration['assetMode'] = null;
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('assetMode missing');
        Guard::assertCertified($configuration);
    }

    public function test_an_extra_response_field_does_not_weaken_the_four_requirements(): void
    {
        Guard::assertCertified(self::VALID_CONFIGURATION + ['unexpected' => 'some value']);
        $this->addToAssertionCount(1);
    }
}
