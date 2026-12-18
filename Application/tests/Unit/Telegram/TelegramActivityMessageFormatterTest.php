<?php

namespace Tests\Unit\Telegram;

use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotWebhookEvent;
use App\Services\Telegram\TelegramActivityMessageFormatter;
use Tests\Concerns\UsesTelegramNotificationSchema;
use Tests\TestCase;

class TelegramActivityMessageFormatterTest extends TestCase
{
    use UsesTelegramNotificationSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTelegramNotificationSchema();
    }

    public function test_open_message_uses_safe_futures_fields_and_tradingview_source(): void
    {
        [$bot, $position] = $this->context('Bitget Futures', 'futures', 'long', 64820.5, 0.015);
        $bot->forceFill(['name' => "BTC Momentum\nBot"]);
        $activity = $this->activity($bot, $position, [
            'name' => 'open_success',
            'bot_webhook_event_id' => 9123,
            'description' => 'api_secret=never-show webhook_secret=never-show child_bot_id=88',
        ]);

        $message = app(TelegramActivityMessageFormatter::class)
            ->formatActivity($activity, 'position_opened');

        $this->assertStringStartsWith("🟢 POSITION OPENED\n", $message);
        $this->assertStringContainsString('Bot: BTC Momentum Bot', $message);
        $this->assertStringContainsString('Exchange: Bitget Futures', $message);
        $this->assertStringContainsString('Market type: Futures', $message);
        $this->assertStringContainsString('Side: LONG', $message);
        $this->assertStringContainsString('Size: 0.015 BTC', $message);
        $this->assertStringContainsString('Leverage: 10×', $message);
        $this->assertStringContainsString('Source: TradingView', $message);
        $this->assertStringNotContainsString('api_secret', $message);
        $this->assertStringNotContainsString('webhook_secret', $message);
        $this->assertStringNotContainsString('child_bot_id', $message);
        $this->assertStringNotContainsString('exchange_api_key_id', $message);
        $this->assertTrue(mb_check_encoding($message, 'UTF-8'));
        foreach (['Ã', 'Â', 'â', 'ð'] as $mojibakeMarker) {
            $this->assertStringNotContainsString($mojibakeMarker, $message);
        }
    }

    public function test_insufficient_funds_copy_skip_has_actionable_safe_notification(): void
    {
        [$bot, $position] = $this->context('KuCoin Futures', 'futures', 'long', 100, 0.25);
        $activity = $this->activity($bot, $position, [
            'name' => 'copy_scale_in_skipped_insufficient_balance',
            'description' => 'Secret api_key=never-display',
        ]);

        $message = app(TelegramActivityMessageFormatter::class)->formatActivity($activity, 'copy_skipped');

        $this->assertStringContainsString('COPY TRADING ACTION SKIPPED', $message);
        $this->assertStringContainsString('Insufficient available balance or margin', $message);
        $this->assertStringContainsString('will not replay automatically', $message);
        $this->assertStringContainsString('Exchange: KuCoin Futures', $message);
        $this->assertStringNotContainsString('never-display', $message);
    }

    public function test_spot_open_and_futures_short_are_formatted_without_private_account_labels(): void
    {
        [$spotBot, $spotPosition] = $this->context('Binance Spot', 'spot', 'long', 100, 0.25);
        $spot = app(TelegramActivityMessageFormatter::class)->formatActivity(
            $this->activity($spotBot, $spotPosition),
            'position_opened'
        );

        [$shortBot, $shortPosition] = $this->context('Bybit Futures', 'futures', 'short', 2200, 1.5);
        $short = app(TelegramActivityMessageFormatter::class)->formatActivity(
            $this->activity($shortBot, $shortPosition),
            'position_opened'
        );

        $this->assertStringContainsString('Market type: Spot', $spot);
        $this->assertStringNotContainsString('Leverage:', $spot);
        $this->assertStringNotContainsString('Private account', $spot);
        $this->assertStringContainsString('Side: SHORT', $short);
        $this->assertStringContainsString('Market type: Futures', $short);
    }

    public function test_activity_and_connection_titles_use_real_unicode_symbols(): void
    {
        [$bot, $position] = $this->context('Binance Futures', 'futures', 'long', 100, 0.25);
        $formatter = app(TelegramActivityMessageFormatter::class);
        $activity = $this->activity($bot, $position);

        $titles = [
            'tradingview_signal_failed' => '⚠️ TRADINGVIEW SIGNAL FAILED',
            'bot_paused' => '⏸️ BOT PAUSED',
            'bot_resumed' => '▶️ BOT RESUMED',
            'margin_added' => '➕ MARGIN ADDED',
            'close_sync_recovered' => '✅ CLOSE PROFIT SYNC RECOVERED',
        ];

        foreach ($titles as $type => $title) {
            $this->assertStringStartsWith($title . "\n", $formatter->formatActivity($activity, $type));
        }

        $this->assertStringStartsWith(
            "✅ TELEGRAM NOTIFICATIONS CONNECTED\n",
            $formatter->formatTest($bot->user)
        );
    }

    public function test_margin_added_includes_post_add_total_margin_and_current_profit(): void
    {
        [$bot, $position] = $this->context('Binance Futures', 'futures', 'long', 100, 0.25);
        $activity = $this->activity($bot, $position, [
            'name' => 'add_margin_success',
            'amount' => 8.95,
            'margin_after' => 17.90,
            'pnl' => 69.59,
        ]);

        $message = app(TelegramActivityMessageFormatter::class)->formatActivity($activity, 'margin_added');

        $this->assertStringContainsString(
            "Amount: 8.95 USDT\nTotal Margin: 17.90 USDT\nCurrent Profit: +69.59 USDT\nTime:",
            $message
        );
    }

    public function test_tradingview_failure_includes_the_redacted_activity_reason(): void
    {
        [$bot, $position] = $this->context('Binance Futures', 'futures', 'long', 100, 0.25);
        $activity = $this->activity($bot, $position, [
            'type' => 'alert',
            'name' => 'alert_failed',
            'description' => 'Webhook event #15 [BTCUSDT / open / buy]: Generic failure.',
        ]);
        $activity->setRelation('webhookEvent', new BotWebhookEvent([
            'status' => BotWebhookEvent::STATUS_FAILED,
            'status_message' => 'Scale-In would exceed the configured Maximum Position Margin. api_secret=never-show',
            'payload' => ['message' => 'Action: Long Entry'],
        ]));

        $message = app(TelegramActivityMessageFormatter::class)
            ->formatActivity($activity, 'tradingview_signal_failed');

        $this->assertStringContainsString('Status: Rejected or failed', $message);
        $this->assertStringContainsString(
            'Reason: Scale-In would exceed the configured Maximum Position Margin. api_secret=[redacted]',
            $message
        );
        $this->assertStringNotContainsString('never-show', $message);
    }

    public function test_scale_in_message_shows_added_margin_and_updated_position(): void
    {
        [$bot, $position] = $this->context('Binance Futures', 'futures', 'short', 19.7037, 35.526);
        $activity = $this->activity($bot, $position, [
            'name' => 'scale_in_success',
            'amount' => 20,
            'margin_after' => 70,
            'bot_webhook_event_id' => 123,
        ]);

        $message = app(TelegramActivityMessageFormatter::class)->formatActivity($activity, 'position_scaled');

        $this->assertStringStartsWith("➕ POSITION SCALED IN\n", $message);
        $this->assertStringContainsString('Side: SHORT', $message);
        $this->assertStringContainsString('Added Margin: 20.00 USDT', $message);
        $this->assertStringContainsString('Total Margin: 70.00 USDT', $message);
        $this->assertStringContainsString('Average Entry: 19.7037', $message);
        $this->assertStringContainsString('New Size: 35.526 BTC', $message);
        $this->assertStringContainsString('Source: TradingView', $message);
    }

    public function test_take_profit_long_close_has_positive_final_pnl(): void
    {
        [$bot, $position] = $this->context('Bitget Futures', 'futures', 'long', 64820.5, 0.015);
        $position->forceFill([
            'price_exit' => 66120.2,
            'pnl' => 19.49,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'closing_data' => [
                'close_reason' => 'take_profit',
                'api_key' => 'never-show',
                'response' => ['secret' => 'never-show'],
            ],
            'close_synced_at' => now(),
        ]);

        $message = app(TelegramActivityMessageFormatter::class)->formatFinalizedClose($position);

        $this->assertStringStartsWith("🟢 TAKE PROFIT EXECUTED\n", $message);
        $this->assertStringContainsString('Position: LONG', $message);
        $this->assertStringContainsString('PnL: +19.49 USDT', $message);
        $this->assertStringContainsString('Source: Tradeless', $message);
        $this->assertStringNotContainsString('api_key', $message);
        $this->assertStringNotContainsString('never-show', $message);
    }

    public function test_stop_loss_short_close_has_negative_final_pnl_and_manual_close_is_semantic(): void
    {
        [$bot, $position] = $this->context('OKX Futures', 'futures', 'short', 65213.4, 0.0038);
        $position->forceFill([
            'price_exit' => 65216.2,
            'pnl' => -0.31,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'closing_data' => ['close_reason' => 'stop_loss'],
            'close_synced_at' => now(),
        ]);
        $formatter = app(TelegramActivityMessageFormatter::class);
        $stopLoss = $formatter->formatFinalizedClose($position);

        $this->assertStringStartsWith("🔴 STOP LOSS EXECUTED\n", $stopLoss);
        $this->assertStringContainsString('Position: SHORT', $stopLoss);
        $this->assertStringContainsString('PnL: -0.31 USDT', $stopLoss);

        $position->forceFill([
            'is_manual_close' => true,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'closing_data' => [],
        ]);
        $manual = $formatter->formatFinalizedClose($position);
        $this->assertStringStartsWith("🔴 POSITION CLOSED MANUALLY\n", $manual);
        $this->assertStringContainsString('Source: Manual', $manual);

        $position->forceFill([
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION,
            'closing_data' => ['semantic_source' => BotHistory::SOURCE_SCHEDULED_ACTION],
        ]);
        $scheduled = $formatter->formatFinalizedClose($position);
        $this->assertStringContainsString('Source: Scheduled Action', $scheduled);
    }

    public function test_dynamic_fields_are_sanitized_and_message_stays_below_telegram_limit(): void
    {
        [$bot, $position] = $this->context('Binance Futures', 'futures', 'long', 1, 1);
        $bot->forceFill(['name' => str_repeat("Long bot name\n", 700)]);
        $message = app(TelegramActivityMessageFormatter::class)->formatActivity(
            $this->activity($bot, $position),
            'position_opened'
        );

        $this->assertLessThanOrEqual(4096, strlen($message));
        $this->assertStringNotContainsString("\nLong bot name", $message);
    }

    public function test_phase_d_messages_use_only_allow_listed_configuration_and_source_fields(): void
    {
        [$bot, $position] = $this->context('Bitget Futures', 'futures', 'long', 64820.5, 0.015);
        $formatter = app(TelegramActivityMessageFormatter::class);
        $configuration = $this->activity($bot, $position, [
            'name' => 'bot_configuration_changed',
            'description' => 'Changed bot settings: name, leverage, api_key, child_bot_id.',
        ]);
        $message = $formatter->formatActivity($configuration, 'configuration_changed');

        $this->assertStringContainsString('Changed: Bot name, Leverage', $message);
        $this->assertStringNotContainsString('api_key', $message);
        $this->assertStringNotContainsString('child_bot_id', $message);

        $scheduled = $this->activity($bot, $position, [
            'description' => BotHistory::descriptionWithSource(
                'Opened position successfully.',
                BotHistory::SOURCE_SCHEDULED_ACTION
            ),
        ]);
        $this->assertStringContainsString(
            'Source: Scheduled Action',
            $formatter->formatActivity($scheduled, 'position_opened')
        );

        $copy = $this->activity($bot, $position, [
            'name' => 'copy_child_open_failed',
            'description' => 'child_bot_id=44 api_key=secret private_account=secret',
        ]);
        $copyMessage = $formatter->formatActivity($copy, 'copy_failed');
        $this->assertStringNotContainsString('child_bot_id', $copyMessage);
        $this->assertStringNotContainsString('api_key', $copyMessage);
        $this->assertStringNotContainsString('private_account', $copyMessage);
    }

    private function context(
        string $exchangeName,
        string $marketType,
        string $positionType,
        float $entry,
        float $contracts
    ): array {
        $vendor = strtolower(strtok($exchangeName, ' '));
        $exchange = $this->createExchange([
            'name' => $exchangeName,
            'driver' => $vendor . '_' . $marketType,
            'vendor' => $vendor,
            'market_type' => $marketType,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(['timezone' => 'Asia/Singapore']);
        $account = $this->createExchangeApiKey($user, $exchange, ['name' => 'Private account label']);
        $bot = $this->createBot($user, $account, ['name' => 'BTC Momentum', 'leverage' => 10]);
        $bot->load('user', 'exchangeApiKey.exchange');
        $position = new BotPosition([
            'side' => $positionType === 'short' ? 'sell' : 'buy',
            'type' => $positionType,
            'price_entry' => $entry,
            'contracts' => $contracts,
            'pnl' => 0,
        ]);
        $position->setRelation('bot', $bot);

        return [$bot, $position];
    }

    private function activity($bot, BotPosition $position, array $overrides = []): BotHistory
    {
        $activity = new BotHistory(array_merge([
            'type' => 'trade',
            'name' => 'open_success',
            'description' => 'Safe description is deliberately ignored.',
            'pnl' => 0,
        ], $overrides));
        $activity->forceFill(['created_at' => now()]);
        $activity->setRelation('bot', $bot);
        $activity->setRelation('position', $position);

        return $activity;
    }
}
