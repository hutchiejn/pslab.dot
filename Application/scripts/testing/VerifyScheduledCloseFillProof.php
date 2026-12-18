<?php
// Isolated proof smoke test; does not need Laravel or touch any account.
namespace App\Models {
    class BotOrderExecution {
        public function __construct(public string $client_order_id, public string $exchange_order_id, public string $requested_quantity) {}
    }
}
namespace {
    require dirname(__DIR__, 2) . '/app/Services/TradingBots/BotCloseFillProof.php';
    $order = new \App\Models\BotOrderExecution('pslcl91b8ac3a540d1d2b7056caee23b', '1496681706642931713', '0.030000000000');
    $data = ['order_status'=>'FILLED','executed_qty'=>0.03,'price_exit'=>2440.99,'net_pnl'=>-0.31687436,
        'client_order_id'=>$order->client_order_id,'exchange_order_id'=>$order->exchange_order_id];
    $response = ['ok'=>true,'status'=>'success','data'=>$data];
    $verify = static fn(array $r) => \App\Services\TradingBots\BotCloseFillProof::verify($order,$r);
    if (($verify($response)['net_pnl'] ?? null) !== -0.31687436) throw new \RuntimeException('Valid Bitget proof rejected');
    foreach ([
        ['client_order_id','different'], ['exchange_order_id','different'],
        ['order_status','PARTIALLY_FILLED'], ['executed_qty',0.02],
        ['price_exit',null], ['net_pnl',null], ['net_pnl','NaN'],
    ] as [$field,$value]) {
        $bad=$response;$bad['data'][$field]=$value;
        if ($verify($bad)!==null) throw new \RuntimeException('Unsafe proof accepted: '.$field);
    }
    $key='close:'.hash('sha256', 'reference:scheduled-action:11:bot:11:leg:close:target:20');
    if ('pslcl'.substr(hash('sha256',$key),0,27) !== $order->client_order_id) {
        throw new \RuntimeException('Original Schedule #11 key does not match order #175 client ID');
    }
    echo "PASS: exact order identity, full fill, exit price, signed net PnL and seven mismatch rejections.\n";
}
