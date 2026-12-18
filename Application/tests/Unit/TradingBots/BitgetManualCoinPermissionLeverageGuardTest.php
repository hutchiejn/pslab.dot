<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Bitget\BitgetManualCoinPermissionLeverageGuard as Guard;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BitgetManualCoinPermissionLeverageGuardTest extends TestCase
{
    private const PERMISSIONS = ['authorities' => ['coor', 'coow']];
    private const ACCOUNT = ['isolatedLongLever' => '10', 'isolatedShortLever' => '10'];

    public function test_matching_permission_and_both_leverages_pass(): void
    {
        Guard::assertCertified(self::PERMISSIONS, self::ACCOUNT, '10');
        self::assertSame([
            'futures_order_permission' => 'PRESENT',
            'isolated_long_leverage' => 'MATCH',
            'isolated_short_leverage' => 'MATCH',
        ], Guard::diagnose(self::PERMISSIONS, self::ACCOUNT, '10'));
    }

    public function test_integer_api_values_are_still_accepted_when_their_string_form_matches(): void
    {
        Guard::assertCertified(['authorities' => ['coow']], ['isolatedLongLever' => 10, 'isolatedShortLever' => 10], '10');
        $this->addToAssertionCount(1);
    }

    public function test_boolean_leverage_cannot_certify_as_one(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('isolatedLongLever invalid');
        Guard::assertCertified(self::PERMISSIONS, ['isolatedLongLever' => true, 'isolatedShortLever' => '1'], '1');
    }

    public static function failingCases(): iterable
    {
        yield 'no trading permission' => [['authorities' => ['coor']], self::ACCOUNT, 'futures order authority coow', 'MISSING', 'MATCH', 'MATCH'];
        yield 'no authority list' => [[], self::ACCOUNT, 'futures order authority coow', 'UNVERIFIED', 'MATCH', 'MATCH'];
        yield 'invalid authority format' => [['authorities' => 'coow'], self::ACCOUNT, 'futures order authority coow', 'UNVERIFIED', 'MATCH', 'MATCH'];
        yield 'missing long leverage' => [self::PERMISSIONS, ['isolatedShortLever' => '10'], 'isolatedLongLever missing', 'PRESENT', 'MISSING', 'MATCH'];
        yield 'missing short leverage' => [self::PERMISSIONS, ['isolatedLongLever' => '10'], 'isolatedShortLever missing', 'PRESENT', 'MATCH', 'MISSING'];
        yield 'null long leverage' => [self::PERMISSIONS, ['isolatedLongLever' => null, 'isolatedShortLever' => '10'], 'isolatedLongLever missing', 'PRESENT', 'MISSING', 'MATCH'];
        yield 'bad long leverage type' => [self::PERMISSIONS, ['isolatedLongLever' => ['secret'], 'isolatedShortLever' => '10'], 'isolatedLongLever invalid', 'PRESENT', 'INVALID', 'MATCH'];
        yield 'different long leverage' => [self::PERMISSIONS, ['isolatedLongLever' => '8', 'isolatedShortLever' => '10'], 'isolatedLongLever mismatch', 'PRESENT', 'MISMATCH', 'MATCH'];
        yield 'different short leverage' => [self::PERMISSIONS, ['isolatedLongLever' => '10', 'isolatedShortLever' => '8'], 'isolatedShortLever mismatch', 'PRESENT', 'MATCH', 'MISMATCH'];
        yield 'equivalent long numeric format stays blocked' => [self::PERMISSIONS, ['isolatedLongLever' => '10.0', 'isolatedShortLever' => '10'], 'isolatedLongLever numeric-format mismatch', 'PRESENT', 'NUMERIC_FORMAT_ONLY', 'MATCH'];
        yield 'equivalent short numeric format stays blocked' => [self::PERMISSIONS, ['isolatedLongLever' => '10', 'isolatedShortLever' => '010'], 'isolatedShortLever numeric-format mismatch', 'PRESENT', 'MATCH', 'NUMERIC_FORMAT_ONLY'];
    }

    #[DataProvider('failingCases')]
    public function test_every_missing_or_mismatched_evidence_fails_closed(
        array $permissions, array $configuration, string $message,
        string $permissionState, string $longState, string $shortState
    ): void {
        self::assertSame([
            'futures_order_permission' => $permissionState,
            'isolated_long_leverage' => $longState,
            'isolated_short_leverage' => $shortState,
        ], Guard::diagnose($permissions, $configuration, '10'));
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage($message);
        Guard::assertCertified($permissions, $configuration, '10');
    }

    public function test_received_sensitive_values_are_not_exposed_in_errors_or_diagnostics(): void
    {
        $configuration = ['isolatedLongLever' => 'SENSITIVE_UNEXPECTED_RESPONSE', 'isolatedShortLever' => '10'];
        self::assertSame('MISMATCH', Guard::diagnose(self::PERMISSIONS, $configuration, '10')['isolated_long_leverage']);
        try {
            Guard::assertCertified(self::PERMISSIONS, $configuration, '10');
            self::fail('Unsafe leverage evidence should never be accepted.');
        } catch (DomainException $e) {
            self::assertStringContainsString('isolatedLongLever mismatch', $e->getMessage());
            self::assertStringNotContainsString('SENSITIVE_UNEXPECTED_RESPONSE', $e->getMessage());
        }
    }

    public function test_unrelated_extra_response_fields_do_not_change_certification(): void
    {
        Guard::assertCertified(self::PERMISSIONS + ['secret' => 'redacted'], self::ACCOUNT + ['accountId' => 'redacted'], '10');
        $this->addToAssertionCount(1);
    }
}
