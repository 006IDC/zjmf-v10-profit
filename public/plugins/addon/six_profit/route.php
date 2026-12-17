<?php
use app\http\middleware\CheckAdmin;
use app\http\middleware\ParamFilter;
use think\facade\Route;

Route::group(DIR_ADMIN.'/v1', static function () {
    $reads=['setup','overview','orders','rules','history','accounts','export','options','costTemplate'];
    foreach (array_merge($reads,['rule','importCosts','adjust','rebate','rebuild','payable','payment']) as $action) {
        $method = in_array($action,$reads,true) ? 'get' : 'post';
        Route::{$method}('six_profit/'.$action,'\\addon\\six_profit\\controller\\AdminController@'.$action)
            ->append(['_plugin'=>'six_profit','_controller'=>'admin','_action'=>$action]);
    }
})->middleware([ParamFilter::class,CheckAdmin::class]);
return 1;
