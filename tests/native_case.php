<?php
// Run only on a disposable 10.7.5 sample installation with the test request adapter.
use think\facade\Db;
use addon\six_profit\logic\Schema;
if (!defined('SIX_DISPOSABLE_DB') || SIX_DISPOSABLE_DB!==true || PHP_SAPI!=='cli') exit(1);
function result($m,$p=[]) {
    $r=api($m,$p);
    check($r['status']===200,$m.' '.json_encode($r,JSON_UNESCAPED_UNICODE));
    return $r['data'];
}
function sale($id,$product,$amount,$type='new',$status='Paid',$when=null) {
    $time=$when??time();
    Db::name('host')->insert(['id'=>$id,'client_id'=>901,'product_id'=>$product,'billing_cycle_name'=>'月']);
    Db::name('order')->insert(['id'=>$id,'client_id'=>901,'type'=>$type,'status'=>$status,'amount'=>$amount,
        'credit'=>$id===9301?100:0,'create_time'=>$time,'pay_time'=>$status==='Unpaid'?0:$time,
        'amount_unpaid'=>$status==='Unpaid'?$amount:0]);
    Db::name('order_item')->insert(['id'=>$id,'host_id'=>$id,'product_id'=>$product,'order_id'=>$id,
        'client_id'=>901,'type'=>$type==='renew'?'renew':'host','amount'=>$id===9301?120:$amount]);
}
function totalFor($id,$p=[]) {
    return result('overview',['keyword'=>(string)$id]+$p)['summary'];
}
Db::startTrans();
try {
    $today=date('Y-m-d');
    $prev=date('Y-m-d',strtotime('first day of last month'));
    Db::name('client')->insert(['id'=>901,'username'=>'演示客户']);
    result('rule',['product_ids'=>[4],'new_cost'=>'65','renew_cost'=>'55','cycle'=>'月','effective'=>$prev]);
    sale(9301,4,100);
    Db::name('order_item')->insert(['id'=>9401,'order_id'=>9301,'client_id'=>901,'product_id'=>4,'host_id'=>9301,'type'=>'addon_promo_code','amount'=>-20]);
    hook('order_paid',['id'=>9301]);
    hook('order_paid',['id'=>9301]);
    $one=totalFor(9301);
    emit($one);
    check($one['profit']==='35.00' && $one['margin']==='35.00%','discount/credit/hook');
    $refund=['order_id'=>9301,'host_id'=>9301,'amount'=>10,'refund_credit'=>10,'status'=>'Refunded','refund_time'=>time()];
    Db::name('refund_record')->insert($refund);
    Db::name('refund_record')->insert(['status'=>'Pending']+$refund);
    check(totalFor(9301)['profit']==='25.00','refund');
    $back=['item_id'=>9301,'amount'=>'5','date'=>$today,'note'=>'上游已确认','token'=>'test-back-1'];
    result('rebate',$back);
    result('rebate',$back);
    check(totalFor(9301)['profit']==='30.00','rebate');
    sale(9302,4,50,'renew');
    sale(9303,5,88);
    sale(9304,4,66,'new','Unpaid');
    sale(9305,4,100,'recharge');
    sale(9306,4,80,'new','Cancelled');
    sale(9307,4,80,'new','Refunded',strtotime($prev));
    Db::name('refund_record')->insert(['order_id'=>9307,'host_id'=>9307,'amount'=>80,'refund_credit'=>80]+$refund);
    sale(9308,3,90);
    Db::name('upstream_order')->insert(['order_id'=>9308,'host_id'=>9308,'amount'=>90,'profit'=>22,'upstream_order_id'=>101,'state'=>'completed']);
    $span=['start'=>$prev,'end'=>$today];
    $preview=result('rebuild',$span);
    emit($preview);
    check($preview['locked']===1 && $preview['eligible']===3 && $preview['missing']===1,'rebuild preview');
    check(result('rebuild',$span+['confirm'=>1,'preview'=>$preview['preview']])['added']===3,'rebuild');
    check(api('rebuild',$span+['confirm'=>1,'preview'=>$preview['preview']])['status']===400,'stale preview');
    check(totalFor(9302)['profit']==='-5.00','renewal');
    check(totalFor(9303)['pending']==='88.00','missing');
    check(totalFor(9307)['profit']==='-80.00' && totalFor(9307,$span)['profit']==='-65.00','cross-month');
    check(totalFor(9308)['profit']==='22.00','upstream');
    result('rule',['product_ids'=>[4],'new_cost'=>'75','cycle'=>'月','effective'=>$today]);
    check(totalFor(9301)['cost']==='65.00','frozen');
    check(result('accounts',['mode'=>'receivable','keyword'=>'9304'])['list'][0]['amount']==='66.00','due');
    $data=result('orders');
    check($data['count']===5 && result('orders',['state'=>'loss'])['count']===2,'orders');
    $summary=result('overview')['summary'];
    emit($summary);
    check($summary['net']==='238.00' && $summary['profit']==='-33.00' && $summary['margin']==='-22.00%','overview');
    $bill=result('payable',['supplier'=>'演示供应商','order_id'=>9301,'amount'=>65,'date'=>$today,'token'=>'test-bill-1']);
    $pay=['id'=>$bill['id'],'amount'=>40,'date'=>$today,'token'=>'test-pay-1'];
    result('payment',$pay);
    result('payment',$pay);
    check(result('accounts',['mode'=>'payable'])['list'][0]['balance']==='25.00','partial payment');
    check(api('payment',['token'=>'test-pay-2']+$pay)['status']===400,'overpay');
    result('payment',['token'=>'test-pay-3','amount'=>25]+$pay);
    check(result('accounts',['mode'=>'payable'])['list'][0]['balance']==='0.00','paid');
    check(result('accounts',['mode'=>'log'])['count']===9,'log');
    check(result('overview')['summary']===$summary,'no double deduction');
    $xlsx=result('export',['limit'=>1]);
    file_put_contents(sys_get_temp_dir().'/profit-check.xlsx',base64_decode($xlsx['base64']));
    $fix=['item_id'=>9302,'amount'=>'44','revision'=>1,'note'=>'按采购单修正'];
    result('adjust',$fix);
    check(api('adjust',$fix)['status']===400 && totalFor(9302)['profit']==='6.00','revision');
    check(result('history',['item_id'=>9302])['list'][0]['amount']==='44.00','history');
    check(Db::name('order')->where('id',9301)->value('amount')==100 && Db::name('order')->where('id',9304)->value('status')==='Unpaid','native unchanged');
    for ($i=9510;$i<=9530;$i++) sale($i,5,12);
    $search=['state'=>'missing','product_id'=>5,'limit'=>20,'page'=>2];
    $last=result('orders',$search);
    check($last['count']===22 && count($last['list'])===2,'second page');
    foreach ($last['list'] as $v) {
        result('adjust',['item_id'=>$v['item_id'],'amount'=>'3.65','note'=>'补录','revision'=>0]);
    }
    check(result('orders',$search)['count']===20 && count(result('orders',['page'=>1]+$search)['list'])===20,'last page shrink');
    check(totalFor(9303)['profit']==='84.35','targeted correction');
    // Import a real product and one selectable surcharge, then verify both order snapshots.
    $choices=result('options',['product_id'=>3])['list'];
    $labels=array_column($choices,'label','key');
    $fields=['product_id'=>'商品ID','product_name'=>'商品名称','option_key'=>'项目编码','option_label'=>'成本项目',
        'cycle'=>'计费周期','new_cost'=>'新购单位成本','renew_cost'=>'续费单位成本','effective'=>'生效日期'];
    $costRows=[];
    foreach (['base'=>'20','sub.1.4'=>'8'] as $key=>$amount) {
        $costRows[]=['product_id'=>3,'product_name'=>Db::name('product')->where('id',3)->value('name'),
            'option_key'=>$key,'option_label'=>$labels[$key],'effective'=>$today,'new_cost'=>$amount];
    }
    $sheet=static function($rows) use ($fields) {
        return ['file'=>\addon\six_profit\logic\Workbook::download($rows,$fields,'成本导入模板')['base64']];
    };
    $count=Db::name(Schema::RULE)->count();
    $bad=$costRows;
    $bad[1]['option_key']='sub.1.9999';
    check(api('importCosts',$sheet($bad))['status']===400,'mismatched option');
    $payload=$sheet($costRows);
    $preview=result('importCosts',$payload);
    check($preview['count']===2 && Db::name(Schema::RULE)->count()===$count,'no write before confirmation');
    $confirm=['confirm'=>1,'preview'=>$preview['preview']];
    check(api('importCosts',$confirm+$sheet([$costRows[0]]))['status']===400,'changed import');
    check(result('importCosts',$confirm+$payload)['added']===2,'added');
    check(result('importCosts',$payload)['skipped']===2,'duplicate');
    foreach ([9901=>3,9902=>4] as $id=>$sub) {
        sale($id,3,100);
        Db::name('module_idcsmart_common_host_configoption')->insert(['host_id'=>$id,'configoption_id'=>1,'configoption_sub_id'=>$sub]);
        hook('order_paid',['id'=>$id]);
        check(totalFor($id)['cost']===($sub===3?'20.00':'28.00'),'configured choice');
    }
    result('rule',['product_ids'=>[3],'new_cost'=>'15','option_key'=>'sub.1.4','effective'=>$today]);
    hook('order_paid',['id'=>9902]);
    check(totalFor(9902)['cost']==='28.00','confirmed option snapshot');
    emit('PASS native import, preview, duplicate, selection, locked history');
    sale(9910,3,100);
    Db::name('host')->where('id',9910)->update(['order_id'=>9910,
        'base_config_options'=>json_encode(['configoption'=>[1=>4]])]);
    Db::name('module_idcsmart_common_host_configoption')->insert(['host_id'=>9910,'configoption_id'=>1,'configoption_sub_id'=>3]);
    hook('order_paid',['id'=>9910]);
    check(totalFor(9910)['cost']==='35.00','core purchase option before current module data');
    $line=['basis'=>null,'agent'=>false,'product_id'=>3,'host_id'=>9910,'order_no'=>9910,'client_id'=>901];
    $batch=[1=>['kind'=>'new']+$line,2=>['kind'=>'renew']+$line,3=>['kind'=>'new','order_no'=>9999]+$line];
    $qty=\addon\six_profit\logic\Options::quantities($batch,[3=>[['option_key'=>'sub.1.4']]]);
    check(isset($qty[1]['sub.1.4'],$qty[2]['sub.1.3']) && !isset($qty[1]['sub.1.3'],$qty[2]['sub.1.4'])
        && !$qty[3],'do not mix historical, mismatched and renewal options');
    emit('PASS core initial order, current renewal, mismatched purchase unpriced');
    emit('PASS native');
    Db::rollback();
} catch (Throwable $error) {
    Db::rollback();
    throw $error;
}
