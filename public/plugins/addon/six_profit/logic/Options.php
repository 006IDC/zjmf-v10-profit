<?php
namespace addon\six_profit\logic;

use app\common\model\ProductModel;
use app\common\model\ServerModel;
use app\common\model\UpstreamProductModel;
use think\facade\Db;

/** Read local module snapshots only. Never query live servers or use retail prices as costs. */
final class Options
{
    private const COMMON='module_idcsmart_common_';
    private const CLOUD=['cpu'=>'CPU / 核','memory'=>'内存 / GB','system_disk'=>'系统盘 / GB',
        'data_disk'=>'数据盘合计 / GB','bw'=>'带宽 / Mbps'];

    public static function catalog(array $ids): array
    {
        if (!$ids) return [];
        $products=ProductModel::whereIn('id',$ids)->field('id,rel_id,type')->select();
        $servers=$groups=[];
        foreach (ServerModel::field('id,server_group_id,module')->order('id')->select() as $s) {
            $servers[$s['id']]=$s['module'];
            if ($s['server_group_id']) $groups[$s['server_group_id']]=$groups[$s['server_group_id']]??$s['module'];
        }
        $agents=array_flip(UpstreamProductModel::whereIn('product_id',$ids)->column('product_id'));
        $out=$common=[];
        foreach ($products as $p) {
            $id=(int)$p['id'];
            if (isset($agents[$id])) continue;
            $out[$id]=['base'=>'商品基础成本'];
            $module=($p['type']==='server_group'?$groups:$servers)[$p['rel_id']]??'';
            if ($module==='idcsmart_common') $common[]=$id;
            if ($module==='mf_cloud') foreach (self::CLOUD as $k=>$label) $out[$id]['cloud.'.$k]=$label;
        }
        if (!$common) return $out;
        // Missing optional module tables must not break base pricing or unrelated products.
        try {
            return self::commonCatalog($common,$out);
        } catch (\Throwable $e) {
            self::requireOptionalSchemaError($e);
            return $out;
        }
    }

    private static function requireOptionalSchemaError(\Throwable $e): void
    {
        $message=$e->getMessage();
        if (!in_array((string)$e->getCode(),['42S02','42S22','1146','1054'],true)
            && !preg_match('/SQLSTATE\[(42S02|42S22)\]/',$message)) throw $e;
    }

    private static function commonCatalog(array $common,array $out): array
    {
        $opts=Db::name(self::COMMON.'product_configoption')->whereIn('product_id',$common)
            ->field('id,product_id,option_name,option_type,unit')->order('id')->select()->toArray();
        $byOption=$cascade=[];
        foreach ($opts as $o) {
            $id=$o['id'];
            if (in_array($o['option_type'],['quantity','quantity_range'],true)) {
                $out[$o['product_id']]['qty.'.$id]=$o['option_name'].' / '.($o['unit']?:'单位');
            } elseif ($o['option_type']==='cascade') {
                $cascade[$id]=$o;
            } elseif (in_array($o['option_type'],['select','radio','multi_select','area','yes_no'],true)) {
                $byOption[$id]=$o;
            }
        }
        if ($cascade) {
            $groups=Db::name(self::COMMON.'cascade_group')->whereIn('configoption_id',array_keys($cascade))
                ->column('configoption_id','id');
            if ($groups) {
                $items=Db::name(self::COMMON.'cascade_item')->whereIn('cascade_group_id',array_keys($groups))
                    ->where('is_leaf',1)->field('id,cascade_group_id,item_name')->order('id')->select();
                foreach ($items as $item) {
                    $o=$cascade[$groups[$item['cascade_group_id']]];
                    $out[$o['product_id']]['leaf.'.$o['id'].'.'.$item['id']]=$o['option_name'].' · '.$item['item_name'].' #'.$item['id'].' / 单位';
                }
            }
        }
        if ($byOption) {
            $subs=Db::name(self::COMMON.'product_configoption_sub')->whereIn('product_configoption_id',array_keys($byOption))
                ->field('id,product_configoption_id,option_name')->order('id')->select();
            foreach ($subs as $sub) {
                $o=$byOption[$sub['product_configoption_id']];
                $out[$o['product_id']]['sub.'.$o['id'].'.'.$sub['id']]=$o['option_name'].' · '.$sub['option_name'];
            }
        }
        return $out;
    }

    public static function choices(array $p): array
    {
        $id=Input::id($p['product_id']??0);
        $catalog=self::catalog([$id]);
        $list=[];
        foreach ($catalog[$id]??[] as $key=>$label) $list[]=compact('key','label');
        return ['list'=>$list];
    }

