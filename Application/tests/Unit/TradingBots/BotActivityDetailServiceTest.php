<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\BotWebhookEvent;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\TradingBots\BotActivityDetailService;
use Carbon\Carbon;
use Tests\TestCase;

class BotActivityDetailServiceTest extends TestCase
{

    public function test_open_log_uses_immutable_fill_margin_not_the_bots_later_leverage(): void
    {
        $bot = new Bot(['leverage' => 20]);
        $position = new BotPosition(['opening_data' => [
            'data' => ['executedQty' => '609', 'avgPrice' => '0.02462'],
            \App\Services\TradingBots\BotOrderSizingSnapshotService::KEY => [
                'requested_initial_margin' => 15,
                'executed_initial_margin_estimate' => 1.50,
                'leverage' => 10,
            ],
        ]]);
        $activity = new BotHistory(['name' => 'open_success', 'type' => 'trade', 'amount' => 15]);
        $activity->setRelation('bot', $bot);
        $activity->setRelation('position', $position);
        $result = (new BotActivityDetailService())->resultFor($activity);
        $this->assertSame('Opened', $result['label']);
        $this->assertSame([
            'Requested margin' => '15.00 USDT',
            'Executed notional' => '14.99 USDT',
            'Estimated entry margin' => '1.50 USDT',
        ], $result['amounts']);
    }

    public function test_native_protection_synchronization_is_presented_as_success(): void
    {
        $activity = new BotHistory([
            'type' => 'status',
            'name' => 'sl_tp_native_protection_synchronized',
            'description' => 'Native Stop Loss protection synchronized successfully. Exchange response: HTTP 200.',
        ]);

        $result = (new BotActivityDetailService())->resultFor($activity);

        $this->assertSame('Synchronized', $result['label']);
        $this->assertSame('text-success', $result['tone']);
        $this->assertSame('text-success', $result['event_tone']);

        // PHASE8_SYNC_DETAIL_EXPLANATION_V1
        $details = (new BotActivityDetailService())->detailsFor($activity);

        $this->assertSame(
            'SL/TP Protection Synchronization',
            $details['title']
        );

        $this->assertSame(
            'Native Stop Loss protection synchronized successfully. Exchange response: HTTP 200.',
            $details['message']
        );

        $this->assertNull($details['technical_data']);
        $this->assertTrue($details['has_details']);
    }

    public function test_webhook_payload_details_redact_accidental_secret_fields(): void
    {
        $event = new BotWebhookEvent([
            'payload' => [
                'symbol' => 'BTCUSDT',
                'api_key' => 'leaked-key',
                'api_secret' => 'leaked-secret',
                'message' => 'Action: Long Entry',
            ],
            'status' => BotWebhookEvent::STATUS_FAILED,
            'status_message' => 'Failed with signature=abc123',
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'symbol' => 'BTCUSDT',
            'ip_address' => '127.0.0.1',
        ]);
        $history = new BotHistory([
            'name' => 'alert_failed',
            'description' => 'Webhook failed: api_secret=leaked-secret',
        ]);
        $history->setRelation('webhookEvent', $event);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('[redacted]', $details['technical_data']['api_key']);
        $this->assertSame('[redacted]', $details['technical_data']['api_secret']);
        $this->assertStringNotContainsString('leaked-secret', json_encode($details));
        $this->assertStringNotContainsString('abc123', json_encode($details));
    }

    public function test_failed_webhook_details_prefer_exchange_error_over_payload_action_message(): void
    {
        $exchangeError = 'Unable to set leverage. Bybit 10032: Demo trading are not supported. (HTTP 200)';
        $event = new BotWebhookEvent([
            'payload' => [
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
            ],
            'status' => BotWebhookEvent::STATUS_FAILED,
            'status_message' => $exchangeError,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'symbol' => 'BTCUSDT',
        ]);
        $history = new BotHistory([
            'name' => 'alert_failed',
            'description' => "Webhook event #11 [BTCUSDT / open / buy]: {$exchangeError}",
        ]);
        $history->setRelation('webhookEvent', $event);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame($exchangeError, $details['message']);
        $this->assertSame('Action: Long Entry', $details['technical_data']['message']);
    }

