<?php

namespace Tests\Feature\TradingBots;

use Tests\TestCase;

class CopyTradePublicDisplayNameTest extends TestCase
{
    public function test_copy_trade_view_uses_public_title_for_public_parent_bot_display(): void
    {
        $view = str_replace(
            "\r\n",
            "\n",
            file_get_contents(resource_path('views/copy-trade/accept.blade.php'))
        );

        foreach ([
            '$parentBotDisplayName = $parentBot->is_public && filled($parentBot->public_title)',
            '? $parentBot->public_title',
            ': $parentBot->name;',
            "@section('title', 'Copy Trade - ' . \$parentBotDisplayName)",
            'Copy "{{ $parentBotDisplayName }}"',
            '{{ substr($parentBotDisplayName, 0, 1) }}',
            '{{ $parentBotDisplayName }}',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }
    }

    public function test_copy_trade_view_does_not_render_private_parent_name_directly(): void
    {
        $view = str_replace(
            "\r\n",
            "\n",
            file_get_contents(resource_path('views/copy-trade/accept.blade.php'))
        );

        $this->assertStringNotContainsString(
            'Copy "{{ $parentBot->name }}"',
            $view
        );

        $this->assertStringNotContainsString(
            '{{ substr($parentBot->name, 0, 1) }}',
            $view
        );

        $this->assertStringNotContainsString(
            '>{{ $parentBot->name }}</strong>',
            $view
        );
    }
}