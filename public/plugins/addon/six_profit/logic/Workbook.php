<?php
namespace addon\six_profit\logic;

/** Single-sheet OOXML with explicit inline strings. User text is never a formula. */
final class Workbook
{
    private const FIELDS=[
        'order_no'=>'订单号','item_id'=>'订单项','paid_at'=>'订单支付时间','client_name'=>'客户','product_name'=>'商品',
        'kind'=>'类型','cycle'=>'计费周期','sales'=>'成交额','discount'=>'优惠','refund'=>'退款','net'=>'净销售额',
        'cost'=>'直接成本','returned'=>'采购退回','profit'=>'毛利','margin'=>'毛利率','source'=>'成本来源'
    ];
    private const NS='http://schemas.openxmlformats.org/';
    private const SHEET='application/vnd.openxmlformats-officedocument.spreadsheetml.';
    private static function text($v): string
    {
        return htmlspecialchars((string)$v,ENT_XML1|ENT_SUBSTITUTE|ENT_DISALLOWED,'UTF-8');
    }

    private static function row(array $values,int $n,array $fields): string
    {
        $out='<row r="'.$n.'">';
        $c=0;
        foreach ($fields as $key=>$label) {
            $v=$values[$key]??null;
            $ref=chr(65+$c++).$n;
            if ($v===null) continue;
            if ($n>1 && $key==='kind') $v=$v==='new'?'新购':'续费';
            if ($n>1 && in_array($key,['sales','discount','refund','net','cost','returned','profit'],true)) {
                $out.='<c r="'.$ref.'"><v>'.self::text($v).'</v></c>';
            } else {
                $out.='<c r="'.$ref.'" t="inlineStr"><is><t>'.self::text($v).'</t></is></c>';
            }
        }
        return $out.'</row>';
    }

    public static function download(array $rows,array $fields=self::FIELDS,string $title='订单毛利'): array
    {
        $file=tempnam(function_exists('app')?app()->getRuntimePath():sys_get_temp_dir(),'spx');
        if ($file===false) throw new \RuntimeException('temp');
        try {
            $zip=new \ZipArchive();
            if ($zip->open($file,\ZipArchive::OVERWRITE)!==true) throw new \RuntimeException('zip');
            $rel=self::NS.'package/2006/relationships';
            $doc=self::NS.'officeDocument/2006/relationships';
            $ss=self::NS.'spreadsheetml/2006/main';
            $zip->addFromString('[Content_Types].xml','<Types xmlns="'.self::NS.'package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="'.self::SHEET.'sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="'.self::SHEET.'worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels','<Relationships xmlns="'.$rel.'"><Relationship Id="rId1" Type="'.$doc.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/_rels/workbook.xml.rels','<Relationships xmlns="'.$rel.'"><Relationship Id="rId1" Type="'.$doc.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml','<workbook xmlns="'.$ss.'" xmlns:r="'.$doc.'"><sheets><sheet name="'.self::text($title).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $xml='<worksheet xmlns="'.$ss.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" state="frozen"/></sheetView></sheetViews>'
                .'<cols><col min="1" max="2" width="14" customWidth="1"/><col min="3" max="5" width="24" customWidth="1"/>'
                .'<col min="6" max="16" width="16" customWidth="1"/></cols><sheetData>'.self::row($fields,1,$fields);
            $n=1;
            foreach ($rows as $r) $xml.=self::row($r,++$n,$fields);
            $zip->addFromString('xl/worksheets/sheet1.xml',$xml.'</sheetData><autoFilter ref="A1:'.chr(64+count($fields)).$n.'"/></worksheet>');
            if (!$zip->close()) throw new \RuntimeException('zip');
            return ['filename'=>$title.'-'.date('Ymd-His').'.xlsx','base64'=>base64_encode(file_get_contents($file))];
        } finally {
            unlink($file);
        }
    }
}
