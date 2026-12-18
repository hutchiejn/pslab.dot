<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $article = DB::table('blog_articles')
                ->where('slug', 'tradingview-integration-tutorial')
                ->where('lang', 'en')
                ->lockForUpdate()
                ->first(['id', 'content']);

            if (!$article) {
                return;
            }

            $originalBlocks = [];
            foreach ($this->originalCode() as $code) {
                $originalBlocks[$this->normalize($code)] = '<pre tabindex="0"><code>'.$code.'</code></pre>';
            }

            // The editor flattened these snippets into plain paragraphs. Restore only exact
            // text matches after normalizing whitespace so editorial edits are preserved.
            $content = preg_replace_callback(
                '~<p\b[^>]*>([^<]*)</p>~i',
                fn (array $paragraph): string => $originalBlocks[$this->normalize($paragraph[1])] ?? $paragraph[0],
                $article->content,
            );

            if ($content !== null && $content !== $article->content) {
                DB::table('blog_articles')->where('id', $article->id)->update(['content' => $content]);
            }
        });
    }

    public function down(): void
    {
        // Preserve the repaired article when rolling back unrelated application changes.
    }

    private function normalize(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $whitespaceOutsideQuotes = <<<'REGEX'
~"(?:[^"\\]|\\.)*"(*SKIP)(*F)|[\s\p{Z}]+~u
REGEX;

        return trim(preg_replace($whitespaceOutsideQuotes, ' ', $decoded) ?? $decoded);
    }

    private function originalCode(): array
    {
        return [
            <<<'CODE'
//@version=6
strategy("PSLAB EMA Starter - Long Only", overlay = true, pyramiding = 0)

int fastLength = input.int(9, "Fast EMA", minval = 1)
int slowLength = input.int(21, "Slow EMA", minval = 2)
float fastEma = ta.ema(close, fastLength)
float slowEma = ta.ema(close, slowLength)

bool longEntry = barstate.isconfirmed and ta.crossover(fastEma, slowEma) and strategy.position_size == 0
bool longExit = barstate.isconfirmed and ta.crossunder(fastEma, slowEma) and strategy.position_size > 0

if longEntry
    strategy.entry("Long", strategy.long, alert_message = "Action: Long Entry")

// Reversal bot + stay flat: change this alert message to "Action: Long Exit Only".
if longExit
    strategy.close("Long", alert_message = "Action: Long Exit")

plot(fastEma, "Fast EMA")
plot(slowEma, "Slow EMA")
CODE,
            <<<'CODE'
//@version=6
indicator("PSLAB EMA Alert Starter - Long Only", overlay = true)

int fastLength = input.int(9, "Fast EMA", minval = 1)
int slowLength = input.int(21, "Slow EMA", minval = 2)
float fastEma = ta.ema(close, fastLength)
float slowEma = ta.ema(close, slowLength)

bool longEntry = barstate.isconfirmed and ta.crossover(fastEma, slowEma)
bool longExit = barstate.isconfirmed and ta.crossunder(fastEma, slowEma)

alertcondition(longEntry, "PSLAB Long Entry", "PSLAB Long Entry")
alertcondition(longExit, "PSLAB Long Exit", "PSLAB Long Exit")

plot(fastEma, "Fast EMA")
plot(slowEma, "Slow EMA")
CODE,
            <<<'CODE'
{
  "format": "tradingview_native_v1",
  "alert_id": "native-long-entry-@{{timenow}}",
  "timestamp": "@{{timenow}}",
  "symbol": "@{{ticker}}",
  "action": "open",
  "position_type": "long",
  "webhook_id": "YOUR_BOT_WEBHOOK_ID"
}
CODE,
            <<<'CODE'
{
  "format": "tradingview_native_v1",
  "alert_id": "native-connection-test-001",
  "timestamp": "CURRENT_ISO_TIMESTAMP",
  "symbol": "YOUR_BOT_SYMBOL",
  "action": "test",
  "webhook_id": "YOUR_BOT_WEBHOOK_ID"
}
CODE,
        ];
    }
};
