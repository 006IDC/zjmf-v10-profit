<?php
namespace addon\six_profit\logic;

use InvalidArgumentException;

final class Input
{
    public static function check($condition,string $message): void
    {
        if (!$condition) throw new InvalidArgumentException($message);
    }

    public static function text($value,int $length,bool $required=false): string
    {
        self::check(is_scalar($value),'请输入文本');
        $text=trim((string)$value);
        self::check((!$required || $text!=='') && mb_strlen($text)<=$length,'请检查必填项及文字长度');
        return $text;
    }

    public static function id($v): int
    {
        self::check(is_scalar($v) && preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v),'请选择有效记录');
        return (int)$v;
    }

    public static function date($s): int
    {
        self::check(is_string($s) && preg_match('/^20\d\d-\d\d-\d\d$/D',$s)
            && date('Y-m-d',strtotime($s))===$s,'日期格式应为年-月-日');
        return strtotime($s);
    }

    public static function period(array $p): array
    {
        $from=self::date(($p['start']??'')?:date('Y-m-01'));
        $to=strtotime('+1 day',self::date(($p['end']??'')?:date('Y-m-d')));
        self::check($from<$to,'开始日期不能晚于结束日期');
        return [$from,$to];
    }

    public static function token(array $p): string
    {
        $s=$p['token']??'';
        self::check(is_string($s) && preg_match('/^[a-zA-Z0-9._:-]{8,128}$/D',$s),'请刷新后重新提交');
        return hash('sha256',get_admin_id().'|'.$s);
    }

    public static function page(array $rows,array $p): array
    {
        $limit=min(200,max(1,(int)($p['limit']??20)));
        $offset=(max(1,min(10000000,(int)($p['page']??1)))-1)*$limit;
        return ['list'=>array_slice($rows,$offset,$limit),'count'=>count($rows)];
    }
}
