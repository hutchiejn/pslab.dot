<?php
/**
 * Phase 2 isolated math and position-scope smoke test, using the real
 * BotSlTpService::calculate*TriggerPrice methods without Laravel bootstrap,
 * a database, API credentials, or exchange traffic.
 *
 * Run from Application/: php tools/verify-sltp-phase2-offline.php
 */
namespace App\Models {
    class Bot {
        public string $symbol = 'AGTUSDT';
        public int $exchange_api_key_id = 7;
        public function __construct(public array $config = [], public int $id = 1, public ?int $targetId = null) {}
        public function getKey(): int { return $this->id; }
        public function executionTargetId(): ?int { return $this->targetId; }
    }
    class BotPosition {
        public function __construct(
            public int $bot_id,
            public ?int $bot_execution_target_id,
            public string $side,
            public string $type,
            public float $price_entry,
            public float $contracts = 1,
            public ?float $price_exit = null,
            public ?string $close_source = null,
            public int $leverage = 10,
            public ?string $execution_symbol = null,
            public ?int $execution_exchange_api_key_id = null,
        ) {}
    }
}
namespace {
    require __DIR__ . '/../app/Services/TradingBots/BotSlTpService.php';
}
namespace App\Services\TradingBots {
    class Phase2OfflineSlTpService extends BotSlTpService {
        public function __construct() {}
        public function resolveEffectiveConfiguration(\App\Models\Bot $bot, \App\Models\BotPosition $position): ?array {
            return $bot->config;
        }
        public function effectiveLeverage(\App\Models\Bot $bot, \App\Models\BotPosition $position): int {
            return $position->leverage;
        }
        public function scoped(\App\Models\Bot $bot, \App\Models\BotPosition $position): bool {
            return $this->positionIsInExecutionScope($bot, $position);
        }
    }
}
namespace {
    use App\Models\Bot;
    use App\Models\BotPosition;
    use App\Services\TradingBots\Phase2OfflineSlTpService;

    function assertPrice(?float $actual, float $expected, string $label): void {
        if ($actual === null || abs($actual - $expected) > 0.00000001) {
            throw new \RuntimeException("FAIL: {$label}: expected {$expected}, got " . var_export($actual, true));
        }
    }
    function assertBool(bool $actual, bool $expected, string $label): void {
        if ($actual !== $expected) {
            throw new \RuntimeException("FAIL: {$label}: expected " . ($expected ? 'true' : 'false'));
        }
    }

    $s = new Phase2OfflineSlTpService();
    $cases = 0;
    foreach (['long' => ['buy', 1], 'short' => ['sell', -1]] as $side => [$sideCode, $direction]) {
        $pos = new BotPosition(1, 20, $sideCode, $side, 50000, 1, leverage: 10);
        $bot = new Bot(['take_profit_type' => 'roi_percentage', 'take_profit_value' => 50], targetId: 20);
        assertPrice($s->calculateTpTriggerPrice($bot, $pos), 50000 * (1 + $direction * .05), "$side 50% TP ROI"); $cases++;
        $bot->config = ['stop_loss_type' => 'roi_percentage', 'stop_loss_value' => 50];
        assertPrice($s->calculateSlTriggerPrice($bot, $pos), 50000 * (1 - $direction * .05), "$side 50% SL ROI"); $cases++;
        $bot->config = ['take_profit_type' => 'percentage', 'take_profit_value' => 5];
        assertPrice($s->calculateTpTriggerPrice($bot, $pos), 50000 * (1 + $direction * .05), "$side 5% legacy market-price TP"); $cases++;
        $bot->config = ['stop_loss_type' => 'percentage', 'stop_loss_value' => 5];
        assertPrice($s->calculateSlTriggerPrice($bot, $pos), 50000 * (1 - $direction * .05), "$side 5% legacy market-price SL"); $cases++;
    }
    $bot = new Bot(['take_profit_type' => 'roi_percentage', 'take_profit_value' => 10], targetId: 20);
    $pos = new BotPosition(1, 20, 'buy', 'long', 0.02462, 609, leverage: 10);
    assertPrice($s->calculateTpTriggerPrice($bot, $pos), 0.0248662, 'AGT price precision 10% ROI 10x'); $cases++;
    $pos->leverage = 20;
    assertPrice($s->calculateTpTriggerPrice($bot, $pos), 0.0247431, 'per-exchange 20x ROI'); $cases++;
    assertBool($s->scoped($bot, $pos), true, 'same bot and target'); $cases++;
    assertBool($s->scoped(new Bot([], id: 2, targetId: 20), $pos), false, 'wrong bot'); $cases++;
    assertBool($s->scoped(new Bot([], id: 1, targetId: 21), $pos), false, 'wrong exchange target'); $cases++;
    $pos->execution_symbol = 'ETHUSDT';
    assertBool($s->scoped($bot, $pos), false, 'wrong execution symbol'); $cases++;
    $pos->execution_symbol = 'AGTUSDT';
    $pos->execution_exchange_api_key_id = 8;
    assertBool($s->scoped($bot, $pos), false, 'wrong execution exchange account'); $cases++;
    $pos->execution_exchange_api_key_id = 7;
    assertBool($s->scoped($bot, $pos), true, 'matching execution identity'); $cases++;
    $pos->close_source = 'bot_signal';
    assertBool($s->scoped($bot, $pos), false, 'closed position'); $cases++;
    echo "PASS: {$cases} isolated Phase 2 SL/TP checks using real pricing and scope methods. No database or exchange accessed.\n";
}