    public function test_failed_tradingview_alert_with_linked_position_prefers_redacted_webhook_reason(): void
    {
        $history = new BotHistory([
            'type' => 'alert',
            'name' => 'alert_failed',
            'description' => 'Webhook event #15 [BTCUSDT / open / buy]: Generic failure.',
        ]);
        $history->setRelation('position', new BotPosition([
            'opening_data' => ['message' => 'Generic failure.'],
        ]));
        $history->setRelation('webhookEvent', new BotWebhookEvent([
            'status' => BotWebhookEvent::STATUS_FAILED,
            'status_message' => 'Scale-In would exceed the configured Maximum Position Margin. api_secret=never-show',
            'payload' => ['message' => 'Action: Long Entry'],
            'symbol' => 'BTCUSDT',
            'action' => 'open',
            'side' => 'buy',
        ]));

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('Webhook Signal Payload', $details['title']);
        $this->assertSame(
            'Scale-In would exceed the configured Maximum Position Margin. api_secret=[redacted]',
            $details['message']
        );
        $this->assertSame('Action: Long Entry', $details['technical_data']['message']);
        $this->assertStringNotContainsString('never-show', json_encode($details));
    }

    public function test_exchange_response_details_redact_sensitive_request_data(): void
    {
        $position = new BotPosition([
            'opening_data' => [
                'status' => 'failed',
                'message' => 'Exchange rejected request signature=abc123',
                'request' => [
                    'symbol' => 'BTCUSDT',
                    'secret' => 'stored-secret',
                    'signature' => 'stored-signature',
                ],
            ],
        ]);
        $history = new BotHistory([
            'name' => 'open_failed',
            'description' => 'Open failed.',
        ]);
        $history->setRelation('position', $position);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('BTCUSDT', $details['technical_data']['request']['symbol']);
        $this->assertSame('[redacted]', $details['technical_data']['request']['secret']);
        $this->assertSame('[redacted]', $details['technical_data']['request']['signature']);
        $this->assertStringNotContainsString('stored-secret', json_encode($details));
        $this->assertStringNotContainsString('stored-signature', json_encode($details));
        $this->assertStringNotContainsString('abc123', json_encode($details));
    }

    public function test_trade_with_webhook_uses_exchange_response_details(): void
    {
        $position = new BotPosition([
            'closing_data' => [
                'ok' => true,
                'status' => 'fulfilled',
                'data' => ['orderId' => 'close-123'],
            ],
        ]);
        $history = new BotHistory([
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Closed position successfully.',
        ]);
        $history->setRelation('position', $position);
        $history->setRelation('webhookEvent', new BotWebhookEvent([
            'payload' => ['action' => 'close'],
        ]));

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('Exchange API Response', $details['title']);
        $this->assertSame('close-123', data_get($details, 'technical_data.data.orderId'));
    }

    public function test_add_margin_details_use_manual_margin_adjustment_data(): void
    {
        $position = new BotPosition([
            'opening_data' => [
                'manual_margin_adjustments' => [
                    [
                        'percentage' => 50,
                        'amount' => 2.5,
                        'margin_before' => 5,
                        'margin_after' => 7.5,
                        'exchange_response' => [
                            'ok' => true,
                            'status' => 'fulfilled',
                            'request' => [
                                'symbol' => 'SOLUSDTM',
                                'margin' => '2.5',
                            ],
                            'data' => null,
                        ],
                    ],
                ],
            ],
            'closing_data' => null,
        ]);
        $history = new BotHistory([
            'name' => 'add_margin_success',
            'description' => 'Added 2.5 USDT margin (50%).',
        ]);
        $history->setRelation('position', $position);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame(2.5, $details['technical_data']['amount']);
        $this->assertSame('SOLUSDTM', $details['technical_data']['exchange_response']['request']['symbol']);
        $this->assertNull($details['technical_data']['exchange_response']['data']);
    }

