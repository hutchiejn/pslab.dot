<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeLabelService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\ExchangeAccountIdentityService;
use App\Services\TradingBots\ExchangeAccountService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExchangeAccountMarketMutationSafetyTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_assigned_exchange_account_cannot_mutate_from_bitget_futures_to_bitget_spot(): void
    {
        $futures = $this->createExchange([
            'name' => 'Bitget Futures',
            'driver' => Exchange::DRIVER_BITGET_FUTURES,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $spot = $this->createExchange([
            'name' => 'Bitget Spot',
            'driver' => Exchange::DRIVER_BITGET_SPOT,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $futures, [
            'name' => 'Primary Bitget',
            'passphrase' => 'bitget-passphrase',
        ]);
        $bot = $this->createBot($user, $account);

        try {
            $this->makeService()->updateForUser($user, $account, [
                'exchange_id' => $spot->id,
                'name' => 'Primary Bitget',
                'description' => 'Attempted Futures to Spot mutation',
                'mode' => 'testnet',
                'api_key' => '',
                'api_secret' => '',
                'passphrase' => '',
                'allowed_symbols' => [],
            ]);

            $this->fail('Expected assigned exchange account market mutation to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exchange_id', $exception->errors());
            $this->assertStringContainsString(
                'already assigned to a bot',
                $exception->errors()['exchange_id'][0]
            );
        }

        $this->assertSame(
            (int) $futures->id,
            (int) DB::table('exchange_api_keys')->where('id', $account->id)->value('exchange_id')
        );
        $this->assertSame((int) $account->id, (int) $bot->fresh()->exchange_api_key_id);
    }

    public function test_assigned_exchange_account_can_still_update_safe_non_market_fields(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bitget Futures',
            'driver' => Exchange::DRIVER_BITGET_FUTURES,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Bitget',
            'description' => 'Original',
            'passphrase' => 'bitget-passphrase',
        ]);
        $this->createBot($user, $account);

        $updated = $this->makeService()->updateForUser($user, $account, [
            'exchange_id' => $exchange->id,
            'name' => 'Renamed Bitget Account',
            'description' => 'Safe metadata update',
            'mode' => 'testnet',
            'api_key' => '',
            'api_secret' => '',
            'passphrase' => '',
            'allowed_symbols' => [],
        ]);

        $this->assertSame('Renamed Bitget Account', $updated->name);
        $this->assertSame('Safe metadata update', $updated->description);
        $this->assertSame((int) $exchange->id, (int) $updated->exchange_id);
    }

    public function test_bot_detail_manual_open_gate_uses_spot_aware_margin_mode_service(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));

        $this->assertStringContainsString(
            '&& !app(BotMarginModeService::class)->requiresReview($bot)',
            $controller
        );
        $this->assertStringNotContainsString(
            '&& $bot->hasReviewedMarginMode()',
            $controller
        );
    }

    protected function makeService(): ExchangeAccountService
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('testConnection')->andReturn([
            'ok' => true,
            'data' => [
                ['accountAlias' => 'test-bitget-account'],
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);

        return new ExchangeAccountService(
            $manager,
            app(BotSettingsService::class),
            app(ExchangeSettingsService::class),
            app(ExchangeAccountIdentityService::class),
            app(ExchangeLabelService::class)
        );
    }
}