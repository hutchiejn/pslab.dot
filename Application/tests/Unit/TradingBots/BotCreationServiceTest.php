<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotInitialMarginHistory;
use App\Models\BotLeverageHistory;
use App\Models\BotOrderSizeHistory;
use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotCreationService;
use Illuminate\Support\Facades\DB;
use Mockery;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotCreationServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
        $this->mockExchangePositionLookup();
    }

    public function test_create_for_user_generates_unique_webhook_identifiers_and_records_histories(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $service = app(BotCreationService::class);

        $firstBot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Trend One',
            'description' => 'First bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $secondBot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'ETHUSDT',
            'name' => 'Trend Two',
            'description' => 'Second bot',
            'bot_type' => 'reversal',
            'investment_type' => 'Compounding',
            'order_size' => 750,
            'leverage' => 5,
            'status' => 'draft',
        ]);

        $this->assertNotEmpty($firstBot->webhook_url);
        $this->assertNotEmpty($firstBot->webhook_id);
        $this->assertNotSame($firstBot->webhook_url, $secondBot->webhook_url);
        $this->assertNotSame($firstBot->webhook_id, $secondBot->webhook_id);
        $this->assertMatchesRegularExpression('/^tv_prod_[a-z0-9]{32}$/', $firstBot->webhook_id);
        $this->assertMatchesRegularExpression('/^tv_prod_[a-z0-9]{32}$/', $secondBot->webhook_id);
        $this->assertSame(hash('sha256', $firstBot->webhook_url), $firstBot->webhook_token_hash);
        $this->assertNotSame($firstBot->webhook_url, (string) DB::table('bots')->where('id', $firstBot->id)->value('webhook_url'));
        $this->assertArrayNotHasKey('webhook_url', $firstBot->toArray());
        $this->assertArrayNotHasKey('webhook_id', $firstBot->toArray());
        $this->assertArrayNotHasKey('hash', $firstBot->toArray());
        $this->assertArrayNotHasKey('webhook_token_hash', $firstBot->toArray());
        $this->assertSame(1, (int) $firstBot->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $firstBot->webhook_connection_status);
        $this->assertNotNull($firstBot->webhook_verified_at);
        $this->assertNotNull($firstBot->admin_activated_at);
        $this->assertSame(1, BotLeverageHistory::where('bot_id', $firstBot->id)->count());
        $this->assertSame(1, BotInitialMarginHistory::where('bot_id', $firstBot->id)->count());
        $this->assertSame(1, BotOrderSizeHistory::where('bot_id', $firstBot->id)->count());
    }

    public function test_create_for_user_preserves_legacy_futures_order_size_without_margin_mode(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = app(BotCreationService::class)->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Legacy Futures Bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertNull($bot->margin_mode);
        $this->assertSame('1000.00000000', $bot->order_size);
        $target = $bot->executionTargets()->sole();
        $this->assertSame('1000.00000000', $target->order_size);
        $this->assertSame(10, (int) $target->leverage);
    }

    public function test_create_for_user_requires_margin_mode_when_investment_value_was_explicit(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        try {
            app(BotCreationService::class)->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Modern Futures Bot',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'investment_value' => 100,
                'leverage' => 10,
                'status' => 'active',
            ]);
            $this->fail('An explicit futures investment must require margin-mode review.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Select isolated or cross margin for futures bots.',
                $exception->errors()['margin_mode'][0] ?? null
            );
        }

        $this->assertSame(0, Bot::query()->count());
    }

    public function test_create_for_user_rejects_same_account_scope_and_symbol(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => hash('sha256', 'binance-futures-account-1'),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);
        $service = app(BotCreationService::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Trend One',
            'description' => 'First bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Trend Two',
                'description' => 'Second bot',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'order_size' => 1000,
                'leverage' => 10,
                'status' => 'active',
            ]);

            $this->fail('Expected duplicate symbol validation exception was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'This Binance account/sub-account already has an enabled bot for BTCUSDT. Pause that bot before enabling another one for the same symbol.',
                $exception->errors()['symbol'][0] ?? null
            );
        }
    }

    public function test_create_for_user_allows_same_account_scope_and_symbol_when_existing_bot_is_paused(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => hash('sha256', 'binance-futures-account-1'),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);
        $service = app(BotCreationService::class);

        $firstBot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Paused BTC Bot',
            'description' => 'First bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);
        $firstBot->forceFill(['status' => 0])->save();

        $secondBot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Replacement BTC Bot',
            'description' => 'Second bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame('BTCUSDT', $secondBot->symbol);
        $this->assertSame(1, (int) $secondBot->status);
        $this->assertSame(0, (int) $firstBot->fresh()->status);
    }

    public function test_create_for_user_duplicate_symbol_message_uses_exchange_account_descriptor(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Demo Futures Venue',
            'driver' => 'demo_futures',
            'vendor' => 'demo',
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => hash('sha256', 'demo-futures-account-1'),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Demo Futures account 1',
        ]);
        $service = app(BotCreationService::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Trend One',
            'description' => 'First bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Trend Two',
                'description' => 'Second bot',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'order_size' => 1000,
                'leverage' => 10,
                'status' => 'active',
            ]);

            $this->fail('Expected duplicate symbol validation exception was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'This Demo Futures Venue account already has an enabled bot for BTCUSDT. Pause that bot before enabling another one for the same symbol.',
                $exception->errors()['symbol'][0] ?? null
            );
        }
    }

    public function test_create_for_user_allows_same_account_scope_with_different_symbol(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => hash('sha256', 'binance-futures-account-1'),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);
        $service = app(BotCreationService::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'BTC Bot',
            'description' => 'First bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $secondBot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'ETHUSDT',
            'name' => 'ETH Bot',
            'description' => 'Second symbol',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame('ETHUSDT', $secondBot->symbol);
    }

    public function test_create_for_user_rejects_same_symbol_on_different_api_key_for_same_account_scope(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $accountScope = hash('sha256', 'binance-futures-account-1');
        $firstAccount = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'First API Key',
            'account_scope_hash' => $accountScope,
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);
        $secondAccount = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Second API Key',
            'account_scope_hash' => $accountScope,
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);
        $service = app(BotCreationService::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $firstAccount->id,
            'symbol' => 'BTCUSDT',
            'name' => 'First BTC Bot',
            'description' => 'First API key',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->expectException(ValidationException::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $secondAccount->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Second BTC Bot',
            'description' => 'Same real account',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);
    }

    public function test_create_for_user_allows_same_symbol_on_different_account_scope(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $firstAccount = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'First API Key',
            'account_scope_hash' => hash('sha256', 'binance-futures-account-1'),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);
        $secondAccount = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Second API Key',
            'account_scope_hash' => hash('sha256', 'binance-futures-account-2'),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 2',
        ]);
        $service = app(BotCreationService::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $firstAccount->id,
            'symbol' => 'BTCUSDT',
            'name' => 'First BTC Bot',
            'description' => 'First account',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $secondBot = $service->createForUser($user, [
            'exchange_api_key_id' => $secondAccount->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Second BTC Bot',
            'description' => 'Different account',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame((int) $secondAccount->id, (int) $secondBot->exchange_api_key_id);
    }

    public function test_update_for_user_records_leverage_and_order_size_history_changes(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Scalp Bot',
            'description' => 'Original bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $bot->forceFill([
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now()->subMinute(),
            'admin_activated_at' => now()->subMinute(),
        ])->save();

        $verifiedAt = $bot->webhook_verified_at;

        $service->updateForUser($user, $bot, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Scalp Bot v2',
            'description' => 'Updated bot',
            'bot_type' => 'reversal',
            'investment_type' => 'Compounding',
            'order_size' => 1800,
            'leverage' => 12,
            'status' => 'draft',
        ]);

        $this->assertSame(2, BotLeverageHistory::where('bot_id', $bot->id)->count());
        $this->assertSame(2, BotInitialMarginHistory::where('bot_id', $bot->id)->count());
        $this->assertSame(2, BotOrderSizeHistory::where('bot_id', $bot->id)->count());
        $this->assertSame('Scalp Bot v2', $bot->fresh()->name);
        $this->assertSame(12, (int) $bot->fresh()->leverage);
        $this->assertSame('1800.00000000', $bot->fresh()->order_size);
        $this->assertSame(1, (int) $bot->fresh()->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $bot->fresh()->webhook_connection_status);
        $this->assertTrue($bot->fresh()->webhook_verified_at?->equalTo($verifiedAt));
        $this->assertNotNull($bot->fresh()->admin_activated_at);
        $configurationHistory = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'bot_configuration_changed')
            ->sole();
        $this->assertStringContainsString('name', $configurationHistory->description);
        $this->assertStringContainsString('leverage', $configurationHistory->description);
        $this->assertStringNotContainsString('Scalp Bot v2', $configurationHistory->description);
    }

    public function test_update_for_user_preserves_server_owned_scale_in_state_and_ignores_legacy_limits(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Server Owned Scale-In Bot',
            'description' => 'Scale-In fields are not user-editable',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 50,
            'order_size' => 500,
            'leverage' => 10,
            'margin_mode' => 'isolated',
        ]);
        $bot->forceFill([
            'max_scale_ins' => 3,
            'max_position_margin' => 1,
        ])->save();

        $expected = [
            'scale_in_enabled' => true,
            'scale_in_mode' => 'percentage',
            'scale_in_value' => '10.00000000',
            'max_scale_ins' => 3,
            'max_position_margin' => '1.00000000',
            'scale_in_min_distance_percent' => '0.0000',
            'scale_in_cooldown_minutes' => 0,
        ];

        $service->updateForUser($user, $bot, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Server Owned Scale-In Bot Edited',
            'description' => 'Unrelated edit',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 50,
            'order_size' => 500,
            'leverage' => 10,
            'margin_mode' => 'isolated',
        ]);

        $bot->refresh();
        foreach ($expected as $field => $value) {
            $this->assertSame($value, $bot->{$field}, $field . ' changed after an unrelated edit.');
        }

        // Safety code can intentionally disable Scale-In. Editing unrelated bot fields
        // must not silently re-enable that server-owned safety state either.
        $bot->forceFill(['scale_in_enabled' => false])->save();

        $service->updateForUser($user, $bot, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Server Owned Scale-In Bot Edited Again',
            'description' => 'Safety-disabled state must survive edit',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 50,
            'order_size' => 500,
            'leverage' => 10,
            'margin_mode' => 'isolated',
        ]);

        $bot->refresh();
        $this->assertFalse($bot->scale_in_enabled);
        foreach (array_diff_key($expected, ['scale_in_enabled' => true]) as $field => $value) {
            $this->assertSame($value, $bot->{$field}, $field . ' changed while Scale-In was safety-disabled.');
        }
    }

    public function test_update_for_user_keeps_existing_symbol_even_if_request_tries_to_change_it(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Locked Symbol Bot',
            'description' => 'Original bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $service->updateForUser($user, $bot, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'ETHUSDT',
            'name' => 'Locked Symbol Bot v2',
            'description' => 'Updated bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame('BTCUSDT', $bot->fresh()->symbol);
        $this->assertSame('Locked Symbol Bot v2', $bot->fresh()->name);
    }

    public function test_update_for_user_allows_saving_existing_bot_when_legacy_duplicate_exists(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => hash('sha256', 'binance-futures-account-1'),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);
        $service = app(BotCreationService::class);

        $this->createBot($user, $account, [
            'name' => 'Legacy Duplicate Bot',
            'symbol' => 'BTCUSDT',
        ]);
        $bot = $this->createBot($user, $account, [
            'name' => 'Editable Bot',
            'symbol' => 'BTCUSDT',
        ]);

        // create() does not hydrate database defaults back into this model.
        // Editing it must not write its missing Scale-In attributes as NULL or
        // overwrite values that are already persisted in server-owned columns.
        $scaleInColumns = [
            'scale_in_enabled',
            'scale_in_mode',
            'scale_in_value',
            'max_scale_ins',
            'max_position_margin',
            'scale_in_min_distance_percent',
            'scale_in_cooldown_minutes',
        ];
        $storedScaleInBefore = (array) DB::table('bots')
            ->where('id', $bot->id)
            ->first($scaleInColumns);
        $this->assertNull($bot->getRawOriginal('scale_in_value'));
        $this->assertNotNull($storedScaleInBefore['scale_in_value']);

        $updatedBot = $service->updateForUser($user, $bot, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Editable Bot v2',
            'description' => 'Updated existing bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame('Editable Bot v2', $updatedBot->name);
        $this->assertSame('BTCUSDT', $updatedBot->symbol);
        $storedScaleInAfter = (array) DB::table('bots')
            ->where('id', $bot->id)
            ->first($scaleInColumns);
        $this->assertSame($storedScaleInBefore, $storedScaleInAfter);
    }

    public function test_create_for_user_rejects_disabled_bot_type(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        app(\App\Services\TradingBots\BotSettingsService::class)->update([
            'enabled_bot_types' => 'oneway',
        ]);

        $service = app(BotCreationService::class);

        $this->expectException(ValidationException::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Disabled Type Bot',
            'description' => 'Should fail',
            'bot_type' => 'reversal',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);
    }

    public function test_create_for_user_rejects_disabled_exchange_mode_account(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'is_live' => false,
        ]);
        DB::table('settings')->updateOrInsert(
            ['key' => 'exchange_' . $exchange->id],
            ['value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => false,
                'live_enabled' => true,
                'testnet_base_url' => 'https://testnet.binancefuture.com',
                'demo_base_url' => 'https://demo-fapi.binance.com',
                'live_base_url' => 'https://fapi.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );

        $service = app(BotCreationService::class);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Blocked Mode Bot',
                'description' => 'Should fail',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'order_size' => 1000,
                'leverage' => 10,
                'status' => 'active',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Testnet / demo trading is disabled by admin settings.',
                $exception->errors()['exchange_api_key_id'][0] ?? null
            );
        }
    }

    public function test_create_for_user_rejects_creation_blocked_exchange_state_account(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'is_live' => false,
        ]);
        DB::table('settings')->updateOrInsert(
            ['key' => 'exchange_' . $exchange->id],
            ['value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => true,
                'live_enabled' => true,
                'retirement_state' => 'creation_blocked',
                'retirement_deadline_at' => now()->addDays(7)->toDateTimeString(),
                'retirement_notice_days' => '7,3,1,0',
                'retirement_email_enabled' => true,
                'testnet_base_url' => 'https://testnet.binancefuture.com',
                'demo_base_url' => 'https://demo-fapi.binance.com',
                'live_base_url' => 'https://fapi.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );

        $service = app(BotCreationService::class);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Blocked State Bot',
                'description' => 'Should fail',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'order_size' => 1000,
                'leverage' => 10,
                'status' => 'active',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'retirement mode',
                $exception->errors()['exchange_api_key_id'][0] ?? ''
            );
        }
    }

    #[DataProvider('symbolRestrictions')]
    public function test_create_for_user_rejects_symbols_restricted_by_account_or_exchange_catalog(bool $catalogEnabled, string $allowedSymbols): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT', $catalogEnabled);
        $other = $this->createExchange(['name' => 'Bybit Futures', 'market_type' => 'futures']);
        $this->createSymbol($other, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'allowed_symbols' => $allowedSymbols,
        ]);
        $service = app(BotCreationService::class);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'ETHUSDT',
                'name' => 'Blocked Symbol Bot',
                'description' => 'Should fail',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'order_size' => 1000,
                'leverage' => 10,
                'status' => 'active',
            ]);

            $this->fail('Expected exchange account symbol restriction exception was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'This symbol is not enabled for the selected Exchange API key.',
                $exception->errors()['symbol'][0] ?? null
            );
        }
    }

    public static function symbolRestrictions(): array
    {
        return [[true, 'BTCUSDT'], [false, 'ETHUSDT']];
    }

    public function test_create_for_user_allows_any_admin_enabled_symbol_when_the_exchange_api_key_has_no_symbol_limit(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'allowed_symbols' => null,
        ]);
        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'ETHUSDT',
            'name' => 'Open Symbol Bot',
            'description' => 'Should pass',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame('ETHUSDT', $bot->symbol);
    }

    public function test_create_for_user_forces_spot_bots_to_oneway(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $service = app(BotCreationService::class);

        $this->expectException(ValidationException::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Spot Reversal Bot',
            'description' => 'Should fail',
            'bot_type' => 'reversal',
            'investment_type' => 'Fixed',
            'investment_value' => 25,
            'leverage' => 1,
            'status' => 'active',
        ]);
    }

    public function test_create_for_user_rejects_spot_leverage_above_one(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $service = app(BotCreationService::class);

        $this->expectException(ValidationException::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Spot Leveraged Bot',
            'description' => 'Should fail',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 25,
            'leverage' => 2,
            'status' => 'active',
        ]);
    }

    public function test_create_for_user_normalizes_spot_order_size_from_investment_value(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Spot Oneway Bot',
            'description' => 'Valid spot bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 25,
            'leverage' => 1,
            'status' => 'active',
        ]);

        $this->assertSame(1, (int) $bot->leverage);
        $this->assertSame('25.00000000', $bot->order_size);
    }

    public function test_create_for_user_rejects_futures_order_size_below_exchange_min_notional(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn(['data' => ['positionAmt' => 0]]);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'NOTIONAL',
                    'minNotional' => '100',
                ],
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $service = app(BotCreationService::class);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Too Small Futures Bot',
                'description' => 'Should fail',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'investment_value' => 25,
                'margin_mode' => 'isolated',
                'leverage' => 2,
                'status' => 'active',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Order size of 50 USDT is below Binance minimum notional for BTCUSDT (100 USDT). Increase Initial Margin to at least 50 USDT or raise leverage before saving.',
                $exception->errors()['investment_value'][0] ?? null
            );
        }
    }

    public function test_create_for_user_syncs_inherited_exchange_position_immediately(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $this->mockExchangePositionLookup([
            'data' => ['positionAmt' => 0.25],
        ]);

        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Mid-Trade Bot',
            'description' => 'Should wait for flat',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame(1, (int) $bot->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $bot->webhook_connection_status);
        $this->assertNotNull($bot->bot_opened);
        $this->assertNull($bot->bot_closed);
        $this->assertSame(Bot::POSITION_SYNC_AWAITING_FLAT, $bot->position_sync_state);
        $this->assertSame('long', $bot->inherited_position_type);
        $this->assertNotNull($bot->admin_activated_at);
    }

    public function test_create_for_user_fails_before_persistence_when_exchange_rules_are_unavailable(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->expects('symbolInfo')->once()->with('BTCUSDT', 'testnet')->andReturn([]);
        $adapter->shouldNotReceive('position');
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        try {
            app(BotCreationService::class)->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Unavailable Rules Bot',
                'description' => 'Should fail without persisting',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'investment_value' => 100,
                'margin_mode' => 'isolated',
                'leverage' => 10,
                'status' => 'active',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Unable to load exchange trading rules for BTCUSDT. Please try again.',
                $exception->errors()['symbol'][0] ?? null
            );
        }

        $this->assertSame(0, Bot::query()->where('user_id', $user->id)->count());
    }

    public function test_update_for_user_keeps_verification_when_symbol_is_locked(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Tracked Bot',
            'description' => 'Will change symbol',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $bot->forceFill([
            'status' => 1,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now()->subMinute(),
            'admin_activated_at' => now()->subMinute(),
        ])->save();

        $verifiedAt = $bot->webhook_verified_at;

        $updatedBot = $service->updateForUser($user, $bot, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'ETHUSDT',
            'name' => 'Tracked Bot',
            'description' => 'Will change symbol',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame('BTCUSDT', $updatedBot->symbol);
        $this->assertSame(1, (int) $updatedBot->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $updatedBot->webhook_connection_status);
        $this->assertTrue($updatedBot->webhook_verified_at?->equalTo($verifiedAt));
        $this->assertNotNull($updatedBot->admin_activated_at);
    }

    public function test_create_for_user_syncs_inherited_spot_balance_immediately(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $this->mockExchangePositionLookup([
            'data' => ['baseAmount' => 0.25],
        ]);

        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Spot Mid-Trade Bot',
            'description' => 'Should wait for spot flat',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 25,
            'leverage' => 1,
            'status' => 'active',
        ]);

        $this->assertSame(1, (int) $bot->status);
        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $bot->webhook_connection_status);
        $this->assertSame(Bot::POSITION_SYNC_AWAITING_FLAT, $bot->position_sync_state);
        $this->assertSame('long', $bot->inherited_position_type);
        $this->assertNotNull($bot->admin_activated_at);
    }

    public function test_create_for_user_defaults_compounding_percentage_to_100_for_compounding_mode(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Compounding Defaults Bot',
            'description' => 'Defaults percentage to 100',
            'bot_type' => 'oneway',
            'investment_type' => 'Compounding',
            'investment_value' => 100,
            'margin_mode' => 'isolated',
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame('100.00', number_format((float) $bot->fresh()->compounding_percentage, 2, '.', ''));
    }

    public function test_create_for_user_rejects_when_plan_active_bot_limit_is_reached(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['max_active_bots' => 1]);

        $service = app(BotCreationService::class);

        $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'First Bot',
            'description' => 'Allowed first bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'ETHUSDT',
                'name' => 'Second Bot',
                'description' => 'Should fail',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'order_size' => 1000,
                'leverage' => 10,
                'status' => 'active',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'You have reached your plan bot limit. Upgrade your plan to run more bots.',
                $exception->errors()['subscription'][0] ?? null
            );
        }
    }

    public function test_create_for_user_rejects_exchange_not_allowed_by_plan(): void
    {
        $binanceExchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $bybitExchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'description' => 'Bybit USDT Perpetual',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($bybitExchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $bybitAccount = $this->createExchangeApiKey($user, $bybitExchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['allowed_exchange_ids' => json_encode([(int) $binanceExchange->id])]);

        $service = app(BotCreationService::class);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $bybitAccount->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Blocked Exchange Bot',
                'description' => 'Should fail',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'order_size' => 1000,
                'leverage' => 10,
                'status' => 'active',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'does not allow',
                $exception->errors()['exchange_api_key_id'][0] ?? ''
            );
        }
    }

    public function test_create_for_user_allows_exceeding_limits_during_billing_cycle_grace_period(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['max_active_bots' => 1]);
        DB::table('subscriptions')
            ->where('id', $user->subscription->id)
            ->update(['bot_limits_enforce_after' => now()->addDay()]);

        $service = app(BotCreationService::class);

        $firstBot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'First Bot',
            'description' => 'Allowed during grace',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $secondBot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'ETHUSDT',
            'name' => 'Second Bot',
            'description' => 'Also allowed during grace',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame(1, (int) $firstBot->status);
        $this->assertSame(1, (int) $secondBot->status);
    }

    public function test_create_for_user_allows_disallowed_exchange_during_billing_cycle_grace_period(): void
    {
        $binanceExchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $bybitExchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'description' => 'Bybit USDT Perpetual',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($bybitExchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $bybitAccount = $this->createExchangeApiKey($user, $bybitExchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['allowed_exchange_ids' => json_encode([(int) $binanceExchange->id])]);
        DB::table('subscriptions')
            ->where('id', $user->subscription->id)
            ->update(['bot_limits_enforce_after' => now()->addDay()]);

        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $bybitAccount->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Bybit Grace Bot',
            'description' => 'Allowed during grace',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'status' => 'active',
        ]);

        $this->assertSame((int) $bybitExchange->id, (int) $bot->exchangeApiKey->exchange_id);
    }

    public function test_create_for_user_rejects_investment_value_above_plan_margin_limit(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['max_margin_per_bot' => 500]);

        $service = app(BotCreationService::class);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Plan Margin Blocked Bot',
                'description' => 'Should fail',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'investment_value' => 501,
                'margin_mode' => 'isolated',
                'order_size' => 501,
                'leverage' => 1,
                'status' => 'active',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'allows up to 500.00 USDT initial margin per bot',
                $exception->errors()['investment_value'][0] ?? ''
            );
        }
    }

    public function test_create_for_user_rejects_investment_value_above_admin_backup_limit_even_when_plan_allows_more(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['max_margin_per_bot' => 5000]);
        app(\App\Services\TradingBots\BotSettingsService::class)->update([
            'max_fixed_investment' => 1000,
        ]);

        $service = app(BotCreationService::class);

        try {
            $service->createForUser($user, [
                'exchange_api_key_id' => $account->id,
                'symbol' => 'BTCUSDT',
                'name' => 'Admin Backup Margin Blocked Bot',
                'description' => 'Should fail',
                'bot_type' => 'oneway',
                'investment_type' => 'Fixed',
                'investment_value' => 1001,
                'margin_mode' => 'isolated',
                'order_size' => 1001,
                'leverage' => 1,
                'status' => 'active',
            ]);

            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'admin backup limit of 1,000.00 USDT',
                $exception->errors()['investment_value'][0] ?? ''
            );
        }
    }

    public function test_create_for_user_allows_investment_value_above_plan_margin_limit_during_grace_period(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['max_margin_per_bot' => 500]);
        DB::table('subscriptions')
            ->where('id', $user->subscription->id)
            ->update(['bot_limits_enforce_after' => now()->addDay()]);

        $service = app(BotCreationService::class);

        $bot = $service->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Grace Period Margin Bot',
            'description' => 'Should pass during grace',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 600,
            'margin_mode' => 'isolated',
            'order_size' => 600,
            'leverage' => 1,
            'status' => 'active',
        ]);

        $this->assertSame('600.00000000', $bot->order_size);
    }

    public function test_create_for_user_enables_futures_scale_in_with_system_defaults(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = app(BotCreationService::class)->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Default Scale-In Bot',
            'description' => 'System-managed position scaling',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 50,
            'order_size' => 500,
            'leverage' => 10,
            'margin_mode' => 'isolated',
        ]);

        $this->assertTrue($bot->scale_in_enabled);
        $this->assertSame('percentage', $bot->scale_in_mode);
        $this->assertSame('10.00000000', $bot->scale_in_value);
        $this->assertSame(0, $bot->max_scale_ins);
        $this->assertNull($bot->max_position_margin);
        $this->assertSame('0.0000', $bot->scale_in_min_distance_percent);
        $this->assertSame(0, $bot->scale_in_cooldown_minutes);
    }

    public function test_create_for_user_enables_spot_scale_in_with_system_defaults(): void
    {
        $this->mockExchangePositionLookup(['ok' => true, 'data' => ['baseAmount' => 0]]);
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = app(BotCreationService::class)->createForUser($user, [
            'exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Spot Default Scale-In Bot',
            'description' => 'System-managed spot accumulation',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 100,
            'order_size' => 100,
            'leverage' => 1,
            'margin_mode' => null,
        ]);

        $this->assertTrue($bot->scale_in_enabled);
        $this->assertSame('percentage', $bot->scale_in_mode);
        $this->assertSame('10.00000000', $bot->scale_in_value);
        $this->assertSame(0, $bot->max_scale_ins);
        $this->assertNull($bot->max_position_margin);
        $this->assertSame('0.0000', $bot->scale_in_min_distance_percent);
        $this->assertSame(0, $bot->scale_in_cooldown_minutes);
        $this->assertSame(1, $bot->leverage);
        $this->assertNull($bot->margin_mode);
    }

    protected function mockExchangePositionLookup(array $positionResponse = ['data' => ['positionAmt' => 0]]): void
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn($positionResponse);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);

        $this->app->instance(ExchangeManager::class, $manager);
    }
}