    public static function cloud(array $data,string $unit): array
    {
        $out=[];
        foreach (['cpu','memory','system_disk','bw'] as $k) {
            $v=$data[$k]['value']??null;
            if (is_scalar($v) && preg_match('/^[0-9]+(?:[.][0-9]+)?$/D',(string)$v)) $out['cloud.'.$k]=(string)$v;
        }
        if (isset($out['cloud.memory'])) {
            $unit=strtoupper($data['memory_unit']??$unit);
            if ($unit==='MB') $out['cloud.memory']=bcdiv($out['cloud.memory'],'1024',10);
            elseif ($unit!=='GB') unset($out['cloud.memory']);
        }
        if (isset($data['cpu']['value'])) {
            $sum=0;
            foreach ($data['data_disk']??[] as $disk) {
                if (!isset($disk['value']) || !is_numeric($disk['value']) || $disk['value']<0) return $out;
                $sum+=(int)$disk['value'];
            }
            $out['cloud.data_disk']=(string)$sum;
        }
        if (!isset($out['cloud.bw']) && ($data['line']['bill_type']??'')==='flow') $out['cloud.bw']='0';
        return $out;
    }

    // Read only quantities from the initial purchase. Never save the raw host configuration.
    public static function initial(array $config,array $keys): array
    {
        $out=[];
        foreach ($keys as $key) {
            if (!preg_match('/^(sub|qty)\.(\d+)(?:\.\d+)?$/D',$key,$match)) continue;
            $id=$match[2];
            $value=$config['configoption'][$id]??null;
            if ($match[1]==='qty') {
                if (self::integer($value)) $out[$key]=(int)$value;
                continue;
            }
            $values=is_array($value)?$value:[$value];
            if (!$values || array_values($values)!==$values || count($values)!==count(array_unique($values,SORT_REGULAR))) continue;
            foreach ($values as $v) if (!self::integer($v) || !(int)$v) continue 2;
            $out['group.'.$id]=true;
            foreach ($values as $v) $out['sub.'.$id.'.'.$v]=1;
        }
        // Package specifications require a resolved record. Do not guess omitted units or disk sizes.
        if (empty($config['recommend_config_id']) && self::integer($config['cpu']??null) && (int)$config['cpu']>0) {
            foreach (['cpu'=>$config['cpu'],'system_disk'=>$config['system_disk']['size']??null,
                'bw'=>$config['bw']??null] as $key=>$n) {
                if (self::integer($n) && (int)$n>0) $out['cloud.'.$key]=(string)$n;
            }
            $unit=$config['memory_unit']??'';
            if (self::integer($config['memory']??null) && (int)$config['memory']>0 && in_array($unit,['MB','GB'],true)) {
                $out['cloud.memory']=$unit==='GB'?(string)$config['memory']:bcdiv((string)$config['memory'],'1024',10);
            }
            if (isset($config['data_disk']) && is_array($config['data_disk'])) {
                $gb=0;
                foreach ($config['data_disk'] as $disk) {
                    if (!self::integer($disk['size']??null)) return $out;
                    $gb+=(int)$disk['size'];
                }
                $out['cloud.data_disk']=(string)$gb;
            }
        }
        return $out;
    }

    private static function integer($value): bool
    {
        return (is_int($value) || is_string($value)) && preg_match('/^(0|[1-9][0-9]{0,9})$/D',(string)$value);
    }

