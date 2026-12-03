<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')) { http_response_code(404); exit; }
require_once __DIR__.'/../app/product.php';

// Additive, repeatable. Do not cascade object rows when an account disappears:
// their private remote copies must still be removed by the lifecycle worker.
db()->exec("CREATE TABLE IF NOT EXISTS cloud_storage_profiles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 provider VARCHAR(16) NOT NULL,
 name VARCHAR(100) NOT NULL,
 bucket VARCHAR(63) NOT NULL,
 region VARCHAR(64) NOT NULL DEFAULT '',
 prefix VARCHAR(120) NOT NULL DEFAULT 'revupix',
 credentials_enc MEDIUMTEXT NOT NULL,
 enabled TINYINT NOT NULL DEFAULT 1,
 verified_at DATETIME NULL,
 last_test_error VARCHAR(500) NULL,
 created_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
db()->exec("CREATE TABLE IF NOT EXISTS cloud_storage_objects (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 profile_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 engine VARCHAR(16) NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 variant VARCHAR(10) NOT NULL,
 source_version CHAR(64) CHARACTER SET ascii NOT NULL,
 object_key VARCHAR(700) CHARACTER SET ascii NOT NULL,
 bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
 sha256 CHAR(64) CHARACTER SET ascii NULL,
 remote_version VARCHAR(255) NULL,
 mime VARCHAR(100) NOT NULL DEFAULT 'application/octet-stream',
 status VARCHAR(24) NOT NULL DEFAULT 'queued',
 attempts INT NOT NULL DEFAULT 0,
 available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_error VARCHAR(500) NULL,
 lifecycle_checked_at DATETIME NULL,
 synced_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY cloud_source_version (profile_id,user_id,engine,resource_id,variant,source_version),
 UNIQUE KEY cloud_remote_key (profile_id,object_key),
 KEY cloud_queue (status,available_at,id),
 KEY cloud_account (user_id,engine,resource_id,variant),
 KEY cloud_lifecycle (lifecycle_checked_at,id),
 CONSTRAINT cloud_profile_fk FOREIGN KEY (profile_id) REFERENCES cloud_storage_profiles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
put_setting('cloud_storage_schema_version',1);
if (setting('cloud_storage_profile_id',null)===null) put_setting('cloud_storage_profile_id',0);
if (function_exists('cloud_storage_ready')) cloud_storage_ready(true);
echo "Cloud storage schema is ready. Existing files and credentials are unchanged.\n";
