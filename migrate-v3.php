<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')){http_response_code(404);exit;}
require_once __DIR__.'/../app/product.php';
foreach(['period_start','period_end','charged_at']as $column){
    if(!(int)sql('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',['usage_reservations',$column])->fetchColumn())db()->exec('ALTER TABLE usage_reservations ADD COLUMN '.$column.' DATETIME NULL');
}
// Apply the requested policy once; later upgrades preserve administrator changes.
if((int)setting('schema_version',2)<3){
    db()->beginTransaction();
    try{if(!defined('REVUPIX_INTERNAL_MIGRATIONS')){put_setting('free_videos',200);put_setting('ip_free_videos',200);}put_setting('schema_version',3);db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
}
foreach(['business_name'=>'','business_address'=>'','refund_policy'=>'','additional_terms'=>'']as $name=>$value)sql('INSERT IGNORE INTO settings(name,value_json) VALUES(?,?)',[$name,json_encode($value)]);
sql('UPDATE usage_reservations SET charged_at=created_at WHERE state=\'used\' AND charged_at IS NULL');
echo "Weekly allowance schema ready: current settings preserved after first migration.\n";
