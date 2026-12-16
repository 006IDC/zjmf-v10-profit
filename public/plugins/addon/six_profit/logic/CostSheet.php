<?php
namespace addon\six_profit\logic;

use app\common\model\ProductModel;
use think\facade\Db;
use InvalidArgumentException;

final class CostSheet
{
    private const HEAD=['product_id'=>'商品ID','product_name'=>'商品名称','option_key'=>'项目编码','option_label'=>'成本项目',
        'cycle'=>'计费周期','new_cost'=>'新购单位成本','renew_cost'=>'续费单位成本','effective'=>'生效日期'];
    public static function template(array $p): array
    {
        $names=!empty($p['product_id'])?Native::names([Input::id($p['product_id'])]):
            ProductModel::order('id')->column('name','id');
        $rows=[];
        foreach (Options::catalog(array_keys($names)) as $id=>$items) {
            foreach ($items as $key=>$label) {
                $rows[]=['product_id'=>$id,'product_name'=>$names[$id],'option_key'=>$key,
                    'option_label'=>$label,'effective'=>date('Y-m-d')];
            }
        }
        Input::check($rows,'没有可配置的自营商品');
        Input::check(count($rows)<=5000,'模板行数超过 5000，请按商品下载');
        return Workbook::download($rows,self::HEAD,'成本导入模板');
    }

    private static function xml(\ZipArchive $z,string $name): \DOMDocument
    {
        $stat=$z->statName($name);
        Input::check($stat && $stat['size']>0 && $stat['size']<=8388608,'请使用下载的单表模板，工作表内容不能超过 8 MB');
        $raw=$z->getFromName($name,8388609);
        Input::check($raw!==false && strpos($raw,"\0")===false && stripos($raw,'<!DOCTYPE')===false,'不支持此 XML 格式');
        $doc=new \DOMDocument();
        Input::check(@$doc->loadXML($raw,LIBXML_NONET|LIBXML_COMPACT) && !$doc->doctype,'无法读取工作表');
        return $doc;
    }

    private static function text(\DOMElement $node): string
    {
        $value='';
        foreach ($node->getElementsByTagName('t') as $t) $value.=$t->textContent;
        return $value;
    }

    public static function read(string $encoded): array
    {
        Input::check(strlen($encoded)<=2796204,'文件不能超过 2 MB');
        $raw=base64_decode($encoded,true);
        Input::check($raw!==false && strlen($raw)<=2097152 && substr($raw,0,4)==="PK\x03\x04",'请选择有效的 .xlsx 文件');
        $file=tempnam(function_exists('app')?app()->getRuntimePath():sys_get_temp_dir(),'spc');
        if (!$file) throw new \RuntimeException('temp');
        $z=new \ZipArchive();
        $opened=false;
        try {
            file_put_contents($file,$raw);
            $opened=$z->open($file)===true;
            Input::check($opened && $z->numFiles<200,'工作簿无效或已加密');
            $book=self::xml($z,'xl/workbook.xml');
            Input::check($book->getElementsByTagName('sheet')->length===1,'请仅保留一张成本工作表');
            $epoch=$book->getElementsByTagName('workbookPr')->item(0);
            $mac=$epoch && in_array($epoch->getAttribute('date1904'),['1','true'],true);
            $strings=[];
            if ($z->locateName('xl/sharedStrings.xml')!==false) {
                foreach (self::xml($z,'xl/sharedStrings.xml')->getElementsByTagName('si') as $si) $strings[]=self::text($si);
            }
            $sheet=self::xml($z,'xl/worksheets/sheet1.xml');
            $rows=$sheet->getElementsByTagName('row');
            Input::check($rows->length<=5001,'每次最多读取 5000 行');
            $out=[]; $header=false;
            foreach ($rows as $row) {
                $n=(int)$row->getAttribute('r');
                $values=array_fill(0,8,'');
                foreach ($row->getElementsByTagName('c') as $cell) {
                    $type=$cell->getAttribute('t');
                    Input::check(!$cell->getElementsByTagName('f')->length,"第 {$n} 行含公式，请粘贴为数值");
                    $v=$cell->getElementsByTagName('v')->item(0);
                    $value=$v?$v->textContent:'';
                    if ($type==='inlineStr') $value=self::text($cell);
                    if ($type==='s') {
                        Input::check(isset($strings[$value]),"第 {$n} 行文本无效");
                        $value=$strings[$value];
                    }
                    $value=trim($value);
                    if ($value==='') continue;
                    Input::check(!in_array($type,['e','b'],true) && preg_match('/^([A-H])'.$n.'$/D',$cell->getAttribute('r'),$m),
                        "第 {$n} 行有错误单元格或多余列，请按模板填写");
                    $values[ord($m[1])-65]=$value;
                }
                if (!$header) {
                    Input::check($n===1 && $values===array_values(self::HEAD),'表头不符，请使用本站下载的模板');
                    $header=true;
                    continue;
                }
                if ($values[5]==='' && $values[6]==='') continue;
                if (preg_match('/^\d{5}(?:\.0+)?$/D',$values[7])) {
                    $values[7]=gmdate('Y-m-d',((int)$values[7]-($mac?24107:25569))*86400);
                }
                Input::check(!isset($out[$n]) && $n>1,'表格行号重复或无效');
                $out[$n]=array_combine(array_keys(self::HEAD),$values);
            }
            Input::check($out && count($out)<=1000,'请填写 1 至 1000 行成本，未填写两种金额的行将跳过');
            return $out;
        } finally {
            if ($opened) $z->close();
            unlink($file);
        }
    }

