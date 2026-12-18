<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class PublicBotPlanAccessPresentationTest extends TestCase
{
    public function test_admin_can_configure_all_or_selected_public_bot_plans(): void
    {
        $view = file_get_contents(
            resource_path('views/admin/bots/public-edit.blade.php')
        );

        foreach ([
            'Public Bot Plan Access',
            'name="public_access_scope"',
            'value="all"',
            'value="selected"',
            'name="public_access_plan_ids[]"',
            'Selected Plans Only',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }
    }

    public function test_admin_public_bot_save_form_uses_a_relative_action_and_csrf_protection(): void
    {
        $view = file_get_contents(
            resource_path('views/admin/bots/public-edit.blade.php')
        );

        $this->assertStringContainsString(
            "route('admin.trading-bots.public.update', \$bot, false)",
            $view
        );
        $this->assertStringContainsString('@csrf', $view);
        $this->assertStringContainsString('enctype="multipart/form-data"', $view);
    }

    public function test_marketplace_list_and_detail_enforce_plan_visibility_while_allowed_detail_displays_access(): void
    {
        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $partial = file_get_contents(
            resource_path('views/public-bots/partials/plan-access.blade.php')
        );

        $controller = file_get_contents(
            app_path('Http/Controllers/PublicBotController.php')
        );

        $bot = file_get_contents(
            app_path('Models/Bot.php')
        );

        $this->assertStringContainsString(
            'public-bots.partials.plan-access',
            $show
        );

        $this->assertStringContainsString(
            'Plan Access',
            $partial
        );

        $this->assertStringContainsString(
            'Available to all active subscription plans.',
            $partial
        );

        $this->assertStringContainsString(
            'Available only to the selected subscription plans below.',
            $partial
        );

        $this->assertStringContainsString(
            'scopeVisibleToMarketplacePlan(Builder $query, ?int $activePlanId)',
            $bot
        );

        $this->assertGreaterThanOrEqual(
            5,
            substr_count($controller, '->visibleToMarketplacePlan($activePlanId)')
        );

        $this->assertStringContainsString(
            'private function publicBot(string $slug, ?int $activePlanId): Bot',
            $controller
        );
    }

    public function test_marketplace_copy_is_enforced_at_entry_and_final_acceptance(): void
    {
        $publicController = file_get_contents(
            app_path('Http/Controllers/PublicBotController.php')
        );

        $acceptService = file_get_contents(
            app_path('Services/TradingBots/BotCopyAcceptService.php')
        );

        $policy = file_get_contents(
            app_path('Services/TradingBots/BotPlanAccessService.php')
        );

        $this->assertStringContainsString(
            '$planAccess->assertPublicBotAccessAllowed($user, $bot);',
            $publicController
        );

        $this->assertStringContainsString(
            '$share->source === BotShareService::SOURCE_MARKETPLACE',
            $acceptService
        );

        $this->assertStringContainsString(
            '$this->planAccess->assertPublicBotAccessAllowed($user, $parentBot);',
            $acceptService
        );

        $this->assertStringContainsString(
            'public function assertPublicBotAccessAllowed(User $user, Bot $bot): void',
            $policy
        );
    }
}