    public function test_tradingview_scale_in_ignored_details_use_the_shared_technical_response_modal(): void
    {
        $position = new BotPosition([
            'opening_data' => ['status' => 'fulfilled'],
            'closing_data' => null,
            'type' => 'long',
        ]);
        $history = new BotHistory([
            'name' => 'scale_in_ignored',
            'description' => 'Maximum Scale-Ins reached for the current position. Activity source: TradingView.',
        ]);
        $history->setRelation('position', $position);
        $history->setRelation('webhookEvent', new BotWebhookEvent([
            'payload' => ['symbol' => 'BTCUSDT', 'action' => 'open'],
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'symbol' => 'BTCUSDT',
        ]));

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('Scale-In Response', $details['title']);
        $this->assertSame('Maximum Scale-Ins reached for the current position.', $details['message']);
        $this->assertFalse($details['technical_data']['ok']);
        $this->assertSame('ignored', $details['technical_data']['status']);
        $this->assertSame('tradingview', data_get($details, 'technical_data.data.activity_source'));
        $this->assertTrue($details['has_details']);
    }

    public function test_scale_in_success_details_show_the_persisted_exchange_response(): void
    {
        $position = new BotPosition(['type' => 'long']);
        $execution = new BotScaleInExecution([
            'status' => BotScaleInExecution::STATUS_FILLED,
            'position_type' => 'long',
            'status_message' => 'Scaled into the LONG position with 65.89527212 USDT additional position margin.',
            'response_payload' => [
                'submission' => [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'http_status' => 200,
                    'data' => [
                        'orderId' => 28565712916,
                        'symbol' => 'BTCUSDT',
                        'status' => 'FILLED',
                        'executedQty' => '0.00635',
                        'reduceOnly' => false,
                    ],
                ],
                'order_lookup' => [
                    'ok' => true,
                    'status' => 'fulfilled',
                ],
            ],
        ]);
        $history = new BotHistory([
            'name' => 'scale_in_success',
            'description' => 'Scaled into the LONG position with 65.89527212 USDT additional position margin.',
        ]);
        $history->setRelation('position', $position);
        $history->setRelation('scaleInExecution', $execution);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('Exchange API Response', $details['title']);
        $this->assertSame('Scaled into the LONG position with 65.89527212 USDT additional position margin.', $details['message']);
        $this->assertTrue(data_get($details, 'technical_data.submission.ok'));
        $this->assertSame('BTCUSDT', data_get($details, 'technical_data.submission.data.symbol'));
        $this->assertSame('FILLED', data_get($details, 'technical_data.submission.data.status'));
        $this->assertTrue($details['has_details']);
    }

    public function test_scale_in_failed_details_show_the_persisted_exchange_error_response(): void
    {
        $position = new BotPosition(['type' => 'long']);
        $execution = new BotScaleInExecution([
            'status' => BotScaleInExecution::STATUS_FAILED,
            'position_type' => 'long',
            'status_message' => 'Scale-In order rejected by the exchange: Invalid quantity.',
            'response_payload' => [
                'ok' => false,
                'status' => 'failed',
                'http_status' => 400,
                'message' => 'Invalid quantity.',
                'request' => [
                    'symbol' => 'BTCUSDT',
                    'signature' => 'stored-signature',
                ],
            ],
        ]);
        $history = new BotHistory([
            'name' => 'scale_in_failed',
            'description' => 'Scale-In order rejected by the exchange: Invalid quantity.',
        ]);
        $history->setRelation('position', $position);
        $history->setRelation('scaleInExecution', $execution);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('Exchange API Response', $details['title']);
        $this->assertSame('Scale-In order rejected by the exchange: Invalid quantity.', $details['message']);
        $this->assertFalse($details['technical_data']['ok']);
        $this->assertSame('failed', $details['technical_data']['status']);
        $this->assertSame('[redacted]', $details['technical_data']['request']['signature']);
        $this->assertTrue($details['has_details']);
    }

