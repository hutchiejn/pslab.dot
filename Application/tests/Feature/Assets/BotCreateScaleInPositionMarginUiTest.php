<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotCreateScaleInPositionMarginUiTest extends TestCase
{
    public function test_scale_in_configuration_is_absent_from_bot_creation_and_edit(): void
    {
        $view = str_replace("\r\n", "\n", file_get_contents(resource_path('views/user/bots/create.blade.php')));
        $show = str_replace("\r\n", "\n", file_get_contents(resource_path('views/user/bots/show.blade.php')));

        $this->assertStringNotContainsString('id="scaleInSection"', $view);
        $this->assertStringNotContainsString('name="scale_in_enabled"', $view);
        $this->assertStringNotContainsString('name="scale_in_mode"', $view);
        $this->assertStringNotContainsString('name="scale_in_value"', $view);
        $this->assertStringNotContainsString('name="max_scale_ins"', $view);
        $this->assertStringNotContainsString('name="max_position_margin"', $view);
        $this->assertStringNotContainsString('name="scale_in_min_distance_percent"', $view);
        $this->assertStringNotContainsString('name="scale_in_cooldown_minutes"', $view);
        $this->assertStringNotContainsString('data-review="scale-in"', $view);
        $this->assertStringContainsString('id="botScaleInModal"', $show);
        $this->assertStringContainsString('Investment Percentage', $show);
        $this->assertStringContainsString('Margin Percentage', $show);
    }

    public function test_new_bot_scale_in_defaults_are_owned_by_the_service(): void
    {
        $service = file_get_contents(app_path('Services/TradingBots/BotCreationService.php'));
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));

        $this->assertStringContainsString('DEFAULT_SCALE_IN_PERCENTAGE = 10.0', $service);
        $this->assertStringContainsString("'scale_in_enabled' => true", $service);
        $this->assertStringContainsString("'scale_in_mode' => 'percentage'", $service);
        $this->assertStringContainsString("'max_scale_ins' => 0", $service);
        $this->assertStringContainsString("'max_position_margin' => null", $service);
        $this->assertStringContainsString("'_scale_in_system_defaults' => true", $service);
        $this->assertStringNotContainsString("'scale_in_enabled' => ['nullable', 'boolean']", $controller);
    }

    public function test_scale_in_is_enabled_by_default_for_existing_supported_bots(): void
    {
        $settingsMigration = file_get_contents(database_path('migrations/2026_08_31_000001_add_scale_in_settings_to_bots_table.php'));
        $enableMigration = file_get_contents(database_path('migrations/2026_09_01_000001_enable_scale_in_by_default.php'));

        $this->assertStringContainsString("scale_in_enabled')->default(true)", $settingsMigration);
        $this->assertStringContainsString("\$bots->update(['scale_in_enabled' => true]);", $enableMigration);
        $this->assertStringContainsString("where('bot_histories.name', 'scale_in_protection_degraded')", $enableMigration);
    }

    public function test_public_bot_create_asset_mirrors_canonical_source(): void
    {
        $this->assertSame(
            hash_file('sha256', base_path('../assets/extra/js/bot-create.js')),
            hash_file('sha256', public_path('assets/extra/js/bot-create.js'))
        );
    }
}
