<?php
namespace addon\six_profit\logic;

use app\common\model\ClientModel;
use app\common\model\HostModel;
use app\common\model\OrderModel;
use app\common\model\OrderItemModel;
use app\common\model\ProductModel;
use app\common\model\RefundRecordModel;
use app\common\model\UpstreamOrderModel;
use app\common\model\UpstreamProductModel;
use think\facade\Db;

/** Read-only integration. Native order and refund records remain authoritative. */
final class Native
{
    private static function paid()
    {
        return OrderModel::where('is_recycle',0)->whereIn('type',['new','renew'])
            ->whereIn('status',['Paid','Refunded'])->where('pay_time','>',0);
    }

    public static function setup(): array
    {
        return [
            'today'=>date('Y-m-d'),'month_start'=>date('Y-m-01'),
            'currency'=>configuration('currency_code')?:'',
            'cycles'=>HostModel::where('billing_cycle_name','<>','')->distinct(true)->column('billing_cycle_name'),
            'products'=>ProductModel::field('id,name')->order('id')->select()->toArray()
        ];
    }

    public static function names(array $ids): array
    {
        return $ids?ProductModel::whereIn('id',array_unique($ids))->column('name','id'):[];
    }

    public static function orderExists(int $id): bool
    {
        return (bool)OrderModel::where('id',$id)->where('is_recycle',0)->count();
    }

    public static function paidIds(int $from,int $to): array
    {
        return self::paid()->whereBetween('pay_time',[$from,$to-1])->order('id')->column('id');
    }

    public static function ids(int $from,int $to): array
    {
        $sales=self::paidIds($from,$to);
        $refund=RefundRecordModel::where('status','Refunded')->whereBetween('refund_time',[$from,$to-1])->column('order_id');
        $returned=Db::name(Schema::ENTRY)->where('kind','rebate')->whereBetween('dated',[$from,$to-1])->column('item_id');
        $linked=$returned?OrderItemModel::whereIn('id',$returned)->column('order_id'):[];
        $ids=array_unique(array_merge($sales,$refund,$linked));
        rsort($ids,SORT_NUMERIC);
        return $ids;
    }

    public static function item(int $id): array
    {
        $orderId=(int)OrderItemModel::where('id',$id)->value('order_id');
        $rows=iterator_to_array(self::lines([$orderId]));
        Input::check(isset($rows[$id]),'请选择有效的新购或续费订单项');
        return $rows[$id];
    }

    public static function hostOrders(int $hostId): array
    {
        return OrderItemModel::where('host_id',$hostId)->where('type','host')->column('order_id');
    }

    public static function matches(array $line,string $key): bool
    {
        return $key==='' || (string)$line['order_id']===$key || (string)$line['client_id']===$key
            || mb_stripos($line['client_name'],$key)!==false;
    }

    /** Bounded batches avoid N+1 reads. One billable host or renewal row per native instance. */
    public static function lines(array $ids): \Generator
    {
        foreach (array_chunk(array_unique($ids),250) as $batch) {
            $orders=self::paid()->whereIn('id',$batch)->field('id,type,amount,client_id,pay_time')->order('pay_time desc,id desc')->select();
            if (!count($orders)) continue;
            $clients=ClientModel::whereIn('id',array_unique($orders->column('client_id')))->column('username','id');
            $items=OrderItemModel::whereIn('order_id',$batch)->field('id,order_id,type,amount,host_id,product_id')->order('id')->select();
            if (!count($items)) continue;
            $byOrder=$up=$hosts=[];
            foreach ($items as $item) $byOrder[$item['order_id']][]=$item->getData();
            $productIds=array_unique($items->column('product_id'));
            $names=self::names($productIds);
            $agents=array_flip(UpstreamProductModel::whereIn('product_id',$productIds)->column('product_id'));
            foreach (HostModel::whereIn('id',array_unique($items->column('host_id')))->field('id,billing_cycle_name,billing_cycle')->select() as $h) {
                $hosts[$h['id']]=$h['billing_cycle_name']?:$h['billing_cycle'];
            }
            foreach (UpstreamOrderModel::whereIn('order_id',$batch)->select() as $u) {
                $up[$u['order_id']][$u['host_id']][]=$u->getData();
            }
            $costs=Db::name(Schema::COST)->whereIn('item_id',$items->column('id'))->column('*','item_id');
            foreach ($orders as $order) {
                $oid=$order['id'];
                $lines=Money::items($byOrder[$oid]??[],Money::cents($order->getData('amount')));
                foreach ($lines as $id=>$item) {
                    $pid=$item['product_id'];
                    $hid=$item['host_id'];
                    $cost=$costs[$id]??null;
                    yield $id=>$item+[
                        'order_no'=>(string)$oid,'item_id'=>$id,'client_id'=>$order['client_id'],
                        'client_name'=>$clients[$order['client_id']]??'','product_name'=>$names[$pid]??('商品 #'.$pid),
                        'kind'=>$item['type']==='renew'?'renew':'new','paid'=>(int)$order['pay_time'],
                        'cycle'=>$cost['cycle']??($hosts[$hid]??''),'quantity'=>1,'basis'=>$cost,
                        'agent'=>isset($agents[$pid]) || isset($up[$oid][$hid]),'upstream'=>$up[$oid][$hid]??[],
                    ];
                }
            }
        }
    }

    public static function refunds(array $ids): array
    {
        $out=[];
        foreach (array_chunk($ids,250) as $batch) {
            $rows=RefundRecordModel::whereIn('order_id',$batch)->where('status','Refunded')
                ->where('refund_time','>',0)->field('id,order_id,host_id,refund_time,refund_credit,refund_gateway,amount')
                ->order('refund_time,id')->select();
            foreach ($rows as $r) $out[$r['order_id']][]=$r->getData();
        }
        return $out;
    }

    public static function due(int $from,int $to,string $key): array
    {
        $result=[];
        $orders=OrderModel::where('is_recycle',0)->whereIn('type',['new','renew'])->where('status','Unpaid')
            ->where('amount_unpaid','>',0)->whereBetween('create_time',[$from,$to-1])
            ->where(static function ($q) { $q->where('unpaid_timeout',0)->whereOr('unpaid_timeout','>',time()); })
            ->field('id,client_id,amount_unpaid,create_time')->order('id desc')->select();
        if (!count($orders)) return [];
        $clients=ClientModel::whereIn('id',array_unique($orders->column('client_id')))->column('username','id');
        $ids=[];
        foreach (array_chunk($orders->column('id'),300) as $batch) {
            $ids+=array_fill_keys(OrderItemModel::whereIn('order_id',$batch)->whereIn('type',['host','renew'])->column('order_id'),true);
        }
        foreach ($orders as $o) {
            if (!isset($ids[$o['id']])) continue;
            $row=['id'=>$o['id'],'client_name'=>$clients[$o['client_id']]??'','client_id'=>$o['client_id'],'order_id'=>$o['id'],
                'order_no'=>(string)$o['id'],'date'=>date('Y-m-d H:i:s',$o['create_time']),
                'amount'=>Money::out(Money::cents($o->getData('amount_unpaid')))];
            if (self::matches($row,$key)) $result[]=$row;
        }
        return $result;
    }
}
