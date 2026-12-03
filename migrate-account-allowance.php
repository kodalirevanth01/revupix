<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')) exit(1);
require_once __DIR__.'/../app/product.php';
if (!sql("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='free_ip_exempt'")->fetchColumn()) {
    db()->exec('ALTER TABLE users ADD free_ip_exempt TINYINT(1) NOT NULL DEFAULT 0');
}
