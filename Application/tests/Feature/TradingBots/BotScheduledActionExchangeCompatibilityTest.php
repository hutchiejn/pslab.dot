<?php

namespace Tests\Feature\TradingBots;

use App\Models\Exchange;
use App\Services\Exchanges\ExchangeRegistry;
use App\Services\TradingBots\BotScheduledActionExchangeCompatibilityService;
use Tests\TestCase;

class BotScheduledActionExchangeCompatibilityTest extends TestCase
{
    private const PHASE_MARKER = 'SCHEDULED_ACTION_PHASE5_V2';

    public function test_registered_exchange_set_matches_the_phase_five_release_baseline(): void
    {
        $registry = app(ExchangeRegistry::class);

        $expected = BotScheduledActionExchangeCompatibilityService::REQUIRED_DRIVER_KEYS;
        $actual = $registry->keys();

        sort($expected);
        sort($actual);

        $this->assertSame(
            $expected,
            $actual,
            'The registered exchange-driver set changed. Re-run Scheduled Actions compatibility review before release.'
        );
    }

    public function test_every_registered_driver_supports_the_common_scheduled_action_contract(): void
    {
        $compatibility = app(BotScheduledActionExchangeCompatibilityService::class);
        $matrix = $compatibility->matrix();

        $this->assertCount(10, $matrix);
        $this->assertTrue($compatibility->allExchangesSupported());

        foreach ($matrix as $row) {
            $driver = (string) $row['driver'];

            $this->assertTrue($row['registered'], "{$driver} is not registered.");
            $this->assertTrue($row['supports_price'], "{$driver} cannot read latest price.");
            $this->assertTrue($row['supports_position'], "{$driver} cannot read position state.");
            $this->assertTrue($row['supports_market_order'], "{$driver} cannot place market orders.");
            $this->assertTrue($row['scheduled_open_long'], "{$driver} cannot execute scheduled long opens.");
            $this->assertTrue($row['scheduled_close'], "{$driver} cannot execute scheduled closes.");
            $this->assertTrue($row['copy_child'], "{$driver} cannot reuse the copy-child execution path.");
            $this->assertTrue($row['supported'], "{$driver} is not Scheduled Actions ready.");

            if ($row['market'] === Exchange::MARKET_TYPE_SPOT) {
                $this->assertSame(
                    'blocked_by_policy',
                    $row['scheduled_open_short'],
                    "{$driver} must reject scheduled short opens by Spot policy."
                );
            } else {
                $this->assertSame(
                    'supported',
                    $row['scheduled_open_short'],
                    "{$driver} Futures must support scheduled short opens."
                );
            }
        }
    }
}