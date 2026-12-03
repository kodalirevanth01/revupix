<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../app/product.php';
$required = [
    'users'=>['free_ip_exempt','video_limit','retained_videos_override','retention_grace_until'],
    'billing_changes'=>['subscription_id','status','replacement_subscription'],
    'ownership_transfers'=>['id'],
];
foreach ($required as $table=>$columns) {
    foreach ($columns as $column) {
        if (!sql('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column])->fetchColumn()) exit(2);
    }
}
exit((int)setting('release_85_schema',0)===1 ? 0 : 2);