    /** Index by order item. A purchase and renewal of the same host can be in one batch. */
    public static function quantities(array $lines,array $rules,bool $live=false): array
    {
        $needed=$new=$common=$cloud=$out=$pending=[];
        foreach ($rules as $pid=>$items) foreach ($items as $r) {
            $key=$r['option_key']??'base';
            if ($key!=='base') $needed[$pid][$key]=true;
        }
        foreach ($lines as $id=>$line) {
            $pid=$line['product_id']; $hid=$line['host_id'];
            if ($line['basis'] || $line['agent'] || !$hid || empty($needed[$pid])) continue;
            $pending[$id]=$hid;
            if ($line['kind']==='new') $new[$hid]=true;
        }
        if ($new) {
            $hosts=Db::name('host')->whereIn('id',array_keys($new))
                ->column('id,order_id,client_id,product_id,base_config_options','id');
        }
        foreach ($pending as $id=>$hid) {
            $line=$lines[$id]; $pid=$line['product_id']; $host=$hosts[$hid]??null;
            $qty=[];
            if ($host && $line['kind']==='new' && (int)$host['order_id']===(int)$line['order_no']
                && (int)$host['client_id']===(int)$line['client_id'] && (int)$host['product_id']===(int)$pid) {
                $config=json_decode((string)$host['base_config_options'],true);
                if (is_array($config)) $qty=self::initial($config,array_keys($needed[$pid]));
            }
            $out[$id]=$qty;
            // A later upgrade can change every module value. Do not backfill old purchases
            // using current resources, even if this batch also has a renewal for the host.
            if (!$live && $line['kind']==='new') {
                unset($pending[$id]);
                continue;
            }
            foreach ($needed[$pid] as $k=>$_) {
                if (isset($qty[$k]) || (preg_match('/^sub\.(\d+)\./',$k,$m) && isset($qty['group.'.$m[1]]))) continue;
                if (strpos($k,'cloud.')===0) $cloud[$hid]=$pid;
                else $common[$hid]=$pid;
            }
        }
        $extra=[];
        foreach (['common'=>$common,'cloud'=>$cloud] as $kind=>$ids) {
            if (!$ids) continue;
            try {
                $rows=$kind==='common'?self::commonQuantities($ids):self::cloudQuantities($ids);
                foreach ($rows as $hid=>$values) $extra[$hid]=($extra[$hid]??[])+$values;
            } catch (\Throwable $e) {
                self::requireOptionalSchemaError($e);
            }
        }
        foreach ($pending as $id=>$hid) {
            $initial=$out[$id];
            foreach ($extra[$hid]??[] as $key=>$value) {
                if (preg_match('/^sub\.(\d+)\./',$key,$m) && isset($initial['group.'.$m[1]])) continue;
                if (!isset($initial[$key])) $out[$id][$key]=$value;
            }
        }
        return $out;
    }

    private static function commonQuantities(array $common): array
    {
        $out=[];
        $rows=Db::name(self::COMMON.'host_configoption')->whereIn('host_id',array_keys($common))
            ->field('host_id,configoption_id,configoption_sub_id,qty,cascade_item_id')->select();
        foreach ($rows as $r) {
            $hid=$r['host_id']; $id=$r['configoption_id']; $sub=$r['configoption_sub_id'];
            $out[$hid]['group.'.$id]=true;
            $key=$sub?'sub.'.$id.'.'.$sub:'qty.'.$id;
            if ($r['cascade_item_id']) $key='leaf.'.$id.'.'.$r['cascade_item_id'];
            $out[$hid][$key]=($out[$hid][$key]??0)+($sub?1:(int)$r['qty']);
        }
        return $out;
    }

    private static function cloudQuantities(array $cloud): array
    {
        $out=[];
        $units=Db::name('module_mf_cloud_config')->whereIn('product_id',array_values($cloud))->column('memory_unit','product_id');
        $rows=Db::name('module_mf_cloud_host_link')->whereIn('host_id',array_keys($cloud))->field('host_id,config_data')->select();
        foreach ($rows as $r) {
            $hid=$r['host_id'];
            $data=json_decode($r['config_data'],true);
            if (is_array($data)) $out[$hid]=self::cloud($data,$units[$cloud[$hid]]??'');
        }
        return $out;
    }

    public static function calculate(array $prices,array $qty): ?array
    {
        if (!isset($prices['base'])) return null;
        $base=$prices['base'];
        $sum=$base['amount'];
        if (count($prices)===1) return [$sum,'rule',$base['id']];
        $parts=['基础 #'.$base['id'].' '.Money::out($sum)];
        unset($prices['base']);
        foreach ($prices as $key=>$rule) {
            if (!$rule['amount']) continue;
            $n=$qty[$key]??null;
            if ($n===null && preg_match('/^(sub|leaf)\\./',$key) && isset($qty['group.'.explode('.',$key)[1]])) continue;
            if ($n===null || $n<0) return null;
            if (bccomp((string)$n,'0',10)===0) continue;
            $cents=bcadd(bcmul((string)$rule['amount'],(string)$n,10),'0.5',0);
            if (bccomp($cents,(string)(PHP_INT_MAX-$sum),0)>0) return null;
            $sum+=(int)$cents;
            $parts[]=$rule['label'].' #'.$rule['id'].' '.Money::out($rule['amount']).' × '.(float)$n;
        }
        return [$sum,'rule',$base['id'],implode(' + ',$parts)];
    }
}
