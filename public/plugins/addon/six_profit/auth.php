<?php
$permission=static function ($key,$title,$methods,$url='') {
    return ['title'=>$key,'url'=>$url,'description'=>$title,'auth_rule'=>array_map(static function ($method) {
        return 'addon\\six_profit\\controller\\AdminController::'.$method;
    },$methods)];
};
return [[
    'title'=>'auth_six_profit_group','url'=>'','parent'=>'','description'=>'成本利润',
    'child'=>[
        $permission('auth_six_profit','进入成本利润',['setup'],'index'),
        $permission('auth_six_profit_report','查看毛利和订单明细',['overview','orders','history']),
        $permission('auth_six_profit_cost','维护成本与历史补算',['rules','rule','options','costTemplate','importCosts','adjust','rebate','rebuild']),
        $permission('auth_six_profit_accounts','查看往来和登记付款',['accounts','payment','payable']),
        $permission('auth_six_profit_export','导出订单利润明细',['export']),
    ],
]];
