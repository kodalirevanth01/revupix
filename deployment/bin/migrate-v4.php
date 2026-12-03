<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')){http_response_code(404);exit;}
require_once __DIR__.'/migrate-v3.php';
if(!(int)sql('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',['media','health_json'])->fetchColumn())db()->exec('ALTER TABLE media ADD COLUMN health_json JSON NULL');
db()->exec("ALTER TABLE jobs MODIFY type ENUM('render','preview','detect','track','health','backup','restore') NOT NULL");
put_setting('schema_version',4);
echo "Video care schema ready. Account policies preserved.\n";
