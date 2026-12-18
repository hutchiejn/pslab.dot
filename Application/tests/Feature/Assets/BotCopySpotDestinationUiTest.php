<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotCopySpotDestinationUiTest extends TestCase
{
    public function test_copy_page_exposes_destination_market_metadata(): void
    {
        $view = file_get_contents(
            resource_path('views/copy-trade/accept.blade.php')
        );

        foreach ([
            'id="copyExchangeAccount"',
            'data-market-type="{{ $account->exchange?->isSpotMarket() ? \'spot\' : \'futures\' }}"',
            'data-copy-target-card data-account-id="{{ $account->id }}"',
            'name="execution_target_configs[{{ $account->id }}][leverage]"',
            'Spot accounts use fixed 1x leverage.',
            'id="copyMarginModeGroup"',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }
    }

    public function test_spot_destination_forces_one_x_and_hides_futures_only_ui(): void
    {
        $view = file_get_contents(
            resource_path('views/copy-trade/accept.blade.php')
        );

        foreach ([
            "@if (\$marketKind === 'spot')",
            '<input type="hidden" name="execution_target_configs[{{ $account->id }}][leverage]" value="1" @disabled(!$targetSelected)>',
            'field.disabled = !selected;',
            "marginModeGroup.classList.add('d-none');",
            "parentMarginReviewWarning.classList.add('d-none');",
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }

        $this->assertStringNotContainsString(
            "{{ \$parentBotNeedsMarginReview ? 'disabled' : '' }}",
            $view
        );
    }

    public function test_backend_contains_strict_spot_leverage_and_short_entry_guards(): void
    {
        $acceptService = file_get_contents(
            app_path('Services/TradingBots/BotCopyAcceptService.php')
        );

        $copyExecution = file_get_contents(
            app_path('Services/TradingBots/BotCopyTradeExecutionService.php')
        );
        $targets = file_get_contents(app_path('Services/TradingBots/BotExecutionTargetService.php'));
        $this->assertStringContainsString('Spot execution targets must use 1x leverage.', $targets);
        $this->assertStringContainsString('$this->executionTargets->resolveInvestmentConfigurations(', $acceptService);

        foreach ([
            "\$isSpot ? 'oneway' : \$lockedParentBot->bot_type",
            'if ($parentIsSpot && !$isSpot)',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $acceptService);
        }

        $this->assertStringNotContainsString(
            'if ($parentIsSpot !== $isSpot)',
            $acceptService
        );

        $this->assertStringContainsString(
            'Spot copy skipped a Futures short entry',
            $copyExecution
        );
    }
}
