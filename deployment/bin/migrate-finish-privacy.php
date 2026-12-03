<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')) { http_response_code(404); exit; }
require_once __DIR__.'/../app/product.php';
db()->exec("CREATE TABLE IF NOT EXISTS erasure_jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id BIGINT UNSIGNED NOT NULL UNIQUE,
    user_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'queued', manifest JSON NULL,
    error VARCHAR(1000) NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL, INDEX erasure_queue(status,id)
) ENGINE=InnoDB");
db()->exec("CREATE TABLE IF NOT EXISTS ownership_transfers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(30) NOT NULL,
    target_id BIGINT UNSIGNED NOT NULL, from_user BIGINT UNSIGNED NOT NULL,
    to_user BIGINT UNSIGNED NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'pending',
    expires_at DATETIME NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX recipient(to_user,status), INDEX target(kind,target_id,status)
) ENGINE=InnoDB");
echo "Account erasure and ownership transfer tables ready.\n";
