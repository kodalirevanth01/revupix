<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')){http_response_code(404);exit;}
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/unified-db.php';
foreach(explode(';',file_get_contents(ROOT.'/modules/brand/database/full_install.sql'))as $statement)if(trim($statement)!=='')db()->exec(brand_sql($statement));
db()->exec('CREATE TABLE IF NOT EXISTS suite_accounts (user_id BIGINT UNSIGNED PRIMARY KEY,brand_user_id BIGINT UNSIGNED NOT NULL UNIQUE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(brand_user_id) REFERENCES brand_users(id)) ENGINE=InnoDB');
db()->exec('CREATE TABLE IF NOT EXISTS suite_transfers (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,media_id BIGINT UNSIGNED NOT NULL,asset_id BIGINT UNSIGNED NOT NULL,project_id BIGINT UNSIGNED NOT NULL,sha256 CHAR(64) NOT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY(media_id,sha256),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(asset_id) REFERENCES brand_assets(id) ON DELETE CASCADE,FOREIGN KEY(project_id) REFERENCES brand_projects(id) ON DELETE CASCADE) ENGINE=InnoDB');
sql("INSERT IGNORE INTO brand_settings(name,value) VALUES('schema_version','5'),('premium_workers','1'),('worker_generation','1')");
foreach(['uploads','exports','tmp','logs']as $d)if(!is_dir(ROOT.'/modules/brand/storage/'.$d))mkdir(ROOT.'/modules/brand/storage/'.$d,0700,true);
if(!is_file(ROOT.'/modules/brand/config/auth.key'))file_put_contents(ROOT.'/modules/brand/config/auth.key',bin2hex(random_bytes(32)));
put_setting('suite_version',7);
db()->exec('CREATE OR REPLACE VIEW suite_identity AS SELECT id,active FROM users');
if(!sql("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='suite_transfers' AND COLUMN_NAME='source_token'")->fetch()){db()->exec('ALTER TABLE suite_transfers ADD source_token CHAR(32) NULL');sql('UPDATE suite_transfers t JOIN media m ON m.id=t.media_id SET t.source_token=m.token');}
if(!sql("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='brand_api_tokens' AND COLUMN_NAME='suite_version'")->fetch())db()->exec('ALTER TABLE brand_api_tokens ADD suite_version INT NOT NULL DEFAULT 0');
foreach(['suite_ready'=>'TINYINT NOT NULL DEFAULT 0','suite_token'=>'CHAR(32) NULL','suite_settled'=>'TINYINT NOT NULL DEFAULT 0']as $name=>$definition){if(!sql('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',['brand_jobs',$name])->fetch())db()->exec('ALTER TABLE brand_jobs ADD `'.$name.'` '.$definition);}
sql("UPDATE brand_jobs SET suite_settled=1 WHERE status IN ('completed','failed','cancelled') AND suite_token IS NULL");
if(!sql("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='brand_jobs' AND COLUMN_NAME='suite_notified'")->fetch()){db()->exec('ALTER TABLE brand_jobs ADD suite_notified TINYINT NOT NULL DEFAULT 0');sql("UPDATE brand_jobs SET suite_notified=1 WHERE status IN ('completed','failed','cancelled')");}
echo "Unified studio schema ready: one database, separate engine table namespaces.\n";
