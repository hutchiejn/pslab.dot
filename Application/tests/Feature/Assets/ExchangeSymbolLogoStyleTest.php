<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class ExchangeSymbolLogoStyleTest extends TestCase
{
    public function test_exchange_symbol_logo_uses_solid_white_background_in_mirrored_assets(): void
    {
        foreach ($this->extraCssPaths() as $cssPath) {
            $css = file_get_contents($cssPath);

            $this->assertMatchesRegularExpression(
                '/\.bot-ui\s+\.exchange-symbol-logo\s*\{[^}]*background(?:-color)?:\s*#fff(?:fff)?\s*;/is',
                $css,
                $cssPath . ' must keep exchange symbol logos on a solid white background.'
            );

            $this->assertDoesNotMatchRegularExpression(
                '/\.bot-ui\s+\.exchange-symbol-logo\s*\{[^}]*background(?:-color)?:\s*rgba\(/is',
                $css,
                $cssPath . ' must not use a transparent background for exchange symbol logos.'
            );
        }
    }

    /**
     * @return array<int, string>
     */
    protected function extraCssPaths(): array
    {
        return [
            base_path('../assets/extra/css/extra.css'),
            public_path('assets/extra/css/extra.css'),
        ];
    }
}