    public function test_historical_degraded_activity_shows_the_execution_current_recovered_state(): void
    {
        $incidentAt = Carbon::parse('2026-09-01 21:31:00');
        $position = new BotPosition(['type' => 'short']);
        $position->setAttribute('id', 362);
        $position->setAttribute('native_protection', json_encode([
            'provider' => 'binance_futures_algo',
            'release' => BinanceFuturesAdapter::NATIVE_PROTECTION_RELEASE,
            'status' => 'ok',
        ]));
        $execution = new BotScaleInExecution([
            'bot_position_id' => 362,
            'execution_key' => 'scale:recovered-execution',
            'status' => BotScaleInExecution::STATUS_FILLED,
            'position_type' => 'short',
            'protection_status' => BotScaleInExecution::PROTECTION_OK,
            'request_payload' => [
                'protection_message' => 'Binance Algo SL/TP protection is synchronized with the current position.',
                'protection_checked_at' => '2026-09-01T21:41:00+08:00',
            ],
        ]);
        $execution->setAttribute('id', 91);
        $execution->setAttribute('created_at', $incidentAt->copy()->subSecond());
        $execution->setAttribute('filled_at', $incidentAt->copy()->subSecond());
        $execution->setAttribute('updated_at', $incidentAt->copy()->addMinutes(10));
        $position->setRelation('scaleInExecutions', collect([$execution]));

        $history = new BotHistory([
            'bot_position_id' => 362,
            'name' => 'scale_in_protection_degraded',
            'description' => 'Native SL/TP replacement needs retry after Scale-In. Binance -4120: Order type not supported for this endpoint.',
        ]);
        $history->setAttribute('created_at', $incidentAt);
        $history->setRelation('position', $position);

        $details = (new BotActivityDetailService())->detailsFor($history);
        $result = (new BotActivityDetailService())->resultFor($history);

        $this->assertStringStartsWith('Scale-In protection has recovered.', $details['message']);
        $this->assertTrue($details['technical_data']['ok']);
        $this->assertSame('protection_recovered', $details['technical_data']['status']);
        $this->assertSame('protection_degraded', data_get($details, 'technical_data.data.original_event_status'));
        $this->assertSame('ok', data_get($details, 'technical_data.data.protection_status'));
        $this->assertTrue(data_get($details, 'technical_data.data.protection_recovered'));
        $this->assertSame(
            BinanceFuturesAdapter::NATIVE_PROTECTION_RELEASE,
            data_get($details, 'technical_data.data.protection_release')
        );
        $this->assertSame('Recovered', $result['label']);
        $this->assertSame('text-success', $result['tone']);
    }

    public function test_close_reason_is_derived_from_description_prefix(): void
    {
        $service = new BotActivityDetailService();

        $tp = new BotHistory(['name' => 'close_success', 'description' => 'Take Profit reached. Closed position successfully.']);
        $this->assertSame('take_profit', $service->detailsFor($tp)['close_reason']);

        $sl = new BotHistory(['name' => 'close_success', 'description' => 'Stop Loss triggered. Closed position successfully.']);
        $this->assertSame('stop_loss', $service->detailsFor($sl)['close_reason']);
    }

    public function test_close_reason_is_null_without_reason_prefix(): void
    {
        $history = new BotHistory(['name' => 'manual_close_success', 'description' => 'Closed the position manually.']);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertNull($details['close_reason']);
    }

    public function test_pending_close_result_is_syncing_instead_of_zero_usdt(): void
    {
        $position = new BotPosition([
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'pnl' => 0,
        ]);
        $history = new BotHistory([
            'type' => 'trade',
            'name' => 'manual_close_success',
            'pnl' => 0,
        ]);
        $history->setRelation('position', $position);

        $result = (new BotActivityDetailService())->resultFor($history);

        $this->assertSame('Syncing', $result['label']);
        $this->assertSame('text-info', $result['tone']);
        $this->assertSame('text-success', $result['event_tone']);
    }

    public function test_reconciled_close_reports_realized_pnl_and_fees_in_their_own_currency(): void
    {
        $history = new BotHistory(['type' => 'trade', 'name' => 'close_success', 'pnl' => -2.5]);
        $history->setRelation('position', new BotPosition([
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'price_exit' => 90,
            'close_fee_amount' => 0.25,
            'close_fee_asset' => 'BNB',
            'closing_data' => ['final_sync' => ['data' => ['funding_fee_total' => 0.1]]],
        ]));

        $result = (new BotActivityDetailService())->resultFor($history);
        $this->assertSame('Closed', $result['label']);
        $this->assertSame([
            'Realized P&L' => '-2.50 USDT',
            'Closing fees' => '0.25 BNB',
            'Funding adjustment' => '0.10 USDT',
        ], $result['amounts']);
    }

