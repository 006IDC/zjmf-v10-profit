<?php
// The caller supplies an initialized V10 test application. Never point this at a working site.
if (PHP_SAPI!=='cli' || getenv('SIX_DISPOSABLE_DB')!=='1' || !isset($app)) exit(1);
define('SIX_DISPOSABLE_DB',true);
$app->http->name('admin');
function check($v,$message) {
    if (!$v) throw new RuntimeException($message);
}
function emit($v) {
    echo json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
}
function api($m,$params=[],$uid=1) {
    global $app;
    $request=new \think\Request();
    $request->admin_id=$uid;
    $request->admin_name='Test';
    $request->client_id=0;
    $request->withRoute(['_plugin'=>'six_profit','_controller'=>'admin','_action'=>$m]+$params);
    $app->instance('request',$request);
    $obj=new \addon\six_profit\controller\AdminController($app);
    return $obj->$m()->getData();
}
require __DIR__.'/native_case.php';
