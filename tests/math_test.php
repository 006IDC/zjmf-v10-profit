<?php
use addon\six_profit\logic\{Money,Input,Costs};
$root=getenv('SIX_PACKAGE_ROOT')?:dirname(__DIR__).'/public/plugins/addon/six_profit';
foreach (['Input','Money','Options','Costs'] as $file) require $root.'/logic/'.$file.'.php';
function expectEqual($a,$b){
    if ($a!==$b) throw new RuntimeException(json_encode([$a,$b]));
}
function rejected($fn) {
    try { $fn(); } catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('invalid input accepted');
}
expectEqual(Money::input('65.01'),6501);
expectEqual(Money::input('0'),0);
rejected(static function(){ Money::input('0',true); });
rejected(static function(){ Money::input('1.005'); });
rejected(static function(){ Money::input('-20'); });
rejected(static function(){ Input::date('2026-02-29'); });
expectEqual(Money::margin(-1,0),'—');
expectEqual(Money::margin(3000,9000),'33.33%');
expectEqual(Money::split(100,[9=>1,10=>1,11=>1]),[9=>34,10=>33,11=>33]);
$lines=Money::items([
    ['id'=>1,'type'=>'host','amount'=>'120.00','host_id'=>101],
    ['id'=>2,'type'=>'host','amount'=>'80.00','host_id'=>102],
    ['id'=>3,'type'=>'addon_promo_code','amount'=>'-20.00','host_id'=>101]
],18000);
expectEqual($lines[1]['sales'],10000);
expectEqual($lines[1]['discount'],2000);
expectEqual($lines[2]['sales'],8000);
$refund=['refund_credit'=>'5.00','refund_gateway'=>'5.00','amount'=>'10.00'];
expectEqual(Money::refund($lines,['host_id'=>102]+$refund),[2=>1000]);
expectEqual(Money::refund($lines,['host_id'=>0]+$refund),[1=>556,2=>444]);
$agent=['agent'=>true,'upstream'=>[['amount'=>'88.00','profit'=>'88.00','state'=>'completed','upstream_order_id'=>1]]];
expectEqual(Costs::matchCost($agent,[]),[0,'upstream',0]);
$agent['upstream'][0]['state']='processing';
expectEqual(Costs::matchCost($agent,[]),null);
$rules=[
    ['id'=>3,'effective'=>501,'cycle'=>'月','new_cost'=>9900],
    ['id'=>2,'effective'=>300,'cycle'=>'','new_cost'=>6500,'renew_cost'=>5500],
    ['id'=>1,'effective'=>200,'cycle'=>'月','new_cost'=>7000,'renew_cost'=>null]
];
$line=['paid'=>500,'cycle'=>'月','agent'=>false];
expectEqual(Costs::matchCost(['kind'=>'new']+$line,$rules),[7000,'rule',1]);
expectEqual(Costs::matchCost(['kind'=>'renew']+$line,$rules),[5500,'rule',2]);
echo "PASS money, allocation, refund, dates, upstream, cycle and historical rules\n";
