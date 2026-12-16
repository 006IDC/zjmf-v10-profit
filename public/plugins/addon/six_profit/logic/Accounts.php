<?php
namespace addon\six_profit\logic;

use think\facade\Db;

/** Local supplier ledger. Never submits payments or changes native receivables. */
final class Accounts
{
    public static function create(array $p): array
    {
        $token=Input::token($p);
        $order=empty($p['order_id'])?0:Input::id($p['order_id']);
        Input::check(!$order || Native::orderExists($order),'关联订单不存在');
        $record=['supplier'=>Input::text($p['supplier']??'',100,true),'order_id'=>$order,'dated'=>Input::date($p['date']??''),
            'amount'=>Money::input($p['amount']??'',true),'note'=>Input::text($p['note']??'',255),'token'=>$token,
            'admin_id'=>get_admin_id(),'created'=>time()];
        $exists=Db::name(Schema::BILL)->where('token',$token)->value('id');
        return ['id'=>$exists?:Db::name(Schema::BILL)->insertGetId($record)];
    }

    public static function pay(array $p): void
    {
        $id=Input::id($p['id']??0);
        $amount=Money::input($p['amount']??'',true);
        $token=Input::token($p);
        $date=Input::date($p['date']??'');
        Input::check($date<=time(),'付款日期不能晚于今天');
        Db::transaction(static function () use ($p,$date,$id,$amount,$token) {
            $bill=Db::name(Schema::BILL)->where('id',$id)->lock(true)->find();
            Input::check($bill,'应付单不存在');
            if (Db::name(Schema::ENTRY)->where('token',$token)->find()) return;
            $paid=Db::name(Schema::ENTRY)->where('bill_id',$id)->where('kind','payment')->sum('amount');
            Input::check($amount+$paid<=$bill['amount'],'本次付款超过剩余应付金额');
            Db::name(Schema::ENTRY)->insert(['bill_id'=>$id,'kind'=>'payment','dated'=>$date,'amount'=>$amount,
                'created'=>time(),'note'=>Input::text($p['note']??'',255),'admin_id'=>get_admin_id(),'token'=>$token]);
        });
    }

    public static function listing(array $p): array
    {
        [$from,$to]=Input::period($p);
        $key=Input::text($p['keyword']??'',100);
        $mode=$p['mode']??'receivable';
        if ($mode==='receivable') return Input::page(Native::due($from,$to,$key),$p);
        if ($mode==='log') return Input::page(self::log($from,$to,$key),$p);
        Input::check($mode==='payable','未知往来类别');
        $list=[];
        $sums=Db::name(Schema::ENTRY)->where('kind','payment')->group('bill_id')->field('bill_id,SUM(amount) total')->select()->toArray();
        $paid=array_column($sums,'total','bill_id');
        foreach (Db::name(Schema::BILL)->whereBetween('dated',[$from,$to-1])->order('dated desc,id desc')->select() as $r) {
            if ($key!=='' && $key!==(string)$r['order_id'] && mb_stripos($r['supplier'],$key)===false) continue;
            $amount=$paid[$r['id']]??0;
            $r['balance']=Money::out($r['amount']-$amount);
            $r['amount']=Money::out($r['amount']);
            $r['paid']=Money::out($amount);
            $r['date']=date('Y-m-d',$r['dated']);
            unset($r['token']);
            $list[]=$r;
        }
        return Input::page($list,$p);
    }

    private static function log(int $from,int $to,string $key): array
    {
        $out=[];
        $push=static function ($at,$type,$order,$party,$cents,$note,$admin) use (&$out,$key) {
            if ($key!=='' && (string)$order!==$key && mb_stripos($party,$key)===false) return;
            $out[]=['id'=>count($out)+1,'date'=>date('Y-m-d H:i:s',$at),'type'=>$type,'order_id'=>$order,'party'=>$party,
                'amount'=>Money::out($cents),'note'=>$note,'admin'=>$admin];
        };
        foreach (array_chunk(Native::ids($from,$to),250) as $ids) {
            $orders=[];
            foreach (Native::lines($ids) as $id=>$line) {
                $oid=$line['order_id'];
                $orders[$oid][$id]=$line;
            }
            $refunds=Native::refunds($ids);
            foreach ($orders as $oid=>$lines) {
                $first=reset($lines);
                $client=$first['client_name']?:'客户 #'.$first['client_id'];
                $at=$first['paid'];
                if ($at>=$from && $at<$to) {
                    $push($at,'订单结清',$oid,$client,array_sum(array_column($lines,'sales')),'含余额抵扣','系统');
                }
                foreach ($refunds[$oid]??[] as $r) {
                    if ($r['refund_time']<$from || $r['refund_time']>=$to) continue;
                    $push($r['refund_time'],'订单退款',$oid,$client,array_sum(Money::refund($lines,$r)),'退款 #'.$r['id'],'系统');
                }
            }
        }
        $bill=Db::name(Schema::BILL)->column('*','id');
        foreach (Db::name(Schema::ENTRY)->whereIn('kind',['payment','rebate'])->whereBetween('dated',[$from,$to-1])->select() as $e) {
            if ($e['kind']==='payment') {
                $b=$bill[$e['bill_id']];
                $push($e['dated'],'供应商付款',$b['order_id'],$b['supplier'],$e['amount'],$e['note'],'#'.$e['admin_id']);
            } else {
                $oid=\app\common\model\OrderItemModel::where('id',$e['item_id'])->value('order_id');
                $push($e['dated'],'采购退回',$oid?:0,'订单项 #'.$e['item_id'],$e['amount'],$e['note'],'#'.$e['admin_id']);
            }
        }
        usort($out,static function ($a,$b) { return strcmp($b['date'],$a['date']); });
        return $out;
    }
}
