<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Bybit\BybitPositionInventory;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BybitPositionInventoryTest extends TestCase
{
    private function row(int $index = 0, string $size = '0'): array
    {
        return ['symbol' => 'ETHUSDT', 'positionIdx' => $index, 'side' => $index === 2 ? 'Sell' : 'Buy',
            'size' => $size, 'avgPrice' => '2000', 'leverage' => '5', 'positionStatus' => 'Normal'];
    }

    private function page(array $rows, mixed $cursor = ''): array
    {
        return ['category' => 'linear', 'list' => $rows, 'nextPageCursor' => $cursor];
    }

    public function test_repeated_flat_boundary_row_is_verified_once_after_terminal_page(): void
    {
        $row = $this->row();
        $second = $row + ['markPrice' => '2100'];
        $calls = [];
        $result = BybitPositionInventory::collect('ETHUSDT', $this->page([$row], 'next'), function ($cursor) use (&$calls, $second) {
            $calls[] = $cursor;
            return $this->page([$second]);
        });
        $this->assertSame(['next'], $calls);
        $this->assertSame([$row], $result['list']);
        $this->assertSame('', $result['nextPageCursor']);
    }

    public function test_all_hedge_legs_are_retained_including_an_open_leg_on_a_later_page(): void
    {
        $long = $this->row(1);
        $short = $this->row(2, '0.025');
        $result = BybitPositionInventory::collect('ETHUSDT', $this->page([$long], 'next'), fn () => $this->page([$short]));
        $this->assertSame([$long, $short], $result['list']);
    }

    public function test_terminal_flat_placeholder_keeps_the_verified_settings_instead_of_its_default_leverage(): void
    {
        $actual = array_replace($this->row(), ['side' => '', 'avgPrice' => '0', 'leverage' => '2']);
        $placeholder = array_replace($actual, ['avgPrice' => '', 'positionStatus' => '', 'leverage' => '10']);
        $result = BybitPositionInventory::collect('ETHUSDT', $this->page([$actual], 'next'), fn () => $this->page([$placeholder]));
        $this->assertSame([$actual], $result['list']);
    }

    public function test_empty_placeholder_cannot_hide_a_previous_nonzero_position_even_below_float_precision(): void
    {
        $actual = $this->row(0, '1e-9999') + ['createdTime' => '1792485118346', 'updatedTime' => '1795149412922'];
        $placeholder = array_replace($this->row(), ['size' => '0', 'side' => '', 'avgPrice' => '', 'positionStatus' => '',
            'createdTime' => '', 'updatedTime' => '', 'isReduceOnly' => false]);
        $this->expectException(DomainException::class);
        BybitPositionInventory::collect('ETHUSDT', $this->page([$actual], 'next'), fn () => $this->page([$placeholder]));
    }

    public function test_terminal_uninitialised_placeholder_preserves_the_recorded_open_position(): void
    {
        $actual = array_replace($this->row(0, '0.04'), [
            'avgPrice' => '1720.04', 'leverage' => '2', 'tradeMode' => 0, 'isReduceOnly' => false,
            'createdTime' => '1792485118346', 'updatedTime' => '1795149412922',
        ]);
        $placeholder = array_replace($actual, [
            'size' => '0', 'side' => '', 'avgPrice' => '', 'positionStatus' => '', 'leverage' => '10',
            'createdTime' => '', 'updatedTime' => '',
        ]);
        $result = BybitPositionInventory::collect('ETHUSDT', $this->page([$actual], 'next'), fn () => $this->page([$placeholder]));
        $this->assertSame([$actual], $result['list']);
        $this->assertSame('', $result['nextPageCursor']);
    }

    #[DataProvider('changedOpenPositions')]
    public function test_open_position_changes_and_incomplete_placeholders_still_fail_closed(array $changes, string $cursor = ''): void
    {
        $actual = array_replace($this->row(0, '0.04'), [
            'createdTime' => '1792485118346', 'updatedTime' => '1795149412922', 'isReduceOnly' => false,
        ]);
        $this->expectException(DomainException::class);
        BybitPositionInventory::collect('ETHUSDT', $this->page([$actual], 'next'), fn () => $this->page([array_replace($actual, $changes)], $cursor));
    }

    public static function changedOpenPositions(): array
    {
        $empty = ['size' => '0', 'side' => '', 'avgPrice' => '', 'positionStatus' => '', 'leverage' => '10'];
        return [
            'closed position retains real timestamps' => [$empty],
            'missing creation timestamp' => [$empty + ['createdTime' => null, 'updatedTime' => '']],
            'missing update timestamp' => [$empty + ['createdTime' => '', 'updatedTime' => null]],
            'placeholder is not terminal' => [$empty + ['createdTime' => '', 'updatedTime' => ''], 'another'],
            'placeholder has a reduce-only restriction' => [$empty + ['createdTime' => '', 'updatedTime' => '', 'isReduceOnly' => true]],
            'quantity changed' => [['size' => '0.05']],
            'direction changed' => [['side' => 'Sell']],
            'entry changed' => [['avgPrice' => '2010']],
            'leverage changed' => [['leverage' => '10']],
            'reduce only changed' => [['isReduceOnly' => true]],
        ];
    }

    public function test_changed_real_leverage_is_not_treated_as_an_empty_placeholder(): void
    {
        $actual = $this->row();
        $changed = array_replace($actual, ['leverage' => '10']);
        $this->expectException(DomainException::class);
        BybitPositionInventory::collect('ETHUSDT', $this->page([$actual], 'next'), fn () => $this->page([$changed]));
    }

    public function test_conflicting_duplicate_exposure_is_not_silently_replaced_by_a_later_flat_row(): void
    {
        $this->expectException(DomainException::class);
        BybitPositionInventory::collect('ETHUSDT', $this->page([$this->row(0, '0.025')], 'next'), fn () => $this->page([$this->row()]));
    }

    public function test_repeated_cursor_is_rejected_instead_of_looping_or_certifying_flatness(): void
    {
        $this->expectException(DomainException::class);
        BybitPositionInventory::collect('ETHUSDT', $this->page([$this->row()], 'next'), fn () => $this->page([$this->row()], 'next'));
    }

    public function test_page_limit_stops_after_ten_reads(): void
    {
        $calls = 0;
        try {
            BybitPositionInventory::collect('ETHUSDT', $this->page([$this->row()], 'page-1'), function () use (&$calls) {
                return $this->page([$this->row()], 'page-' . (++$calls + 1));
            });
            $this->fail('Unterminated inventory was accepted.');
        } catch (DomainException $e) {
            $this->assertSame(9, $calls);
            $this->assertStringContainsString('page limit', $e->getMessage());
        }
    }

    #[DataProvider('invalidPages')]
    public function test_invalid_continuation_pages_fail_closed(array $invalid): void
    {
        $this->expectException(DomainException::class);
        BybitPositionInventory::collect('ETHUSDT', $this->page([$this->row()], 'next'), fn () => $invalid);
    }

    public static function invalidPages(): array
    {
        $valid = ['category' => 'linear', 'nextPageCursor' => '', 'list' => []];
        return [
            'missing cursor' => [['category' => 'linear', 'list' => []]],
            'null cursor' => [array_replace($valid, ['nextPageCursor' => null])],
            'wrong category' => [array_replace($valid, ['category' => 'inverse'])],
            'missing list' => [['category' => 'linear', 'nextPageCursor' => '']],
            'associative list' => [array_replace($valid, ['list' => ['row' => []]])],
            'wrong symbol' => [array_replace($valid, ['list' => [['symbol' => 'BTCUSDT', 'positionIdx' => 0, 'side' => 'Buy', 'size' => '0']]])],
            'missing quantity' => [array_replace($valid, ['list' => [['symbol' => 'ETHUSDT', 'positionIdx' => 0, 'side' => 'Buy']]])],
            'invalid index' => [array_replace($valid, ['list' => [['symbol' => 'ETHUSDT', 'positionIdx' => 3, 'side' => 'Buy', 'size' => '0']]])],
            'floating quantity' => [array_replace($valid, ['list' => [['symbol' => 'ETHUSDT', 'positionIdx' => 0, 'side' => '', 'size' => 0.0]]])],
        ];
    }
}
