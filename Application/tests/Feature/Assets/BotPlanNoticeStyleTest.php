<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotPlanNoticeStyleTest extends TestCase
{
    public function test_feature_changes_notice_is_the_only_plan_notice_in_the_user_layout(): void
    {
        $layout = file_get_contents(resource_path('views/user/layouts/app.blade.php'));
        $notice = file_get_contents(resource_path('views/user/includes/feature-changes-notice.blade.php'));
        $routes = file_get_contents(base_path('routes/web.php'));

        $noticePosition = strpos($layout, "@include('user.includes.feature-changes-notice'");
        $contentPosition = strpos($layout, "@yield('content')");

        $this->assertSame(1, substr_count($layout, "@include('user.includes.feature-changes-notice'"));
        $this->assertNotFalse($noticePosition);
        $this->assertNotFalse($contentPosition);
        $this->assertLessThan($contentPosition, $noticePosition);
        $this->assertStringContainsString("request()->routeIs('user.dashboard.index')", $layout);
        $this->assertStringContainsString("request()->routeIs('user.bots.*')", $layout);
        $this->assertStringContainsString("request()->routeIs('user.exchange-accounts.*')", $layout);
        $this->assertStringNotContainsString("@include('user.includes.bot-plan-notice')", $layout);
        $this->assertStringNotContainsString('bot_plan_notice', $layout);
        $this->assertStringNotContainsString("Route::post('bot-plan-notice/dismiss'", $routes);

        $this->assertStringContainsString('feature-changes-notice', $notice);
        $this->assertStringContainsString('bot-plan-notice__status-icon', $notice);
        $this->assertStringContainsString('bot-plan-notice__primary-action', $notice);
        $this->assertStringContainsString('bot-plan-notice__upgrade', $notice);
        $this->assertStringContainsString('current_plan.summary', $notice);

        foreach ($this->mainCssPaths() as $cssPath) {
            $css = file_get_contents($cssPath);

            $this->assertStringContainsString('grid-template-columns: minmax(0, 1fr) 200px;', $css);
            $this->assertStringContainsString('.bot-plan-notice__status-icon', $css);
            $this->assertStringContainsString('.bot-plan-notice__primary-action', $css);
            $this->assertStringContainsString('border-radius: 6px;', $css);
        }
    }

    /**
     * @return array<int, string>
     */
    protected function mainCssPaths(): array
    {
        return [
            base_path('../assets/main/css/app.css'),
            public_path('assets/main/css/app.css'),
        ];
    }
}
