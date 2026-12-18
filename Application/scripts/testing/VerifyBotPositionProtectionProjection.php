<?php
// Dependency-free projection smoke test. PHPUnit exercises the real SL/TP service on Windows.
namespace App\Models {
    class Bot { public bool $sl_tp_active = false; public ?string $stop_loss_type = null; public float $stop_loss_value = 0; }
    class BotPosition {
        public int $id = 0;
        public ?array $sl_tp_config = null;
        public ?float $price_exit = null;
        public ?string $close_source = null;
        public string $type = 'long';
        public float $price_entry = 2455.99;
    }
}
namespace App\Services\TradingBots {
    use App\Models\Bot;
    use App\Models\BotPosition;
    class BotSlTpService {
        public function resolveEffectiveConfiguration(Bot $bot, BotPosition $position): ?array {
            if ($position->sl_tp_config !== null) {
                $config = $position->sl_tp_config;
                return [
                    'source' => $config['source'] ?? 'scheduled_action',
                    'stop_loss_type' => $config['stop_loss']['type'] ?? null,
                    'stop_loss_value' => $config['stop_loss']['value'] ?? null,
                    'take_profit_type' => $config['take_profit']['type'] ?? null,
                    'take_profit_value' => $config['take_profit']['value'] ?? null,
                ];
            }
            return $bot->sl_tp_active ? ['source' => 'bot', 'stop_loss_type' => $bot->stop_loss_type,
                'stop_loss_value' => $bot->stop_loss_value, 'take_profit_type' => null,
                'take_profit_value' => null] : null;
        }
        public function calculateSlTriggerPrice(Bot $bot, BotPosition $position): ?float {
            $e = $this->resolveEffectiveConfiguration($bot, $position);
            return $e['stop_loss_type'] === 'percentage' ? round($position->price_entry *
                ($position->type === 'short' ? 1 + $e['stop_loss_value'] / 100 : 1 - $e['stop_loss_value'] / 100), 8) : null;
        }
        public function calculateTpTriggerPrice(Bot $bot, BotPosition $position): ?float {
            $e = $this->resolveEffectiveConfiguration($bot, $position);
            return $e['take_profit_type'] === 'percentage' ? round($position->price_entry *
                ($position->type === 'short' ? 1 - $e['take_profit_value'] / 100 : 1 + $e['take_profit_value'] / 100), 8) : null;
        }
    }
    require __DIR__ . '/../../app/Services/TradingBots/BotPositionProtectionViewService.php';
}
namespace {
    use App\Models\Bot;
    use App\Models\BotPosition;
    use App\Services\TradingBots\BotPositionProtectionViewService;
    use App\Services\TradingBots\BotSlTpService;
    function check(bool $value, string $message): void { if (!$value) throw new \RuntimeException($message); }
    $bot = new Bot();
    $service = new BotPositionProtectionViewService(new BotSlTpService());
    $positions = [];
    for ($i=1; $i<=7; $i++) {
        $p = new BotPosition(); $p->id=100+$i;
        $p->sl_tp_config=['source'=>'scheduled_action','stop_loss'=>['type'=>'percentage','value'=>$i],'take_profit'=>null];
        $positions[]=$p;
    }
    $values=$service->forPositions($bot,$positions);
    check(count($values)===7,'no arbitrary 4-target limit');
    check($values[101]['stop_loss']['label']==='1%','SL percentage visible');
    check(abs($values[101]['stop_loss']['trigger_price'] - 2431.4301)<0.00000001,'SL trigger from evaluator');
    check($values[101]['take_profit']===null,'TP remains disabled');
    $positions[0]->close_source='scheduled_action';
    $history=$service->forPosition($bot,$positions[0]);
    check($history['historical']===true,'historical setting retained');
    $positions[0]->sl_tp_config=null;
    $bot->sl_tp_active=true; $bot->stop_loss_type='percentage'; $bot->stop_loss_value=10;
    $unknown=$service->forPosition($bot,$positions[0]);
    check($unknown['status']==='not_recorded','no historical fallback to current bot settings');
    $positions[0]->close_source=null;
    $inherited=$service->forPosition($bot,$positions[0]);
    check($inherited['source']==='Current bot settings','open position uses effective bot fallback');
    $root=dirname(__DIR__,2);
    $view=file_get_contents($root.'/resources/views/user/bots/show.blade.php');
    $css=file_get_contents($root.'/../assets/extra/css/bot-positions-table.css');
    foreach(['data-bot-position-protection', 'data-bot-position-protection-details', 'monitoring unverified', '<th scope="col">SL / TP</th>'] as $token) check(str_contains($view,$token), 'view marker: '.$token);
    check(str_contains($css,"'protection protection'"),'responsive style marker');
    echo "PASS: seven-target protection projection, SL/TP snapshot, historical safety, open fallback, UI markers\n";
}
