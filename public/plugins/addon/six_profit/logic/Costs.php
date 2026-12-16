<?php
namespace addon\six_profit\logic;

use think\facade\Db;

final class Costs
{
    public static function rule(array $p): array
    {
        $ids=$p['product_ids']??[];
        Input::check(is_array($ids) && count($ids)>0,'请选择商品');
        $ids=array_unique(array_map([Input::class,'id'],$ids));
        Input::check(count(Native::names($ids))===count($ids),'商品不存在');
        $catalog=Options::catalog($ids);
        $rows=[];
        foreach ($ids as $id) $rows[]=self::prepare($id,$p,$catalog);
        Db::name(Schema::RULE)->insertAll($rows);
        return ['added'=>count($rows)];
    }

    public static function prepare(int $id,array $p,array $catalog): array
    {
        $key=Input::text($p['option_key']??'base',80,true);
        Input::check(isset($catalog[$id]),'请选择本站自营商品，上游商品按实际采购确认');
        Input::check(isset($catalog[$id][$key]),'成本项目不属于该商品，请重新选择');
        $base=['product_id'=>$id,'option_key'=>$key,'option_label'=>$catalog[$id][$key],
            'cycle'=>Input::text($p['cycle']??'',100),'effective'=>Input::date($p['effective']??''),
            'created'=>time(),'admin_id'=>get_admin_id()];
        foreach (['new_cost','renew_cost'] as $k) {
            $x=$p[$k]??'';
            $base[$k]=$x===''?null:Money::input($x);
        }
        Input::check(isset($base['new_cost']) || isset($base['renew_cost']),'新购或续费成本至少填一项');
        return $base;
    }

    public static function rules(array $p): array
    {
        $rows=Db::name(Schema::RULE)->order('effective desc,id desc')->select()->toArray();
        $names=Native::names(array_column($rows,'product_id'));
        $key=Input::text($p['keyword']??'',100);
        $out=[];
        foreach ($rows as $r) {
            $r['product_name']=$names[$r['product_id']]??'已删除商品';
            if ($key!=='' && mb_stripos($r['product_name'],$key)===false && $key!=(string)$r['product_id']) continue;
            foreach (['new_cost','renew_cost'] as $k) if (isset($r[$k])) $r[$k]=Money::out($r[$k]);
            $r['effective']=date('Y-m-d',$r['effective']);
            $r['created_at']=date('Y-m-d H:i:s',$r['created']);
            $out[]=$r;
        }
        return Input::page($out,$p);
    }

    public static function matchCost(array $line,array $rules): ?array
    {
        if ($line['agent']) {
            // An initial upstream row can hold the entire sale as profit.
            // Trust only a single confirmed purchase, never a pending estimate.
            if (count($line['upstream'])!==1) return null;
            $u=$line['upstream'][0];
            if (($u['state']??'')!=='completed' || !(int)($u['upstream_order_id']??0)) return null;
            $amount=Money::cents($u['amount'])-Money::cents($u['profit']);
            return $amount>=0?[$amount,'upstream',0]:null;
        }
        $field=$line['kind'].'_cost';
        $prices=[];
        foreach (array_unique([$line['cycle'],'']) as $cycle) {
            foreach ($rules as $r) {
                $key=$r['option_key']??'base';
                if (!isset($prices[$key]) && $r['cycle']===$cycle && $r['effective']<=$line['paid'] && isset($r[$field])) {
                    $prices[$key]=['id'=>(int)$r['id'],'amount'=>(int)$r[$field],'label'=>$r['option_label']??''];
                }
            }
        }
        return Options::calculate($prices,$line['quantities']??[]);
    }

    public static function captureHost(int $hostId): void
    {
        if ($hostId>0) foreach (Native::hostOrders($hostId) as $id) self::capture((int)$id);
    }

    public static function capture(int $order): void
    {
        if ($order<=0) return;
        $plan=self::plan([$order],true);
        foreach ($plan['rows'] as $row) self::freeze($row);
    }

