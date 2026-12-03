<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')) { http_response_code(404); exit; }
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/finish-data-upgrade.php';

$migrationLock = 'retention-migration:'.substr(hash('sha256',(string)sql('SELECT DATABASE()')->fetchColumn()),0,32);
if (!(int)sql('SELECT GET_LOCK(?,30)',[$migrationLock])->fetchColumn()) {
    throw new RuntimeException('Another retention migration is running.');
}
try {
    $columns = [
        'retained_videos_override' => 'INT UNSIGNED NULL',
        'retention_paid' => 'TINYINT NOT NULL DEFAULT 0',
        'retention_grace_until' => 'DATETIME NULL',
    ];
    foreach ($columns as $name=>$definition) {
        if (!sql("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME=?",[$name])->fetchColumn()) {
            db()->exec("ALTER TABLE users ADD COLUMN `$name` $definition");
        }
    }
    db()->beginTransaction();
    backfill_retention_cutover();
    db()->commit();
    echo "Retention schema ready. Existing files were preserved.\n";
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    throw $e;
} finally {
    sql('SELECT RELEASE_LOCK(?)',[$migrationLock]);
}
