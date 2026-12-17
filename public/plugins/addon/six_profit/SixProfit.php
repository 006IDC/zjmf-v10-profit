<?php
namespace addon\six_profit;


class SixProfit extends \app\common\lib\Plugin
{
    public $info = [
        'name'=>'SixProfit', 'title'=>'成本利润', 'author'=>'006IDC', 'version'=>'1.1.2',
        'description'=>'按原生订单核算商品毛利，登记供应商应付与实付。卸载保留成本规则、成本快照和往来记录。'
    ];

    public function install()
    {
        if (PHP_VERSION_ID < 70300 || !extension_loaded('bcmath') || !extension_loaded('mbstring') || !class_exists('ZipArchive') || !class_exists('DOMDocument')) {
            throw new \RuntimeException('需要 PHP 7.3 或更高版本及 bcmath、mbstring、zip、dom 扩展');
        }
        \addon\six_profit\logic\Schema::install();
        return true;
    }

    public function upgrade() { return $this->install(); }
    // 卸载由宿主移除菜单、权限与事件。账本保留供同站重装使用。
    public function uninstall() { return true; }

    public function orderPaid($param)
    {
        try {
            \addon\six_profit\logic\Costs::capture((int)($param['id'] ?? 0));
        } catch (\Throwable $e) {
            error_log('SixProfit: 未能匹配付款成本，请在后台补算');
        }
    }

    public function afterHostCreateSuccess($param)
    {
        try {
            \addon\six_profit\logic\Costs::captureHost((int)($param['id'] ?? 0));
        } catch (\Throwable $e) {
            error_log('SixProfit: 未能核实开通成本，请在后台补算');
        }
    }
}
