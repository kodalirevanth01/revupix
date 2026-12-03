<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')){http_response_code(404);exit;}
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/finish-data-upgrade.php';
function commerce_column(string $table,string $field,string $type):void{
    if(!sql('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$field])->fetchColumn()){
        db()->exec("ALTER TABLE `$table` ADD COLUMN `$field` $type");
    }
}
foreach(['brand_jobs','brand_studio_tasks','workflow_runs'] as $table){
    commerce_column($table,'available_at','DATETIME NULL');
    commerce_column($table,'retry_count','INT NOT NULL DEFAULT 0');
}
commerce_column('billing_invoices','plan_id','BIGINT UNSIGNED NULL');
commerce_column('billing_invoices','seats','INT NULL');
backfill_billing_invoice_plans();
db()->exec("CREATE TABLE IF NOT EXISTS billing_changes(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,subscription_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,plan_id BIGINT UNSIGNED NOT NULL,seats INT NOT NULL,effective_at DATETIME NULL,status VARCHAR(30) NOT NULL DEFAULT 'requesting',provider_ref VARCHAR(255) NULL,detail JSON NULL,error VARCHAR(1000) NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(subscription_id,status)) ENGINE=InnoDB");
commerce_column('billing_changes','replacement_subscription','BIGINT UNSIGNED NULL');
echo "Billing changes and workflow recovery ready.\n";