    public function test_legacy_open_result_uses_the_persisted_exchange_fill_amount(): void
    {
        $position = new BotPosition([
            'opening_data' => [
                'ok' => true,
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.00130',
                    'cummulativeQuoteQty' => '99.62784000',
                ],
            ],
        ]);
        $history = new BotHistory([
            'type' => 'trade',
            'name' => 'open_success',
            'pnl' => 0,
        ]);
        $history->setRelation('position', $position);

        $result = (new BotActivityDetailService())->resultFor($history);

        $this->assertSame('99.63 USDT', $result['amounts']['Executed notional']);
        $this->assertArrayNotHasKey('Estimated entry margin', $result['amounts']);
        $this->assertSame('text-success', $result['tone']);
    }

    public function test_legacy_open_preserves_recorded_amount_without_guessing_margin(): void
    {
        $history = new BotHistory([
            'type' => 'trade',
            'name' => 'open_success',
            'amount' => 409.95,
        ]);
        $history->setRelation('bot', new Bot(['leverage' => 10]));

        $result = (new BotActivityDetailService())->resultFor($history);

        $this->assertSame('409.95 USDT', $result['amounts']['Recorded opening amount']);
        $this->assertArrayNotHasKey('Estimated entry margin', $result['amounts']);
        $this->assertSame('text-success', $result['tone']);
    }

    public function test_status_results_describe_the_activity_instead_of_assuming_the_bot_resumed(): void
    {
        $cancelled = new BotHistory(['type' => 'status', 'name' => 'scheduled_open_cancelled']);
        $updated = new BotHistory(['type' => 'status', 'name' => 'sl_tp_configuration_changed']);
        $resumed = new BotHistory(['type' => 'status', 'name' => 'bot_resumed']);

        (new BotActivityDetailService())->hydrate([$cancelled, $updated, $resumed]);

        $this->assertSame([
            'label' => 'Cancelled',
            'tone' => 'text-danger',
            'event_tone' => 'text-danger',
        ], $cancelled->result_context);
        $this->assertSame([
            'label' => 'Updated',
            'tone' => 'text-success',
            'event_tone' => 'text-success',
        ], $updated->result_context);
        $this->assertSame([
            'label' => 'Resumed',
            'tone' => 'text-success',
            'event_tone' => 'text-success',
        ], $resumed->result_context);
    }

    public function test_sl_tp_configuration_change_is_not_presented_as_a_webhook_failure(): void
    {
        $history = new BotHistory([
            'type' => 'status',
            'name' => 'sl_tp_configuration_changed',
            'description' => 'Changed SL/TP settings: sl_tp_active, stop_loss_type, stop_loss_value, take_profit_type, take_profit_value.',
            'configuration_snapshot' => [
                'sl_tp_active' => true,
                'stop_loss_type' => 'percentage',
                'stop_loss_value' => 5.0,
                'take_profit_type' => 'percentage',
                'take_profit_value' => 10.0,
            ],
        ]);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('SL/TP Configuration Update', $details['title']);
        $this->assertSame('SL/TP settings updated successfully.', $details['message']);
        $this->assertTrue($details['technical_data']['success']);
        $this->assertSame('updated', $details['technical_data']['status']);
        $this->assertSame([
            'SL/TP status',
            'Stop Loss type',
            'Stop Loss value',
            'Take Profit type',
            'Take Profit value',
        ], data_get($details, 'technical_data.data.changed_settings'));
        $this->assertSame([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 5,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 10,
        ], data_get($details, 'technical_data.data.configuration'));
        $this->assertSame('recorded_update', data_get($details, 'technical_data.data.value_source'));
        $this->assertTrue($details['has_details']);
    }

    public function test_legacy_sl_tp_configuration_change_shows_current_values_with_an_explicit_source(): void
    {
        $history = new BotHistory([
            'type' => 'status',
            'name' => 'sl_tp_configuration_changed',
            'description' => 'Changed SL/TP settings: sl_tp_active, stop_loss_type, stop_loss_value.',
        ]);
        $history->setRelation('bot', new Bot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2.5,
            'take_profit_type' => null,
            'take_profit_value' => null,
        ]));

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame(2.5, data_get($details, 'technical_data.data.configuration.stop_loss_value'));
        $this->assertSame('current_bot_state', data_get($details, 'technical_data.data.value_source'));
    }
}
