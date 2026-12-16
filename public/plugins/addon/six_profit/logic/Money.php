<?php
namespace addon\six_profit\logic;

final class Money
{
    /** Parse human input strictly, never round a submitted cost. */
    public static function input($v,bool $positive=false): int
    {
        Input::check(is_scalar($v) && !is_bool($v) && preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',(string)$v),'请输入非负金额，最多两位小数');
        $c=self::cents($v);
        Input::check(!$positive || $c>0,'金额必须大于零');
        return $c;
    }

    public static function cents($n): int
    {
        return (int)bcmul((string)$n,'100',0);
    }

    public static function out(int $c): string
    {
        return bcdiv((string)$c,'100',2);
    }

    public static function margin(int $profit,int $net): string
    {
        return $net>0 ? self::out((int)round($profit*10000/$net)).'%' : '—';
    }

    /** Largest remainder with stable tie ordering. Keys are order item IDs. */
    public static function split(int $total,array $weights): array
    {
        if (!$weights) return [];
        $sum=array_sum($weights);
        if ($sum===0) { $weights=array_fill_keys(array_keys($weights),1); $sum=count($weights); }
        $result=$remainder=[];
        foreach ($weights as $id=>$w) {
            $part=bcmul((string)abs($total),(string)$w,0);
            $result[$id]=(int)bcdiv($part,(string)$sum,0);
            $remainder[$id]=(int)bcmod($part,(string)$sum,0);
        }
        $left=abs($total)-array_sum($result);
        arsort($remainder,SORT_NUMERIC);
        foreach (array_keys($remainder) as $id) {
            if ($left--<=0) break;
            ++$result[$id];
        }
        if ($total<0) foreach ($result as $id=>$v) $result[$id]=-$v;
        return $result;
    }

    /** Prefer host-specific discounts. Reconcile shared discounts to the final native order total. */
    public static function items(array $items,int $total): array
    {
        $lines=$byHost=[];
        foreach ($items as $i) {
            $amount=self::cents($i['amount']);
            if ($amount<0 && $i['host_id']) {
                $byHost[$i['host_id']]=($byHost[$i['host_id']]??0)+$amount;
            }
            if (!in_array($i['type'],['host','renew'],true) || $amount<0) continue;
            $i['gross']=$amount;
            $lines[$i['id']]=$i;
        }
        $weights=[];
        foreach ($lines as $id=>$i) {
            $weights[$id]=max(0,$i['gross']+($byHost[$i['host_id']]??0));
        }
        foreach (self::split($total,$weights) as $id=>$sales) {
            $lines[$id]['sales']=$sales;
            $lines[$id]['discount']=max(0,$lines[$id]['gross']-$sales);
        }
        return $lines;
    }

    public static function refund(array $lines,array $refund): array
    {
        $w=$target=[];
        foreach ($lines as $id=>$line) {
            $w[$id]=$line['sales'];
            if ($refund['host_id'] && $line['host_id']==$refund['host_id']) $target[$id]=$line['sales'];
        }
        $amount=self::cents($refund['refund_credit'])+self::cents($refund['refund_gateway']);
        if (!$amount) $amount=self::cents($refund['amount']);
        return self::split($amount,$target?:$w);
    }
}
