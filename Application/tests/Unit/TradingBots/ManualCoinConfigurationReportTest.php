<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Support\ManualCoinConfigurationReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ManualCoinConfigurationReportTest extends TestCase
{
    #[DataProvider('evidence')]
    public function test_status_requires_complete_exact_evidence(array $leverage, string $expected, ?string $position, string $status): void
    {
        $report = ManualCoinConfigurationReport::make('Isolated', $position, $leverage, $expected, ['Futures permission' => true]);
        self::assertSame($status, $report['status']);
        self::assertStringNotContainsString('unexpected-value', json_encode($report, JSON_THROW_ON_ERROR));
    }

    public static function evidence(): array
    {
        return [
            'exact' => [['long' => '4', 'short' => '4'], '4', 'One-way', 'Match'],
            'long mismatch' => [['long' => '5', 'short' => '4'], '4', 'One-way', 'Mismatch'],
            'short mismatch' => [['long' => '4', 'short' => '5'], '4', 'One-way', 'Mismatch'],
            'missing leverage' => [['long' => '4', 'short' => null], '4', 'One-way', 'Unverified'],
            'malformed leverage' => [['shared' => 'unexpected-value'], '4', 'Net', 'Unverified'],
            'boolean leverage' => [['shared' => true], '1', 'One-way', 'Unverified'],
            'format mismatch' => [['shared' => '4.0'], '4', 'Net', 'Mismatch'],
            'unverified mode' => [['shared' => 4], '4', null, 'Unverified'],
            'incompatible mode' => [['shared' => 4], '4', 'Hedge', 'Mismatch'],
        ];
    }
}
