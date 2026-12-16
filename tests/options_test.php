<?php
use addon\six_profit\logic\{Options,Costs,Workbook,CostSheet};
$root=getenv('SIX_PACKAGE_ROOT')?:dirname(__DIR__).'/public/plugins/addon/six_profit';
foreach (['Input','Money','Options','Costs','Workbook','CostSheet'] as $name) require $root.'/logic/'.$name.'.php';
function same($a,$b) { if ($a!==$b) throw new RuntimeException(json_encode([$a,$b])); }
$cloud=Options::cloud(['memory_unit'=>'MB','cpu'=>['value'=>4],'memory'=>['value'=>8192],
    'system_disk'=>['value'=>30],'data_disk'=>[['value'=>10],['value'=>20]],'bw'=>['value'=>100]],'GB');
$prices=['base'=>1000,'cloud.cpu'=>500,'cloud.memory'=>200,'cloud.system_disk'=>20,'cloud.data_disk'=>10,'cloud.bw'=>5];
$rules=[];
foreach ($prices as $k=>$c) {
    $rules[]=['id'=>count($rules)+1,'option_key'=>$k,'option_label'=>$k,'new_cost'=>$c,'effective'=>1,'cycle'=>''];
}
$line=['cycle'=>'月','paid'=>5,'kind'=>'new','agent'=>false,'quantities'=>$cloud];
same(Costs::matchCost($line,$rules)[0],6000);
same(Costs::matchCost($line,array_slice($rules,1)),null);
unset($line['quantities']['cloud.cpu']);
same(Costs::matchCost($line,$rules),null);
$rules=[['id'=>9,'option_key'=>'sub.2.3','new_cost'=>0,'cycle'=>'月','effective'=>2],
    ['id'=>8,'option_key'=>'sub.2.3','new_cost'=>800,'renew_cost'=>400,'cycle'=>'','effective'=>1],
    ['id'=>7,'option_key'=>'leaf.4.2','new_cost'=>100,'renew_cost'=>50,'cycle'=>'','effective'=>1],
    ['id'=>6,'option_key'=>'qty.3','new_cost'=>150,'renew_cost'=>100,'cycle'=>'','effective'=>1],
    ['id'=>1,'new_cost'=>2000,'renew_cost'=>1800,'cycle'=>'','effective'=>1]];
$line['quantities']=['sub.2.3'=>1,'qty.3'=>6,'leaf.4.2'=>2];
same(Costs::matchCost($line,$rules)[0],3100);
$line['kind']='renew';
same(Costs::matchCost($line,$rules)[0],2900);
$line['quantities']=['group.2'=>true,'sub.2.5'=>1,'qty.3'=>2,'group.4'=>true,'leaf.4.1'=>4];
same(Costs::matchCost($line,$rules)[0],2000);
$fields=['product_id'=>'商品ID','product_name'=>'商品名称','option_key'=>'项目编码','option_label'=>'成本项目',
        'cycle'=>'计费周期','new_cost'=>'新购单位成本','renew_cost'=>'续费单位成本','effective'=>'生效日期'];
$row=array_combine(array_keys($fields),['3','测试商品','qty.3','附加容量 / GB','月','0','2.51','2026-12-16']);
$book=Workbook::download([$row,['product_id'=>'3']],$fields,'成本导入模板');
same(CostSheet::read($book['base64']),[2=>$row]);
foreach ([$book['base64'].'!!',base64_encode('other'),Workbook::download([])['base64']] as $bad) {
    try { CostSheet::read($bad); throw new RuntimeException('invalid import accepted'); }
    catch (InvalidArgumentException $e) {}
}
echo "PASS configured options, zero override, renewal, missing data, MB conversion, XLSX round trip\n";

$original=['configoption'=>[1=>[3,4],2=>0],'cpu'=>4,'memory'=>4096,'memory_unit'=>'MB',
    'data_disk'=>[['size'=>20],['size'=>5]],'system_disk'=>['size'=>30],'bw'=>100];
$qty=Options::initial($original,['sub.1.4','qty.2','qty.3']);
same($qty['qty.2'],0);
same($qty['sub.1.4'],1);
same(isset($qty['qty.3']),false);
same($qty['cloud.memory'],'4.0000000000');
same($qty['cloud.data_disk'],'25');
same(Options::initial(['cpu'=>2,'memory'=>4096],[]),['cloud.cpu'=>'2']);
same(Options::initial(['recommend_config_id'=>3,'cpu'=>4],[]),[]);
same(Options::initial(['configoption'=>[1=>[4,4]]],['sub.1.4']),[]);
same(Options::initial(['configoption'=>[1=>-1]],['qty.1']),[]);
echo "PASS V10 initial options, invalid values, explicit MB and disks, package fallback\n";
