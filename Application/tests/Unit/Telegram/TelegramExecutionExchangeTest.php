<?php

namespace Tests\Unit\Telegram;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\User;
use App\Services\Telegram\TelegramActivityMessageFormatter;
use App\Services\TradingBots\BotActivityDetailService;
use App\Services\UserTimezoneService;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TelegramExecutionExchangeTest extends TestCase
{
    private ?ConnectionResolverInterface $originalResolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalResolver = Model::getConnectionResolver();
        $database = new Capsule;
        $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $database->bootEloquent();
    }

    protected function tearDown(): void
    {
        if ($this->originalResolver) {
            Model::setConnectionResolver($this->originalResolver);
        } else {
            Model::unsetConnectionResolver();
        }

        parent::tearDown();
    }

    #[DataProvider('activities')]
    public function test_activity_uses_the_execution_exchange(string $name, string $type): void
    {
        [$bot, $target, $position] = $this->executionContext();
        $activity = new BotHistory([
            'name' => $name,
            'description' => BotHistory::descriptionWithSource(
                'Insufficient margin. {"passphrase":"fake secret"} Authorization: Bearer fake-token',
                BotHistory::SOURCE_MANUAL
            ),
        ]);
        $activity->setDateFormat('Y-m-d H:i:s')->forceFill(['created_at' => '2026-12-06 06:39:10']);
        $activity->setRelation('bot', $bot);
        $activity->setRelation('executionTarget', $type === 'position_scaled' ? null : $target);
        $activity->setRelation('position', $type === 'execution_failed' ? null : $position);

        $message = $this->formatter()->formatActivity($activity, $type);

        $this->assertStringContainsString("Exchange: Bybit Futures\nMarket type: Futures", $message);
        $this->assertStringNotContainsString('Private account', $message);
        if ($type !== 'execution_failed') {
            $this->assertStringContainsString('Leverage: 7×', $message);
        } else {
            $this->assertStringContainsString('Reason: Insufficient margin.', $message);
            $this->assertStringNotContainsString('fake secret', $message);
            $this->assertStringNotContainsString('fake-token', $message);
            $this->assertStringNotContainsString('Activity source:', $message);
        }
    }

    public static function activities(): array
    {
        return [
            'open' => ['open_success', 'position_opened'],
            'scale-in with target recorded on position' => ['scale_in_success', 'position_scaled'],
            'scale-in failure without a position' => ['scale_in_failed', 'execution_failed'],
        ];
    }

    public function test_take_profit_uses_its_position_target_with_legacy_account_fallback(): void
    {
        [, , $position] = $this->executionContext();
        $formatter = $this->formatter();

        $message = $formatter->formatFinalizedClose($position);

        $this->assertStringContainsString("Exchange: Bybit Futures\nMarket type: Futures", $message);
        $this->assertStringContainsString('Leverage: 7×', $message);
        $this->assertStringContainsString('Close reason: Take Profit', $message);

        $position->setRelation('executionTarget', null);

        $this->assertStringContainsString('Exchange: Binance Futures', $formatter->formatFinalizedClose($position));
    }

    private function executionContext(): array
    {
        $binance = new ExchangeApiKey;
        $binance->setRelation('exchange', new Exchange(['driver' => 'binance_futures', 'market_type' => 'futures']));
        $bybit = new ExchangeApiKey(['name' => 'Private account']);
        $bybit->setRelation('exchange', new Exchange(['driver' => 'bybit_futures', 'market_type' => 'futures']));

        $user = (new User)->forceFill(['timezone' => 'UTC']);
        $bot = new Bot(['name' => 'Bitcoin', 'symbol' => 'BTCUSDT', 'leverage' => 10]);
        $bot->setRelation('exchangeApiKey', $binance);
        $bot->setRelation('user', $user);

        $target = new BotExecutionTarget(['leverage' => 7]);
        $target->setRelation('exchangeApiKey', $bybit);
        $position = new BotPosition([
            'type' => 'short',
            'price_entry' => 43000,
            'price_exit' => 42000,
            'contracts' => 0.002,
            'pnl' => 2,
            'closing_data' => ['close_reason' => 'take_profit'],
        ]);
        $position->setDateFormat('Y-m-d H:i:s')->forceFill(['close_synced_at' => '2026-12-06 07:54:07']);
        $position->setRelation('bot', $bot);
        $position->setRelation('executionTarget', $target);

        return [$bot, $target, $position];
    }

    private function formatter(): TelegramActivityMessageFormatter
    {
        return new TelegramActivityMessageFormatter(new UserTimezoneService, new BotActivityDetailService);
    }
}
