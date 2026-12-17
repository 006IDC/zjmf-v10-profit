<?php
namespace addon\six_profit\controller;

use app\event\controller\PluginAdminBaseController;
use app\admin\model\PluginModel;
use app\admin\model\AuthRuleModel;
use InvalidArgumentException;

class AdminController extends PluginAdminBaseController
{
    private function respond(string $method,callable $handler)
    {
        try {
            $uid=(int)get_admin_id();
            if (!$uid || !(new PluginModel())->checkPlugin('SixProfit','addon')) {
                return json(['status'=>403,'msg'=>'请检查登录和插件启用状态']);
            }
            if ($uid!==1) {
                // Bind authorization to the actual method, including when routes share a controller.
                $auth=(new AuthRuleModel())->getAdminAuthRule($uid);
                if (!in_array(self::class.'::'.$method,$auth,true)) {
                    return json(['status'=>403,'msg'=>'无权进行此操作']);
                }
            }
            $result=$handler($this->request->param());
            return json(['status'=>200,'msg'=>lang('success_message'),'data'=>$result??[]]);
        } catch (InvalidArgumentException $e) {
            return json(['status'=>400,'msg'=>$e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('SixProfit '.$method.' '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine());
            return json(['status'=>400,'msg'=>'操作未完成，请刷新后核对记录或查看服务器日志']);
        }
    }

    public function setup() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Native::class,'setup']); }
    public function overview() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Report::class,'overview']); }
    public function orders() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Report::class,'orders']); }
    public function options() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Options::class,'choices']); }
    public function costTemplate() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\CostSheet::class,'template']); }
    public function importCosts() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\CostSheet::class,'submit']); }
    public function rules() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Costs::class,'rules']); }
    public function rule() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Costs::class,'rule']); }
    public function rebuild() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Costs::class,'rebuild']); }
    public function history() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Costs::class,'history']); }
    public function accounts() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Accounts::class,'listing']); }
    public function payable() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Accounts::class,'create']); }
    public function payment() { return $this->respond(__FUNCTION__,[\addon\six_profit\logic\Accounts::class,'pay']); }
    public function adjust()
    {
        return $this->respond(__FUNCTION__,static function($p) { \addon\six_profit\logic\Costs::change($p,false); });
    }
    public function rebate()
    {
        return $this->respond(__FUNCTION__,static function($p) { \addon\six_profit\logic\Costs::change($p,true); });
    }
    public function export()
    {
        return $this->respond(__FUNCTION__,static function($p) {
            return \addon\six_profit\logic\Workbook::download(\addon\six_profit\logic\Report::orders($p,true)['list']);
        });
    }
}
