<?php
namespace addon\six_profit\logic;

use think\facade\Db;

final class Report
{
    private const TOTAL=['sales'=>0,'refund'=>0,'net'=>0,'cost'=>0,'returned'=>0,'profit'=>0,
        'missing'=>0,'pending'=>0,'loss'=>0];

    private static function add(array &$total,array $v,bool $known): void
    {
        foreach (['sales','refund','net'] as $k) $total[$k]+=$v[$k];
        if (!$known) {
            ++$total['missing'];
            $total['pending']+=$v['net'];
            return;
        }
        foreach (['cost','returned','profit'] as $k) $total[$k]+=$v[$k];
        if ($v['profit']<0) ++$total['loss'];
    }

    private static function display(array $t): array
    {
        $t['margin']=Money::margin($t['profit'],$t['net']-$t['pending']);
        foreach (['sales','refund','net','cost','returned','profit','pending'] as $k) $t[$k]=Money::out($t[$k]);
        return $t;
    }

    public static function rows(array $p,bool $daily=false): \Generator
    {
        [$from,$to]=Input::period($p);
        $keyword=Input::text($p['keyword']??'',100);
        $kind=Input::text($p['kind']??'',16);
        $pid=(int)($p['product_id']??0);
        $state=Input::text($p['state']??'',12);
        foreach (array_chunk(Native::ids($from,$to),250) as $batch) {
            $group=$credits=$back=$itemIds=[];
            foreach (Native::lines($batch) as $id=>$row) {
                $group[$row['order_id']][$id]=$row;
                $itemIds[]=$id;
            }
            if (!$group) continue;
            foreach (Native::refunds($batch) as $oid=>$rs) {
                foreach ($rs as $r) {
                    $when=$r['refund_time'];
                    if ($when<$from || $when>=$to || !isset($group[$oid])) continue;
                    $day=$daily?date('Y-m-d',$when):'period';
                    foreach (Money::refund($group[$oid],$r) as $id=>$n) {
                        if ($n) $credits[$id][$day]=($credits[$id][$day]??0)+$n;
                    }
                }
            }
            $rebates=Db::name(Schema::ENTRY)->where('kind','rebate')->whereIn('item_id',$itemIds)
                ->whereBetween('dated',[$from,$to-1])->select();
            foreach ($rebates as $r) {
                $day=$daily?date('Y-m-d',$r['dated']):'period';
                $id=$r['item_id'];
                $back[$id][$day]=($back[$id][$day]??0)+$r['amount'];
            }
            foreach ($group as $lines) foreach ($lines as $id=>$line) {
                if (($pid && $pid!=$line['product_id']) || ($kind && $kind!==$line['kind']) || !Native::matches($line,$keyword)) continue;
                $days=($credits[$id]??[])+($back[$id]??[]);
                $saleDay=$daily?date('Y-m-d',$line['paid']):'period';
                $in=$line['paid']>=$from && $line['paid']<$to;
                if ($in) $days[$saleDay]=true;
                $known=$line['basis']!==null;
                foreach (array_keys($days) as $day) {
                    $sale=$in && $saleDay===$day;
                    $net=($sale?$line['sales']:0)-($credits[$id][$day]??0);
                    $cost=$known && $sale?(int)$line['basis']['amount']:0;
                    $returned=$back[$id][$day]??0;
                    $profit=$net-$cost+$returned;
                    $status=!$known?'missing':($profit<0?'loss':'known');
                    if ($state && !($state==='known' && $known) && $status!==$state) continue;
                    $v=['sales'=>$sale?$line['sales']:0,'discount'=>$sale?$line['discount']:0,
                        'refund'=>$credits[$id][$day]??0,'net'=>$net,'cost'=>$cost,'returned'=>$returned,'profit'=>$profit];
                    yield [$line,$day,$v,$status];
                }
            }
        }
    }

    public static function overview(array $p): array
    {
        $summary=self::TOTAL;
        $products=$days=[];
        foreach (self::rows($p) as [$line,$day,$v,$status]) {
            $id=$line['product_id'];
            $products[$id]=$products[$id]??(self::TOTAL+['product_id'=>$id,'product_name'=>$line['product_name']]);
            self::add($products[$id],$v,$status!=='missing');
            self::add($summary,$v,$status!=='missing');
        }
        foreach (self::rows($p,true) as [$line,$day,$v,$status]) {
            $days[$day]=$days[$day]??(self::TOTAL+['date'=>$day]);
            self::add($days[$day],$v,$status!=='missing');
        }
        krsort($days);
        usort($products,static function ($a,$b) { return $b['profit']<=>$a['profit']; });
        return ['summary'=>self::display($summary),'products'=>array_map([self::class,'display'],$products),
            'days'=>array_map([self::class,'display'],array_values($days))];
    }

    public static function orders(array $p,bool $all=false): array
    {
        $page=max(1,(int)($p['page']??1));
        $limit=max(1,min(200,(int)($p['limit']??20)));
        $list=[];
        $count=0;
        foreach (self::rows($p) as [$line,$date,$values,$state]) {
            ++$count;
            if (!$all && ($count<=($page-1)*$limit || $count>$page*$limit)) continue;
            $basis=$line['basis'];
            $row=array_intersect_key($line,array_flip(['order_id','order_no','item_id','product_id','product_name',
                'client_id','client_name','kind','cycle','quantity']));
            $row['state']=$state;
            $row['paid_at']=date('Y-m-d H:i:s',$line['paid']);
            $row['revision']=(int)($basis['revision']??0);
            $row['base_cost']=$basis?Money::out($basis['amount']):null;
            $row['source']=$basis?(['manual'=>'按单修正','upstream'=>'上游采购','rule'=>'成本规则 #'.$basis['rule_id']][$basis['source']])
                :($line['agent']?'待确认采购成本':'待补成本');
            if (!empty($basis['breakdown'])) $row['source']=$basis['breakdown'];
            $row['margin']=$basis?Money::margin($values['profit'],$values['net']):'—';
            foreach ($values as $k=>$v) $row[$k]=!$basis && in_array($k,['cost','profit'],true)?null:Money::out($v);
            $list[]=$row;
        }
        return compact('list','count');
    }
}
