<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotPositionsExchangeFilterSpacingContractTest extends TestCase
{
    public function test_positions_toolbar_has_separated_label_and_select_and_mobile_layout(): void
    {
        $source = file_get_contents(base_path('../assets/extra/css/bot-positions-table.css'));
        $built = file_get_contents(base_path('../assets/build/bot-show.min.css'));
        $publicBuild = file_get_contents(public_path('build/bot-show.min.css'));

        $this->assertStringContainsString('align-items: center; flex-wrap: wrap; column-gap: 24px; row-gap: 12px;', $source);
        $this->assertStringContainsString('justify-content: flex-end; gap: 16px; margin-left: auto;', $source);
        $this->assertStringContainsString('label { margin: 0;', $source);
        $this->assertStringContainsString('select { flex: 0 1 225px;', $source);
        $this->assertStringContainsString('width: 100%; justify-content: flex-start; gap: 12px; margin-left: 0;', $source);
        $this->assertStringContainsString('select { flex: 1 1 auto; max-width: none; min-width: 0; width: 100%;', $source);

        $this->assertStringContainsString('column-gap:24px;row-gap:12px;', $built);
        $this->assertStringContainsString('justify-content:flex-end;gap:16px;margin-left:auto;', $built);
        $this->assertStringContainsString('margin:0;font-size:12px;line-height:1.4;', $built);
        $this->assertSame($built, $publicBuild);
    }
}
