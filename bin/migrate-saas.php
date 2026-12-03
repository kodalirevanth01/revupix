<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'&&!defined('REVUPIX_INTERNAL_MIGRATIONS')){http_response_code(404);exit;}
require_once __DIR__.'/../app/product.php';
if(!function_exists('saas_migration_column')){
    function saas_migration_column(string $table,string $name,string $definition): void {
        if(!sql('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$name])->fetch())db()->exec("ALTER TABLE `$table` ADD COLUMN `$name` $definition");
    }
}
foreach(['force_password_change'=>'TINYINT NOT NULL DEFAULT 0','password_changed_at'=>'DATETIME NULL','provisioned_by'=>'BIGINT UNSIGNED NULL','demo_key'=>'VARCHAR(80) NULL'] as $name=>$definition)saas_migration_column('users',$name,$definition);
saas_migration_column('organizations','demo_key','VARCHAR(80) NULL');
foreach(['users'=>'saas_demo_user','organizations'=>'saas_demo_organization'] as $table=>$index){
    if(!sql('SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?',[$table,$index])->fetch())db()->exec("CREATE UNIQUE INDEX `$index` ON `$table` (demo_key)");
}
db()->exec("CREATE TABLE IF NOT EXISTS saas_grants (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_type VARCHAR(20) NOT NULL,target_id BIGINT UNSIGNED NOT NULL,
    unlimited TINYINT NOT NULL DEFAULT 0,video_limit INT UNSIGNED NULL,
    seats INT NOT NULL DEFAULT 1,concurrency_limit INT NOT NULL DEFAULT 2,
    storage_bytes BIGINT UNSIGNED NOT NULL DEFAULT 21474836480,
    max_video_seconds INT NOT NULL DEFAULT 3600,max_video_dimension INT NOT NULL DEFAULT 3840,
    starts_at DATETIME NOT NULL,expires_at DATETIME NULL,
    granted_by BIGINT UNSIGNED NOT NULL,reason VARCHAR(500) NOT NULL,
    revoked_at DATETIME NULL,revoked_by BIGINT UNSIGNED NULL,revoke_reason VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX saas_grant_target(target_type,target_id,revoked_at,expires_at),
    INDEX saas_grant_owner(granted_by,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$actualColumns=sql("SELECT CONCAT(TABLE_NAME,'.',COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','organizations','saas_grants')")->fetchAll(PDO::FETCH_COLUMN);
if(array_diff(saas_required_columns(),$actualColumns))throw new RuntimeException('The SaaS schema is incomplete. Inspect the existing saas_grants table before retrying.');
put_setting('saas_schema_version',1);
saas_schema_ready(true);saas_auth_columns_ready(true);
echo "SaaS owner schema ready. No accounts, credentials or complimentary grants were created automatically.\n";
