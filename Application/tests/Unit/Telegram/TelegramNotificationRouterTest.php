<?php

namespace Tests\Unit\Telegram;

use App\Jobs\SendTelegramNotification;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Services\Telegram\TelegramNotificationRouter;
use App\Services\Telegram\TelegramNotificationPreferences;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesTelegramNotificationSchema;
use Tests\TestCase;

class TelegramNotificationRouterTest extends TestCase
{
    use UsesTelegramNotificationSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTelegramNotificationSchema();
        Queue::fake();
    }

    public function test_explicit_allow_list_maps_phase_b_activity_names(): void
    {
        $router = app(TelegramNotificationRouter::class);
        $expected = [
            'open_success' => 'position_opened',
            'reversal_open_success' => 'position_opened',
            'scale_in_success' => 'position_scaled',
            'scale_in_protection_degraded' => 'execution_failed',
            'alert_failed' => 'tradingview_signal_failed',
            'alert_ignored' => 'tradingview_signal_ignored',
            'bot_paused' => 'bot_paused',
            'bot_resumed' => 'bot_resumed',
            'add_margin_success' => 'margin_added',
            'open_failed' => 'execution_failed',
            'close_failed' => 'execution_failed',
            'manual_close_failed' => 'execution_failed',
            'close_profit_sync_failed' => 'close_sync_failed',
            'close_profit_sync_recovered' => 'close_sync_recovered',
            'copy_open_failed' => 'copy_failed',
            'copy_close_error' => 'copy_failed',
            'copy_add_margin_failed' => 'copy_failed',
            'copy_scale_in_failed' => 'copy_failed',
            'copy_open_skipped_insufficient_balance' => 'copy_skipped',
            'copy_scale_in_skipped_missed_entry' => 'copy_skipped',
            'copy_child_open_skipped_insufficient_balance' => 'copy_skipped',
        ];

        foreach ($expected as $name => $type) {
            $this->assertSame($type, $router->notificationTypeForActivityName($name), $name);
        }
    }

    public function test_successful_alert_and_provisional_close_rows_are_suppressed(): void
    {
        $router = app(TelegramNotificationRouter::class);

        foreach (['alert_success', 'alert_pending', 'alert_processing', 'close_success', 'manual_close_success'] as $name) {
            $this->assertNull($router->notificationTypeForActivityName($name), $name);
        }
    }

    public function test_phase_c_d_activity_names_have_explicit_categories_and_duplicate_sources_are_suppressed(): void
    {
        $router = app(TelegramNotificationRouter::class);
        $expected = [
            'scheduled_open_cancelled' => 'scheduled_action_cancelled',
            'scheduled_close_failed' => 'scheduled_action_failed',
            'scheduled_open_skipped' => 'scheduled_action_skipped',
            'bot_configuration_changed' => 'configuration_changed',
            'sl_tp_configuration_changed' => 'configuration_changed',
            'bot_activation_failed' => 'activation_failed',
            'activation_sync_awaiting_flat' => 'reconciliation_warning',
            'position_reconciliation_warning' => 'reconciliation_warning',
            'copy_started' => 'copy_status',
            'copy_paused' => 'copy_status',
            'copy_child_open_failed' => 'copy_failed',
            'copy_close_ignored' => 'copy_skipped',
        ];

        foreach ($expected as $name => $type) {
            $this->assertSame($type, $router->notificationTypeForActivityName($name), $name);
        }

        $this->assertNull($router->notificationTypeForActivityName('scheduled_open_triggered'));

        foreach ([
            BotHistory::SOURCE_TRADINGVIEW,
            BotHistory::SOURCE_SCHEDULED_ACTION,
            BotHistory::SOURCE_COPY_TRADING,
        ] as $source) {
            $activity = new BotHistory([
                'name' => 'open_failed',
                'description' => BotHistory::descriptionWithSource('Order failed.', $source),
            ]);
            $this->assertNull($router->notificationTypeForActivity($activity), $source);
        }
    }

    public function test_each_category_and_final_close_category_can_suppress_only_its_delivery(): void
    {
        [$bot, $position] = $this->botAndPosition();
        $connection = $this->connectTelegramUser((int) $bot->user_id);
        $router = app(TelegramNotificationRouter::class);
        $activities = [
            TelegramNotificationPreferences::POSITION_OPENED => 'open_success',
            TelegramNotificationPreferences::TRADINGVIEW_SIGNALS => 'alert_failed',
            TelegramNotificationPreferences::BOT_STATUS => 'bot_paused',
            TelegramNotificationPreferences::MARGIN_ADDED => 'add_margin_success',
            TelegramNotificationPreferences::EXECUTION_FAILURES => 'manual_close_failed',
            TelegramNotificationPreferences::SCHEDULED_ACTIONS => 'scheduled_open_failed',
            TelegramNotificationPreferences::CONFIGURATION_CHANGES => 'bot_configuration_changed',
            TelegramNotificationPreferences::COPY_TRADING => 'copy_started',
        ];

        foreach ($activities as $category => $name) {
            Queue::fake();
            $connection->update(['preferences' => [$category => false]]);
            $activity = BotHistory::withoutEvents(fn () => BotHistory::query()->create([
                'bot_id' => $bot->id,
                'bot_position_id' => $position->id,
                'type' => 'status',
                'name' => $name,
                'description' => 'Safe semantic activity.',
                'pnl' => 0,
            ]));

            $this->assertFalse($router->routeActivity($activity->id), $category);
            Queue::assertNothingPushed();
        }

        foreach ([
            TelegramNotificationPreferences::POSITION_CLOSED => [],
            TelegramNotificationPreferences::STOP_LOSS_TAKE_PROFIT => ['close_reason' => 'stop_loss'],
        ] as $category => $closingData) {
            Queue::fake();
            $connection->update(['preferences' => [$category => false]]);
            $position->update(['closing_data' => $closingData]);
            $this->assertFalse($router->routeFinalizedClose($position->id), $category);
            Queue::assertNothingPushed();
        }

        Queue::fake();
        $connection->update(['preferences' => null]);
        $activity = BotHistory::withoutEvents(fn () => BotHistory::query()->create([
            'bot_id' => $bot->id,
            'type' => 'status',
            'name' => 'bot_resumed',
            'description' => 'Resumed.',
            'pnl' => 0,
        ]));
        $this->assertTrue($router->routeActivity($activity->id));
        Queue::assertPushed(SendTelegramNotification::class, 1);
    }

    public function test_bot_history_created_event_routes_one_stable_activity_identifier(): void
    {
        [$bot, $position] = $this->botAndPosition();
        $this->connectTelegramUser((int) $bot->user_id);

        $activity = BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'open_success',
            'description' => 'Opened position. api-secret-must-not-be-serialized',
            'pnl' => 0,
        ]);

        Queue::assertPushedOn('default', SendTelegramNotification::class, function ($job) use ($activity) {
            return $job->connection === 'database'
                && $job->kind === SendTelegramNotification::KIND_ACTIVITY
                && $job->recordId === $activity->id;
        });
    }

    public function test_disabled_inactive_and_notifications_disabled_connections_are_suppressed(): void
    {
        [$bot] = $this->botAndPosition();
        $connection = $this->connectTelegramUser((int) $bot->user_id);
        $activity = BotHistory::withoutEvents(fn () => BotHistory::query()->create([
            'bot_id' => $bot->id,
            'type' => 'status',
            'name' => 'bot_paused',
            'description' => 'Paused.',
            'pnl' => 0,
        ]));
        $router = app(TelegramNotificationRouter::class);

        Config::set('services.telegram.enabled', false);
        $this->assertFalse($router->routeActivity($activity->id));

        Config::set('services.telegram.enabled', true);
        $connection->update(['is_active' => false]);
        $this->assertFalse($router->routeActivity($activity->id));

        $connection->update(['is_active' => true, 'notifications_enabled' => false]);
        $this->assertFalse($router->routeActivity($activity->id));

        Queue::assertNothingPushed();
    }

    private function botAndPosition(): array
    {
        $exchange = $this->createExchange([
            'name' => 'Bitget Futures',
            'driver' => 'bitget_futures',
            'vendor' => 'bitget',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(['timezone' => 'Asia/Singapore']);
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 64820.5,
            'contracts' => 0.015,
            'pnl' => 0,
        ]);

        return [$bot, $position];
    }
}
