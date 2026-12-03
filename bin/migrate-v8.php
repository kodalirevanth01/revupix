<?php
declare(strict_types=1);if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')){http_response_code(404);exit;}
require_once __DIR__.'/../app/product.php';
function v8_column(string $table,string $name,string $type):void{if(!sql('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$name])->fetch())db()->exec("ALTER TABLE `$table` ADD `$name` $type");}
foreach(['is_owner'=>'TINYINT NOT NULL DEFAULT 0','workflow_id'=>'BIGINT UNSIGNED NULL','last_dispatch_at'=>'DATETIME NULL']as $k=>$v)v8_column('users',$k,$v);
foreach(['users','organizations']as $table)foreach(['manual_granted_by'=>'BIGINT UNSIGNED NULL','manual_reason'=>'VARCHAR(500) NULL','manual_granted_at'=>'DATETIME NULL']as $k=>$v)v8_column($table,$k,$v);
foreach(['max_video_seconds'=>'INT NOT NULL DEFAULT 3600','max_video_dimension'=>'INT NOT NULL DEFAULT 3840','max_concurrent'=>'INT NOT NULL DEFAULT 2']as $k=>$v)v8_column('plans',$k,$v);
v8_column('media','content_identity','CHAR(64) NULL');
db()->exec("CREATE TABLE IF NOT EXISTS suite_video_lifecycle(token CHAR(32) PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,clean_id BIGINT UNSIGNED NULL,brand_id BIGINT UNSIGNED NULL,name VARCHAR(255) NOT NULL,inserted_at DATETIME NOT NULL,completed_at DATETIME NULL,expired_at DATETIME NULL,reason VARCHAR(255) NULL,INDEX(user_id,expired_at,inserted_at),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
v8_column('suite_video_lifecycle','purge_json','JSON NULL');
v8_column('suite_video_lifecycle','sequence','BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE');
db()->exec('ALTER TABLE suite_video_lifecycle MODIFY inserted_at DATETIME(6) NOT NULL');
db()->exec('ALTER TABLE media MODIFY created_at TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP(6)');
db()->exec('ALTER TABLE brand_assets MODIFY created_at TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP(6)');
db()->exec("CREATE TABLE IF NOT EXISTS workflows(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,name VARCHAR(150) NOT NULL,definition JSON NOT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
db()->exec("CREATE TABLE IF NOT EXISTS workflow_runs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,media_id BIGINT UNSIGNED NOT NULL,workflow_id BIGINT UNSIGNED NULL,definition JSON NOT NULL,status VARCHAR(30) NOT NULL DEFAULT 'waiting',project_id BIGINT UNSIGNED NULL,task_id BIGINT UNSIGNED NULL,job_ids JSON NULL,error VARCHAR(500) NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE(media_id),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,FOREIGN KEY(media_id) REFERENCES media(id) ON DELETE CASCADE) ENGINE=InnoDB");
db()->exec("CREATE TABLE IF NOT EXISTS account_requests(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NULL,kind VARCHAR(30) NOT NULL,status VARCHAR(30) NOT NULL DEFAULT 'pending',reason VARCHAR(1000) NOT NULL,staff_note VARCHAR(1000) NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,completed_at DATETIME NULL,INDEX(user_id,status),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB");
db()->exec('ALTER TABLE users MODIFY last_dispatch_at DATETIME(6) NULL');
v8_column('brand_studio_tasks','started_at','DATETIME NULL');
db()->exec("CREATE TABLE IF NOT EXISTS processing_attempts(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,engine VARCHAR(10) NOT NULL,job_id BIGINT UNSIGNED NOT NULL,started_at DATETIME(6) NOT NULL,finished_at DATETIME(6) NULL,status VARCHAR(30) NOT NULL DEFAULT 'running',INDEX(user_id,started_at),INDEX(engine,job_id,finished_at),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
if((int)setting('product_version',7)<8){
 sql("UPDATE users SET is_owner=1 WHERE id=(SELECT owner_id FROM (SELECT MIN(id) AS owner_id FROM users WHERE role='admin') x)");
 if(!defined('REVUPIX_INTERNAL_MIGRATIONS'))foreach(['free_videos'=>10,'ip_free_videos'=>10,'retained_videos'=>10,'free_period'=>'day','enforce_ip'=>false,'delete_sources'=>true,'free_max_video_seconds'=>600,'free_max_video_dimension'=>1920,'free_max_concurrent'=>1,'paid_retention_unlimited'=>true]as $k=>$v)put_setting($k,$v);
 sql("INSERT IGNORE INTO suite_video_lifecycle(token,user_id,clean_id,name,inserted_at,completed_at,expired_at) SELECT m.token,b.user_id,m.id,m.name,m.created_at,IF(m.status='done',m.completed_at,NULL),m.expired_at FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.kind='video'");
 sql("INSERT IGNORE INTO suite_video_lifecycle(token,user_id,brand_id,name,inserted_at,completed_at) SELECT MD5(CONCAT('brand-asset:',a.id)),s.user_id,a.id,a.name,a.created_at,MIN(j.finished_at) FROM brand_assets a JOIN suite_accounts s ON s.brand_user_id=a.user_id JOIN brand_jobs j ON j.asset_id=a.id AND j.status='completed' LEFT JOIN suite_transfers t ON t.asset_id=a.id WHERE a.kind='video' AND a.trashed_at IS NULL AND t.id IS NULL GROUP BY a.id,s.user_id");
 put_setting('product_version',8);
}
echo "v8 ready: daily credits, FIFO video retention, owner grants and workflow tables.\n";