    private static function key(array $row): string
    {
        return json_encode([(int)$row['product_id'],$row['option_key'],$row['cycle'],(int)$row['effective']],JSON_THROW_ON_ERROR);
    }

    public static function submit(array $p): array
    {
        Input::check(is_string($p['file']??null),'请选择 Excel 文件');
        $data=self::read($p['file']);
        $ids=[];
        foreach ($data as $n=>$v) {
            Input::check(preg_match('/^[1-9]\d{0,9}$/D',$v['product_id']),"第 {$n} 行商品ID无效");
            $ids[]=(int)$v['product_id'];
        }
        $ids=array_unique($ids);
        $names=Native::names($ids);
        $catalog=Options::catalog($ids);
        $old=[];
        foreach (Db::name(Schema::RULE)->whereIn('product_id',$ids)->order('id desc')->select() as $r) {
            $key=self::key($r);
            foreach (['new_cost','renew_cost'] as $k) if (isset($r[$k]) && !isset($old[$key][$k])) $old[$key][$k]=(int)$r[$k];
        }
        $rows=$seen=$preview=[];
        foreach ($data as $n=>$v) {
            $id=(int)$v['product_id'];
            try {
                Input::check(isset($names[$id]) && trim($names[$id])===$v['product_name'],'商品ID与名称不匹配');
                $row=Costs::prepare($id,$v,$catalog);
                Input::check(trim($row['option_label'])===$v['option_label'],'项目编码与名称不匹配，请重新下载模板');
                $key=self::key($row);
                Input::check(!isset($seen[$key]),'同商品、项目、周期和日期重复，请合并为一行');
                $seen[$key]=true;
                $changed=false;
                foreach (['new_cost','renew_cost'] as $k) if (isset($row[$k]) && $row[$k]!==($old[$key][$k]??null)) $changed=true;
                if (!$changed) continue;
                $rows[]=$row;
                $preview[]=['line'=>$n]+$v;
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("第 {$n} 行，".$e->getMessage());
            }
        }
        $hash=hash('sha256',json_encode([$preview,$old,get_admin_id()],JSON_THROW_ON_ERROR));
        if (empty($p['confirm'])) return ['preview'=>$hash,'list'=>$preview,'count'=>count($rows),'skipped'=>count($data)-count($rows)];
        Input::check($rows && hash_equals($hash,(string)($p['preview']??'')),'规则或文件已变化，请重新预览');
        Db::transaction(static function () use ($rows) {
            foreach (array_chunk($rows,100) as $batch) Db::name(Schema::RULE)->insertAll($batch);
        });
        return ['added'=>count($rows)];
    }
}
