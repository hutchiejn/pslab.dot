<?php
require __DIR__ . '/../../app/Services/TradingBots/ManualCoinPhase3ExactPricePolicy.php';
require __DIR__ . '/../../app/Services/TradingBots/ManualCoinPhase3ReversalEvidenceGate.php';
use App\Services\TradingBots\ManualCoinPhase3ExactPricePolicy as Policy;
use App\Services\TradingBots\ManualCoinPhase3ReversalEvidenceGate as Gate;
$p = new Policy(); $g = new Gate($p); $checks=0;
$assert=function (bool $condition, string $message) use (&$checks) {if (!$condition) throw new RuntimeException($message); $checks++;};
$x=$p->compile('long','50000','0.002','49000','52000','51000');
$assert($x['base_quantity']==='0.00200000','qty');
$assert($x['exit_side']==='sell','side');
$assert($x['reduce_only']===true,'reduce');
$assert($x['exchange_orders_enabled']===false,'send');
$x=$p->compile('short','50000','0.002','52000','49000','51000');
$assert($x['exit_side']==='buy','short');
$invalid=[
 ['long','10','1','11','12','11.5'],
 ['long','10','1','9','8','9.5'],
 ['short','10','1','9','8','9.5'],
 ['short','10','1','11','12','10.5'],
 ['long','10','1','9','12','9'],
 ['short','10','1','12','9','9'],
 ['long','10','1','9.000000001',null,'10'],
 ['long','10','1e-3','9',null,'10'],
 ['long','10',1.0,'9',null,'10'],
 ['long','10','0','9',null,'10'],
 ['long','0','1','9',null,'10'],
 ['long','10','1','-9',null,'10'],
 ['long','10','1',null,null,'10'],
 ['spot','10','1','9',null,'10'],
 ['long','10','1','9',null,null],
];
foreach ($invalid as $i=>$args) {try {$p->compile(...$args);throw new RuntimeException("Unexpected valid invalid-case $i");}catch(DomainException) {$checks++;}}
$e=['driver'=>'binance_futures','account_id'=>'23','symbol'=>'BTCUSDT','position_id'=>'12','client_order_id'=>'mc-a-c-123','side'=>'sell','reduce_only'=>true,'quantity_base'=>'2.00000000'];
$c=['driver'=>'binance_futures','account_id'=>'23','symbol'=>'BTCUSDT','position_id'=>'12','client_order_id'=>'mc-a-c-123','side'=>'sell','reduce_only'=>true,'order_type'=>'market','status'=>'FILLED','native_order_id'=>'native-123','filled_quantity_base'=>'2','observed_at_ms'=>100];
$f=['driver'=>'binance_futures','account_id'=>'23','symbol'=>'BTCUSDT','position_id'=>'12','position_quantity_base'=>'0','position_mode'=>'one_way','margin_mode'=>'isolated','observed_at_ms'=>101];
$r=$g->inspect($e,$c,$f);$assert($r['structure_consistent']===true,'structure');$assert($r['opening_leg_authorized']===false,'gate');
$mutations=[['close','driver','bybit_futures'],['flat','account_id','24'],['flat','symbol','ETHUSDT'],['close','client_order_id','other'],['close','native_order_id',null],['close','status','PARTIALLY_FILLED'],['close','filled_quantity_base','1.99999999'],['close','side','buy'],['close','reduce_only',false],['flat','position_quantity_base','0.00000001'],['flat','position_mode','hedge'],['flat','margin_mode','cross'],['flat','observed_at_ms',100],['flat','position_quantity_base',0.0]];
foreach($mutations as [$part,$field,$value]) {$ec=$e;$cc=$c;$fc=$f;if($part==='expected')$ec[$field]=$value; if($part==='close')$cc[$field]=$value;if($part==='flat')$fc[$field]=$value;$res=$g->inspect($ec,$cc,$fc);$assert($res['structure_consistent']===false,"bad $part $field");$assert($res['opening_leg_authorized']===false,'hard gate');}
try{$g->releaseOpeningLeg();throw new RuntimeException('Unexpected OPEN release');}catch(LogicException){$checks++;}
echo "PASS: Phase3 standalone safety behavior {$checks}/{$checks}\n";
