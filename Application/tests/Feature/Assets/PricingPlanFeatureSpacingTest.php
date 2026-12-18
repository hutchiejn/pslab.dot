<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class PricingPlanFeatureSpacingTest extends TestCase
{
    public function test_yearly_price_summary_uses_clear_dynamic_billing_and_savings_copy(): void
    {
        $view = file_get_contents(resource_path('views/partials/pricing/plan-cards.blade.php'));

        $this->assertStringContainsString("{{ \$yearlySaving ? 'month' : \$billingUnit }}", $view);
        $this->assertStringContainsString('Billed annually', $view);
        $this->assertStringContainsString("{{ priceSymbol(\$yearlySaving['annual_price']) }}/year", $view);
        $this->assertStringContainsString("You save {{ priceSymbol(\$yearlySaving['annual_savings']) }}/year", $view);
        $this->assertStringNotContainsString('Billed yearly', $view);
        $this->assertStringNotContainsString("{{ priceSymbol(\$yearlySaving['annual_price']) }} total", $view);
    }

    public function test_desktop_plan_features_do_not_stretch_their_grid_rows(): void
    {
        foreach ([
            base_path('../assets/extra/css/extra.css'),
            public_path('assets/extra/css/extra.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertMatchesRegularExpression(
                '/@media \(min-width: 768px\).*?\.pricing-static-cards \.plan-feature-list\s*\{\s*align-content:\s*start;/s',
                $css,
                $path . ' must keep short Monthly and Yearly feature lists packed at the top.'
            );
        }
    }

    public function test_shared_pricing_cards_keep_the_reference_savings_and_exchange_blocks(): void
    {
        $view = file_get_contents(resource_path('views/partials/pricing/plan-cards.blade.php'));
        $sourceCss = file_get_contents(base_path('../assets/landing/css/home.css'));
        $publicCss = file_get_contents(public_path('assets/landing/css/home.css'));

        $this->assertStringContainsString('class="plan-yearly-saving"', $view);
        $this->assertStringNotContainsString('plan-yearly-dot', $view);
        $this->assertStringContainsString('class="plan-price-main"', $view);
        $this->assertStringContainsString('class="plan-exchange-heading"', $view);
        $this->assertStringContainsString('class="plan-exchange-market"', $view);
        $this->assertStringContainsString('Supported exchanges', $view);
        $this->assertStringContainsString("groupBy('market_types')", $view);
        $this->assertStringContainsString("['spot' => 'Spot', 'futures' => 'Futures']", $view);
        $this->assertStringNotContainsString('class="plan-exchange-markets"', $view);
        $this->assertStringContainsString('@unless ($supportsMultiExchange)', $view);
        $this->assertStringContainsString('Plan limitations', $view);
        $this->assertStringContainsString("if (\$priceCents !== '00')", $view);

        $this->assertSame($sourceCss, $publicCss);
        $this->assertStringContainsString(
            ':is(html[data-theme="light"].psl-automation-home, html[data-theme="light"] .psl-automation-home)',
            $sourceCss
        );
        $this->assertMatchesRegularExpression('/\.plan-exchange-list\s*\{[^}]*display:\s*flex;[^}]*flex-wrap:\s*wrap;/s', $sourceCss);
        $this->assertStringContainsString('.plan-yearly-saving', $sourceCss);
        $this->assertMatchesRegularExpression(
            '/\.plan-price\s*\{[^}]*flex-direction:\s*column;[^}]*align-items:\s*flex-start;/s',
            $sourceCss
        );
        $this->assertMatchesRegularExpression(
            '/\.plan-yearly-saving\s*\{[^}]*align-self:\s*flex-start;/s',
            $sourceCss
        );
        $this->assertMatchesRegularExpression(
            '/html\[data-theme="light"\].*?\.plan-exchange-item\s*\{[^}]*background:\s*#fff !important;[^}]*color:\s*#202939;/s',
            $sourceCss
        );
        $this->assertMatchesRegularExpression(
            '/html\[data-theme="light"\].*?\.plan-exchange-market\s*\{[^}]*background:\s*#ede9fe;[^}]*color:\s*#5b21b6;/s',
            $sourceCss
        );
    }
}
