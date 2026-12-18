<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\SlTpDemoAcceptanceOptions;
use DomainException;
use PHPUnit\Framework\TestCase;

final class SlTpDemoAcceptanceOptionsTest extends TestCase
{
    public function test_preflight_has_no_execution_parameters(): void
    {
        self::assertSame(['stage' => 'preflight'], SlTpDemoAcceptanceOptions::parse(['--stage=preflight']));
    }

    public function test_observe_is_read_only_and_position_bound(): void
    {
        self::assertSame([
            'stage' => 'observe', 'reason' => 'stop_loss', 'positions' => [9 => 93, 10 => 94],
        ], SlTpDemoAcceptanceOptions::parse([
            '--stage=observe', '--reason=stop_loss', '--positions=9:93,10:94',
        ]));
    }

    public function test_monitor_requires_exact_reason_specific_authority(): void
    {
        $options = SlTpDemoAcceptanceOptions::parse([
            '--stage=monitor', '--reason=take_profit', '--positions=9:193,10:194',
            '--approve=DEMO_TAKE_PROFIT_BOT7', '--duration-seconds=300', '--interval-seconds=30',
            '--confirm-orders-clear=YES_BOTH_EXCHANGES', '--confirm-workers-stopped=YES_LOCAL_AND_REMOTE',
        ]);
        self::assertSame('monitor', $options['stage']);
        self::assertSame([9 => 193, 10 => 194], $options['positions']);
        self::assertSame(300, $options['duration_seconds']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unsafeOptions')]
    public function test_unsafe_or_unapproved_options_fail_closed(array $arguments): void
    {
        $this->expectException(DomainException::class);
        SlTpDemoAcceptanceOptions::parse($arguments);
    }

    public static function unsafeOptions(): array
    {
        $valid = [
            '--stage=monitor', '--reason=stop_loss', '--positions=9:93,10:94',
            '--approve=DEMO_STOP_LOSS_BOT7', '--duration-seconds=300', '--interval-seconds=30',
            '--confirm-orders-clear=YES_BOTH_EXCHANGES', '--confirm-workers-stopped=YES_LOCAL_AND_REMOTE',
        ];
        return [
            'missing stage' => [[]],
            'unsupported stage' => [['--stage=execute']],
            'preflight cannot carry approval' => [['--stage=preflight', '--approve=DEMO_STOP_LOSS_BOT7']],
            'observation cannot authorize a trade' => [[
                '--stage=observe','--reason=stop_loss','--positions=9:93,10:94','--approve=DEMO_STOP_LOSS_BOT7',
            ]],
            'missing approval' => [[
                '--stage=monitor','--reason=stop_loss','--positions=9:93,10:94','--duration-seconds=300','--interval-seconds=30',
                '--confirm-orders-clear=YES_BOTH_EXCHANGES','--confirm-workers-stopped=YES_LOCAL_AND_REMOTE',
            ]],
            'wrong approval' => [[
                '--stage=monitor','--reason=stop_loss','--positions=9:93,10:94','--approve=DEMO_TAKE_PROFIT_BOT7','--duration-seconds=300','--interval-seconds=30',
                '--confirm-orders-clear=YES_BOTH_EXCHANGES','--confirm-workers-stopped=YES_LOCAL_AND_REMOTE',
            ]],
            'live scope' => [array_replace($valid, [2 => '--positions=9:93,11:94'])],
            'duplicate position' => [array_replace($valid, [2 => '--positions=9:93,10:93'])],
            'zero position' => [array_replace($valid, [2 => '--positions=9:0,10:94'])],
            'excessive duration' => [array_replace($valid, [4 => '--duration-seconds=3600'])],
            'fast polling' => [array_replace($valid, [5 => '--interval-seconds=1'])],
            'missing operator confirmation' => [array_slice($valid, 0, 6)],
            'wrong operator confirmation' => [array_replace($valid, [6 => '--confirm-orders-clear=NO'])],
            'unknown option' => [array_merge($valid, ['--mode=live'])],
            'duplicate option' => [array_merge($valid, ['--stage=monitor'])],
        ];
    }
}
