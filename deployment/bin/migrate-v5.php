<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')){http_response_code(404);exit;}
require_once __DIR__.'/migrate-v4.php';
foreach(['automation_json','processing_json']as $column)if(!(int)sql('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',['media',$column])->fetchColumn())db()->exec('ALTER TABLE media ADD COLUMN '.$column.' JSON NULL');
put_setting('schema_version',5);
echo "Automatic processing and live-frame schema ready.\n";
