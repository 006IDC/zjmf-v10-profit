<?php
namespace addon\six_profit\logic;

use think\facade\Db;

final class Schema
{
    public const RULE='addon_six_profit_rule';
    public const COST='addon_six_profit_cost';
    public const ENTRY='addon_six_profit_entry';
    public const BILL='addon_six_profit_bill';
    private const TABLES=[
        self::RULE=>"id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL,
            cycle VARCHAR(100) NOT NULL, effective BIGINT NOT NULL, new_cost BIGINT NULL, renew_cost BIGINT NULL,
            admin_id INT UNSIGNED NOT NULL, created BIGINT NOT NULL, KEY applicable(product_id,effective,id)",
        self::COST=>"item_id INT UNSIGNED PRIMARY KEY, cycle VARCHAR(100) NOT NULL, amount BIGINT NOT NULL,
            source VARCHAR(24) NOT NULL, rule_id INT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL,
            created BIGINT NOT NULL",
        self::ENTRY=>"id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, item_id INT UNSIGNED NOT NULL DEFAULT 0,
            bill_id INT UNSIGNED NOT NULL DEFAULT 0, kind VARCHAR(24) NOT NULL, amount BIGINT NOT NULL,
            dated BIGINT NOT NULL, created BIGINT NOT NULL, admin_id INT UNSIGNED NOT NULL,
            note VARCHAR(255) NOT NULL, token CHAR(64) NULL UNIQUE,
            KEY item(item_id,kind), KEY by_day(kind,dated), KEY bill(bill_id,kind)",
        self::BILL=>"id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, supplier VARCHAR(100) NOT NULL,
            order_id INT UNSIGNED NOT NULL DEFAULT 0, dated BIGINT NOT NULL, amount BIGINT NOT NULL,
            created BIGINT NOT NULL, admin_id INT UNSIGNED NOT NULL, note VARCHAR(255) NOT NULL,
            token CHAR(64) NOT NULL UNIQUE, KEY due(dated)"
    ];

    public static function install(): void
    {
        foreach (self::TABLES as $name=>$fields) {
            $table=Db::name($name)->getTable();
            Db::execute("CREATE TABLE IF NOT EXISTS {$table} ({$fields}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        // Idempotent for both local upgrade and reinstall over a retained ledger.
        $columns=[
            self::RULE=>["option_key"=>"VARCHAR(80) NOT NULL DEFAULT 'base'",
                         "option_label"=>"VARCHAR(600) NOT NULL DEFAULT '商品基础成本'"],
            self::COST=>["breakdown"=>"TEXT NULL"]
        ];
        foreach ($columns as $name=>$defs) {
            $table=Db::name($name)->getTable();
            $known=array_column(Db::query("SHOW COLUMNS FROM {$table}"),'Field');
            foreach ($defs as $field=>$type) {
                if (!in_array($field,$known,true)) Db::execute("ALTER TABLE {$table} ADD COLUMN {$field} {$type}");
            }
        }
    }
}
