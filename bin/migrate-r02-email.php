<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/product.php';
try{
    if(!in_array('--check',$argv,true)&&!in_array('--apply',$argv,true))throw new RuntimeException('Use --check or --apply.');
    $table=(bool)sql("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications'")->fetchColumn();
    if(!$table)throw new RuntimeException('The Revupix base database is missing its notifications table. Run the existing upgrade before this migration.');
    $column=sql("SELECT DATA_TYPE,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications' AND COLUMN_NAME='mail_org_id'")->fetch();
    if(!$column&&in_array('--apply',$argv,true)){
        db()->exec('ALTER TABLE notifications ADD COLUMN mail_org_id BIGINT UNSIGNED NULL DEFAULT NULL');
        $column=sql("SELECT DATA_TYPE,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications' AND COLUMN_NAME='mail_org_id'")->fetch();
    }
    if($column&&($column['DATA_TYPE']!=='bigint'||!str_contains(strtolower($column['COLUMN_TYPE']),'unsigned')||$column['IS_NULLABLE']!=='YES'))throw new RuntimeException('Existing mail_org_id column is not compatible; no destructive change made.');
    echo $column?"R02 email database ready. Existing notification rows and account data preserved.\n":"R02 email migration pending: one nullable notification column. Run --apply after backup.\n";
    exit($column?0:2);
}catch(Throwable $e){fwrite(STDERR,'Migration failed: '.($e instanceof PDOException?'Database operation failed; review the private server log.':$e->getMessage()).PHP_EOL);exit(1);}
