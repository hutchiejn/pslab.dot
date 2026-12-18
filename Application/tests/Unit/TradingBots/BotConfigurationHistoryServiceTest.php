<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotHistory;
use App\Services\TradingBots\BotConfigurationHistoryService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotConfigurationHistoryServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_bot_changes_record_only_safe_changed_field_names_and_skip_noop_saves(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['name' => 'Before', 'leverage' => 5]);
        $service = app(BotConfigurationHistoryService::class);
        $before = $service->captureBot($bot);

        $bot->update([
            'name' => 'After api-secret-value',
            'description' => 'private account label and key material',
            'leverage' => 10,
        ]);
        $history = $service->recordBotChanges($bot, $before);

        $this->assertSame('bot_configuration_changed', $history?->name);
        $this->assertSame('Changed bot settings: name, description, leverage.', $history?->description);
        $this->assertStringNotContainsString('api-secret-value', (string) $history?->description);
        $this->assertStringNotContainsString('private account label', (string) $history?->description);

        $unchanged = $service->captureBot($bot);
        $this->assertNull($service->recordBotChanges($bot, $unchanged));
        $this->assertSame(1, BotHistory::query()->where('name', 'bot_configuration_changed')->count());
    }

    public function test_sl_tp_changes_record_one_semantic_summary(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'sl_tp_active' => false,
            'stop_loss_type' => null,
            'stop_loss_value' => null,
        ]);
        $service = app(BotConfigurationHistoryService::class);
        $before = $service->captureSlTp($bot);

        $bot->update([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2.5,
        ]);
        $history = $service->recordSlTpChanges($bot, $before);

        $this->assertSame('sl_tp_configuration_changed', $history?->name);
        $this->assertSame(
            'Changed SL/TP settings: sl_tp_active, stop_loss_type, stop_loss_value.',
            $history?->description
        );
        $this->assertSame([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2.5,
            'take_profit_type' => null,
            'take_profit_value' => null,
        ], $history?->configuration_snapshot);
    }
}