    private static function plan(array $ids,bool $live=false): array
    {
        $rules=[];
        foreach (Db::name(Schema::RULE)->order('effective desc,id desc')->select() as $r) $rules[$r['product_id']][]=$r;
        $pending=$locked=0;
        $rows=[];
        foreach (array_chunk(array_unique($ids),250) as $batch) {
            $lines=iterator_to_array(Native::lines($batch));
            $quantities=Options::quantities($lines,$rules,$live);
            foreach ($lines as $id=>$line) {
                if ($line['basis']) { ++$locked; continue; }
                $line['quantities']=$quantities[$id]??[];
                $match=self::matchCost($line,$rules[$line['product_id']]??[]);
                if (!$match) { ++$pending; continue; }
                [$amount,$source,$ruleId]=$match;
                $rows[]=['item_id'=>$id,'amount'=>$amount,'cycle'=>$line['cycle'],'source'=>$source,
                    'rule_id'=>$ruleId,'revision'=>1,'breakdown'=>$match[3]??null];
            }
        }
        return ['rows'=>$rows,'locked'=>$locked,'missing'=>$pending,'eligible'=>count($rows)];
    }

    private static function freeze(array $row): int
    {
        $q=Db::name(Schema::COST);
        $table=$q->getTable();
        // Duplicate host callbacks and overlapping rebuilds must not replace confirmed costs.
        $sql="INSERT INTO {$table} (item_id,amount,cycle,source,rule_id,revision,breakdown,created)
              VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE item_id=item_id";
        return (int)(Db::execute($sql,array_merge(array_values($row),[time()]))===1);
    }

    public static function rebuild(array $p): array
    {
        [$from,$to]=Input::period($p);
        $plan=self::plan(Native::paidIds($from,$to));
        $rows=$plan['rows'];
        unset($plan['rows']);
        $plan['preview']=hash('sha256',json_encode([$from,$to,$rows,$plan],JSON_THROW_ON_ERROR));
        if (empty($p['confirm'])) return $plan;
        Input::check($plan['preview']===($p['preview']??''),'规则或订单已变，请重新预览');
        return Db::transaction(static function () use ($rows) {
            $added=0;
            foreach ($rows as $r) $added+=self::freeze($r);
            return ['added'=>$added];
        });
    }

    public static function change(array $p,bool $rebate): void
    {
        $id=Input::id($p['item_id']??0);
        $line=Native::item($id);
        $amount=Money::input($p['amount']??'', $rebate);
        $kind=$rebate?'rebate':'adjust';
        $token=$rebate?Input::token($p):null;
        $date=$rebate?Input::date($p['date']??''):time();
        Input::check(!$rebate || ($date>=strtotime(date('Y-m-d',$line['paid'])) && $date<=time()),'采购退回日期应在付款日至今天之间');
        $note=Input::text($p['note']??'',255,true);
        Db::transaction(static function () use ($p,$id,$line,$rebate,$amount,$kind,$token,$date,$note) {
            $old=Db::name(Schema::COST)->where('item_id',$id)->lock(true)->find();
            if ($token && Db::name(Schema::ENTRY)->where('token',$token)->find()) return;
            $returned=(int)Db::name(Schema::ENTRY)->where('item_id',$id)->where('kind','rebate')->sum('amount');
            if ($rebate) {
                Input::check($old && $returned+$amount<=(int)$old['amount'],'采购退回累计不得超过已确认成本');
            } else {
                $rev=(int)($old['revision']??0);
                Input::check($rev===(int)($p['revision']??-1),'成本已变动，请刷新明细');
                Input::check($amount>=$returned,'成本不得低于累计采购退回');
                $data=['source'=>'manual','breakdown'=>null,'amount'=>$amount,'revision'=>$rev+1,'rule_id'=>0];
                if ($old) {
                    $note=Money::out($old['amount']).' → '.Money::out($amount).' '.$note;
                    Db::name(Schema::COST)->where('item_id',$id)->update($data);
                } else {
                    Db::name(Schema::COST)->insert($data+['item_id'=>$id,'created'=>time(),'cycle'=>$line['cycle']]);
                }
            }
            Db::name(Schema::ENTRY)->insert(['item_id'=>$id,'amount'=>$amount,'kind'=>$kind,'dated'=>$date,
                'created'=>time(),'admin_id'=>get_admin_id(),'note'=>mb_substr($note,0,255),'token'=>$token]);
        });
    }

    public static function history(array $p): array
    {
        $id=Input::id($p['item_id']??0);
        $out=[];
        foreach (Db::name(Schema::ENTRY)->where('item_id',$id)->order('id desc')->select() as $r) {
            $out[]=['id'=>$r['id'],'type'=>$r['kind']==='rebate'?'采购退回':'成本调整','date'=>date('Y-m-d H:i:s',$r['dated']),
                'amount'=>Money::out($r['amount']),'note'=>$r['note'],'admin'=>'#'.$r['admin_id']];
        }
        return ['list'=>$out];
    }
}
