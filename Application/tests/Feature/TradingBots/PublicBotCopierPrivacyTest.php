<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\User;
use App\Services\TradingBots\PublicBotCopierService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PublicBotCopierPrivacyTest extends TestCase
{
    public function test_public_presenter_returns_only_masked_allow_listed_fields(): void
    {
        $user = new User([
            'firstname' => 'Ronard',
            'lastname' => 'Cauba',
            'email' => 'arnold@gmail.com',
        ]);

        $exchange = new Exchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'logo_url' => 'https://example.test/binance.png',
        ]);
        $exchangeApiKey = new ExchangeApiKey();
        $exchangeApiKey->setRelation('exchange', $exchange);
        $childBot = new Bot([
            'cumulative_pnl' => -12.345,
            'leverage' => 10,
        ]);
        $childBot->setRelation('exchangeApiKey', $exchangeApiKey);

        $copier = new BotCopier([
            'initial_margin' => 150,
            'started_at' => '2026-08-14 09:00:00',
        ]);
        $copier->setRelation('copier', $user);
        $copier->setRelation('childBot', $childBot);

        $public = app(PublicBotCopierService::class)->present($copier);

        $this->assertSame([
            'masked_username',
            'masked_email',
            'exchange_name',
            'exchange_logo_url',
            'market_type',
            'initial_margin',
            'leverage',
            'total_copied_pnl',
            'started_at',
        ], array_keys($public));
        $this->assertSame('Ro***', $public['masked_username']);
        $this->assertSame('ar**@gmail.com', $public['masked_email']);
        $this->assertSame('Binance', $public['exchange_name']);
        $this->assertSame('https://example.test/binance.png', $public['exchange_logo_url']);
        $this->assertSame('Futures', $public['market_type']);
        $this->assertSame(150.0, $public['initial_margin']);
        $this->assertSame(10, $public['leverage']);
        $this->assertSame(-12.35, $public['total_copied_pnl']);

        $serialized = json_encode($public, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Ronard', $serialized);
        $this->assertStringNotContainsString('Cauba', $serialized);
        $this->assertStringNotContainsString('arnold@gmail.com', $serialized);
    }

    public function test_masking_fails_closed_for_short_or_invalid_identity_values(): void
    {
        $service = app(PublicBotCopierService::class);

        $this->assertSame('a**@example.com', $service->maskEmail('a@example.com'));
        $this->assertSame('Hidden', $service->maskEmail('not-an-email'));
        $this->assertSame('Anonymous', $service->maskUsername(null));
    }

    public function test_public_presenter_labels_spot_copier_market(): void
    {
        $exchange = new Exchange([
            'name' => 'Bybit Spot',
            'driver' => Exchange::DRIVER_BYBIT_SPOT,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);
        $exchangeApiKey = new ExchangeApiKey();
        $exchangeApiKey->setRelation('exchange', $exchange);
        $childBot = new Bot();
        $childBot->setRelation('exchangeApiKey', $exchangeApiKey);

        $copier = new BotCopier();
        $copier->setRelation('childBot', $childBot);

        $public = app(PublicBotCopierService::class)->present($copier);

        $this->assertSame('Bybit', $public['exchange_name']);
        $this->assertSame('Spot', $public['market_type']);
    }
    public function test_public_copiers_endpoint_is_named_and_rate_limited(): void
    {
        $route = Route::getRoutes()->getByName('public-bots.copiers');

        $this->assertNotNull($route);
        $this->assertSame('marketplace/{slug}/copiers', trim($route->uri(), '/'));
        $this->assertContains('throttle:30,1', $route->gatherMiddleware());
    }

    public function test_copier_pnl_values_use_profit_and_loss_colors_while_zero_stays_neutral(): void
    {
        $copiers = new LengthAwarePaginator(
            collect([12.5, -3.25, 0])->map(fn (float $pnl): array => [
                'masked_username' => 'Co***',
                'masked_email' => 'co**@example.com',
                'exchange_name' => 'Binance',
                'exchange_logo_url' => null,
                'market_type' => 'Futures',
                'initial_margin' => 100,
                'leverage' => 10,
                'total_copied_pnl' => $pnl,
                'started_at' => 'Aug 30, 2026',
            ]),
            3,
            10
        );

        $html = view('public-bots.partials.copiers-list', compact('copiers'))->render();

        $this->assertMatchesRegularExpression('/class="fw-bold is-profit"\s*>\s*\+12\.50 USDT/', $html);
        $this->assertMatchesRegularExpression('/class="fw-bold is-loss"\s*>\s*-3\.25 USDT/', $html);
        $this->assertMatchesRegularExpression('/class="fw-bold"\s*>\s*0\.00 USDT/', $html);
    }

    public function test_public_templates_and_response_contract_exclude_raw_copier_fields(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/PublicBotController.php'));
        $partial = file_get_contents(resource_path('views/public-bots/partials/copiers-list.blade.php'));

        foreach ([
            "'Cache-Control' => 'private, no-store, max-age=0'",
            "'X-Robots-Tag' => 'noindex, nofollow'",
            "view('public-bots.partials.copiers-list'",
        ] as $required) {
            $this->assertStringContainsString($required, $controller);
        }

        foreach ([
            'copier_user_id',
            'child_bot_id',
            'child_bot_hash',
            'share_id',
            "['copier_email']",
            "['copier_name']",
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $partial);
        }

        $this->assertStringContainsString("['masked_username']", $partial);
        $this->assertStringContainsString("['masked_email']", $partial);
        $this->assertStringContainsString("['exchange_name']", $partial);
        $this->assertStringContainsString("['exchange_logo_url']", $partial);
        $this->assertStringContainsString("['market_type']", $partial);
        $this->assertStringContainsString('referrerpolicy="no-referrer"', $partial);
        $this->assertStringContainsString("['initial_margin']", $partial);
        $this->assertStringContainsString("['leverage']", $partial);
        $this->assertStringContainsString("['total_copied_pnl']", $partial);
        $this->assertStringContainsString('<th>PNL</th>', $partial);
    }
}
