-- Revupix 20261202.2: exact pending update for the supplied existing database.
-- Compared with upload: u328475485_watermark.sql
-- Input dump SHA256: 84d32e3918ce29f634bf2e2591da9ceb11ed23ef9ac2269af64d8825e5812701
-- Export reports MariaDB 11.8.9; main schema markers 6/7/8/1; workspace 1.
-- All 27 workspace columns and three workspace indexes are already installed.
-- Only five account columns, three tables and the two new stage markers are pending.
-- Target: u328475485_watermark. Intended for MariaDB 10.3+ with the earlier
-- creator/organization workspace migration already installed (version 1).
-- Back up first. Pause application writes and all workers while importing.
-- Import the complete file with phpMyAdmin. Stop if any statement errors.
-- Adds 5 account fields, 3 tables and 2 account demo indexes.
-- The three CREATE TABLE statements include their remaining 7 named indexes
-- and 3 primary keys. The earlier workspace/team migration is not repeated.
-- Existing same-name columns/indexes are preserved, not redefined.
-- No existing users, passwords, subscriptions, grants, provider credentials,
-- active storage choices, theme values or workspace/team rows are reset.
-- No PREPARE, EXECUTE, @variables, routines, temporary tables or DELIMITER.
-- DDL commits independently. An error can leave additive schema changes;
-- resolve it and rerun this file. Version markers have metadata guards.
-- The final result for each new stage must be APPLIED.
-- PHP/MariaDB execution was unavailable during preparation; source checks only.

-- SOURCE-SHA256 bin/migrate-saas.php 871e10d2f5b2fcf6e1fcc8b108bb46c5d728cd1504fb7a2ca27ea8531d121bfb
-- SOURCE-SHA256 bin/migrate-cloud-storage.php c47920a013f8f4ce74284ffefce18ac6921152fd1d53e42c53623a30c53250e8

-- Clear any uncommitted work left by the failed import on this connection.
ROLLBACK;
USE `u328475485_watermark`;

-- 1. Latest account and organization fields.
ALTER TABLE `u328475485_watermark`.`users`
    ADD COLUMN IF NOT EXISTS `force_password_change` TINYINT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `password_changed_at` DATETIME NULL,
    ADD COLUMN IF NOT EXISTS `provisioned_by` BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS `demo_key` VARCHAR(80) NULL;

ALTER TABLE `u328475485_watermark`.`organizations`
    ADD COLUMN IF NOT EXISTS `demo_key` VARCHAR(80) NULL;

-- 2. Complimentary grants and private cloud storage metadata.
CREATE TABLE IF NOT EXISTS `u328475485_watermark`.`saas_grants` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `u328475485_watermark`.`cloud_storage_profiles` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `u328475485_watermark`.`cloud_storage_objects` (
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
 CONSTRAINT cloud_profile_fk FOREIGN KEY (profile_id) REFERENCES `u328475485_watermark`.`cloud_storage_profiles`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Add only the two indexes on existing tables.
-- All other new indexes are already in the CREATE TABLE definitions above.
-- Existing names produce warnings and remain unchanged; guards below verify them.
CREATE UNIQUE INDEX IF NOT EXISTS `saas_demo_user` ON `u328475485_watermark`.`users` (`demo_key`);
CREATE UNIQUE INDEX IF NOT EXISTS `saas_demo_organization` ON `u328475485_watermark`.`organizations` (`demo_key`);

-- 4. Advance only these two new markers after validating their exact schema.
-- The earlier workspace marker and all provider/theme settings are untouched.
INSERT INTO `u328475485_watermark`.`settings` (name,value_json)
SELECT 'saas_schema_version','1'
WHERE EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name='workspace_schema_version'
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'')=BINARY '1'
)
AND NOT EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name IN ('saas_schema_version','cloud_storage_schema_version')
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'') NOT IN (BINARY '0',BINARY '1')
)
AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME IN ('users','organizations','saas_grants') AND TABLE_TYPE='BASE TABLE' AND UPPER(ENGINE)='INNODB')=3
AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND COLUMN_NAME='force_password_change' AND DATA_TYPE='tinyint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='0')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND COLUMN_NAME='password_changed_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND COLUMN_NAME='provisioned_by' AND DATA_TYPE='bigint' AND IS_NULLABLE='YES' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND COLUMN_NAME='demo_key' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=80 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='organizations' AND COLUMN_NAME='demo_key' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=80 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND LOWER(EXTRA) LIKE '%auto_increment%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='target_type' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=20 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='target_id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='unlimited' AND DATA_TYPE='tinyint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='0')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='video_limit' AND DATA_TYPE='int' AND IS_NULLABLE='YES' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='seats' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='1')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='concurrency_limit' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='2')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='storage_bytes' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='21474836480')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='max_video_seconds' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='3600')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='max_video_dimension' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='3840')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='starts_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='expires_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='granted_by' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='reason' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=500 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='revoked_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='revoked_by' AND DATA_TYPE='bigint' AND IS_NULLABLE='YES' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='revoke_reason' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=500 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='created_at' AND DATA_TYPE='timestamp' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND INDEX_NAME='saas_demo_user'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='demo_key'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='organizations' AND INDEX_NAME='saas_demo_organization'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='demo_key'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND INDEX_NAME='PRIMARY'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='id'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND INDEX_NAME='saas_grant_target'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='target_type,target_id,revoked_at,expires_at'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND INDEX_NAME='saas_grant_owner'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='granted_by,created_at'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
ON DUPLICATE KEY UPDATE value_json=VALUES(value_json);

INSERT INTO `u328475485_watermark`.`settings` (name,value_json)
SELECT 'cloud_storage_schema_version','1'
WHERE EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name='workspace_schema_version'
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'')=BINARY '1'
)
AND NOT EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name IN ('saas_schema_version','cloud_storage_schema_version')
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'') NOT IN (BINARY '0',BINARY '1')
)
AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME IN ('cloud_storage_profiles','cloud_storage_objects') AND TABLE_TYPE='BASE TABLE' AND UPPER(ENGINE)='INNODB')=2
AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND LOWER(EXTRA) LIKE '%auto_increment%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='provider' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=16 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='name' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=100 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='bucket' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=63 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='region' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=64 AND IS_NULLABLE='NO' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='prefix' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=120 AND IS_NULLABLE='NO' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='revupix')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='credentials_enc' AND DATA_TYPE='mediumtext' AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='enabled' AND DATA_TYPE='tinyint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='1')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='verified_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='last_test_error' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=500 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='created_by' AND DATA_TYPE='bigint' AND IS_NULLABLE='YES' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='created_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='updated_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND LOWER(EXTRA) LIKE '%auto_increment%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='profile_id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='user_id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='engine' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=16 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='resource_id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='variant' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=10 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='source_version' AND DATA_TYPE='char' AND CHARACTER_MAXIMUM_LENGTH=64 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='object_key' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=700 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='bytes' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='0')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='sha256' AND DATA_TYPE='char' AND CHARACTER_MAXIMUM_LENGTH=64 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='remote_version' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=255 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='mime' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=100 AND IS_NULLABLE='NO' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='application/octet-stream')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='status' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=24 AND IS_NULLABLE='NO' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='queued')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='attempts' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='0')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='available_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='last_error' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=500 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='lifecycle_checked_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='synced_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='created_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='updated_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='updated_at' AND REPLACE(LOWER(EXTRA),'()','') LIKE '%on update current_timestamp%')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='source_version' AND CHARACTER_SET_NAME='ascii')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='object_key' AND CHARACTER_SET_NAME='ascii')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='sha256' AND CHARACTER_SET_NAME='ascii')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='updated_at' AND REPLACE(LOWER(EXTRA),'()','') LIKE '%on update current_timestamp%')
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND INDEX_NAME='PRIMARY'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='id'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='PRIMARY'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='id'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_source_version'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='profile_id,user_id,engine,resource_id,variant,source_version'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_remote_key'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='profile_id,object_key'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_queue'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='status,available_at,id'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_account'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='user_id,engine,resource_id,variant'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_lifecycle'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='lifecycle_checked_at,id'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
 WHERE CONSTRAINT_SCHEMA='u328475485_watermark' AND TABLE_SCHEMA='u328475485_watermark'
   AND TABLE_NAME='cloud_storage_objects' AND CONSTRAINT_NAME='cloud_profile_fk'
 GROUP BY CONSTRAINT_SCHEMA,TABLE_SCHEMA,TABLE_NAME,CONSTRAINT_NAME
 HAVING COUNT(*)=1 AND MAX(COLUMN_NAME)='profile_id'
   AND MAX(REFERENCED_TABLE_SCHEMA)='u328475485_watermark'
   AND MAX(REFERENCED_TABLE_NAME)='cloud_storage_profiles'
   AND MAX(REFERENCED_COLUMN_NAME)='id'
)
ON DUPLICATE KEY UPDATE value_json=VALUES(value_json);

-- Explicitly finish the two marker writes if this connection uses autocommit=0.
COMMIT;

-- 5. Read-only completion checks; APPLIED is based on structure and marker.
SELECT CASE WHEN EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name='workspace_schema_version'
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'')=BINARY '1'
)
AND NOT EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name IN ('saas_schema_version','cloud_storage_schema_version')
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'') NOT IN (BINARY '0',BINARY '1')
)
THEN 'OK'
ELSE 'BLOCKED: earlier workspace migration must be version 1; SaaS/cloud markers must be absent, 0 or 1'
END AS prerequisite_status;

SELECT 'saas' AS update_stage,
CASE WHEN EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name='workspace_schema_version'
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'')=BINARY '1'
)
AND NOT EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name IN ('saas_schema_version','cloud_storage_schema_version')
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'') NOT IN (BINARY '0',BINARY '1')
)
AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME IN ('users','organizations','saas_grants') AND TABLE_TYPE='BASE TABLE' AND UPPER(ENGINE)='INNODB')=3
AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND COLUMN_NAME='force_password_change' AND DATA_TYPE='tinyint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='0')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND COLUMN_NAME='password_changed_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND COLUMN_NAME='provisioned_by' AND DATA_TYPE='bigint' AND IS_NULLABLE='YES' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND COLUMN_NAME='demo_key' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=80 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='organizations' AND COLUMN_NAME='demo_key' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=80 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND LOWER(EXTRA) LIKE '%auto_increment%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='target_type' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=20 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='target_id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='unlimited' AND DATA_TYPE='tinyint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='0')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='video_limit' AND DATA_TYPE='int' AND IS_NULLABLE='YES' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='seats' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='1')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='concurrency_limit' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='2')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='storage_bytes' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='21474836480')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='max_video_seconds' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='3600')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='max_video_dimension' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='3840')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='starts_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='expires_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='granted_by' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='reason' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=500 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='revoked_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='revoked_by' AND DATA_TYPE='bigint' AND IS_NULLABLE='YES' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='revoke_reason' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=500 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND COLUMN_NAME='created_at' AND DATA_TYPE='timestamp' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='users' AND INDEX_NAME='saas_demo_user'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='demo_key'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='organizations' AND INDEX_NAME='saas_demo_organization'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='demo_key'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND INDEX_NAME='PRIMARY'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='id'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND INDEX_NAME='saas_grant_target'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='target_type,target_id,revoked_at,expires_at'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='saas_grants' AND INDEX_NAME='saas_grant_owner'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='granted_by,created_at'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (SELECT 1 FROM `u328475485_watermark`.`settings` WHERE name='saas_schema_version' AND BINARY COALESCE(JSON_UNQUOTE(value_json),'')=BINARY '1')
THEN 'APPLIED'
ELSE 'NOT READY: inspect earlier SQL errors, existing column/index definitions and prerequisite_status'
END AS update_status;

SELECT 'cloud' AS update_stage,
CASE WHEN EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name='workspace_schema_version'
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'')=BINARY '1'
)
AND NOT EXISTS (
    SELECT 1 FROM `u328475485_watermark`.`settings`
    WHERE name IN ('saas_schema_version','cloud_storage_schema_version')
      AND BINARY COALESCE(JSON_UNQUOTE(value_json),'') NOT IN (BINARY '0',BINARY '1')
)
AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME IN ('cloud_storage_profiles','cloud_storage_objects') AND TABLE_TYPE='BASE TABLE' AND UPPER(ENGINE)='INNODB')=2
AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND LOWER(EXTRA) LIKE '%auto_increment%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='provider' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=16 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='name' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=100 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='bucket' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=63 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='region' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=64 AND IS_NULLABLE='NO' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='prefix' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=120 AND IS_NULLABLE='NO' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='revupix')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='credentials_enc' AND DATA_TYPE='mediumtext' AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='enabled' AND DATA_TYPE='tinyint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='1')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='verified_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='last_test_error' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=500 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='created_by' AND DATA_TYPE='bigint' AND IS_NULLABLE='YES' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='created_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='updated_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND LOWER(EXTRA) LIKE '%auto_increment%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='profile_id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='user_id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='engine' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=16 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='resource_id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='variant' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=10 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='source_version' AND DATA_TYPE='char' AND CHARACTER_MAXIMUM_LENGTH=64 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='object_key' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=700 AND IS_NULLABLE='NO')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='bytes' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='0')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='sha256' AND DATA_TYPE='char' AND CHARACTER_MAXIMUM_LENGTH=64 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='remote_version' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=255 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='mime' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=100 AND IS_NULLABLE='NO' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='application/octet-stream')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='status' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=24 AND IS_NULLABLE='NO' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='queued')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='attempts' AND DATA_TYPE='int' AND IS_NULLABLE='NO' AND LOWER(COLUMN_TYPE) NOT LIKE '%unsigned%' AND TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))='0')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='available_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='last_error' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH=500 AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='lifecycle_checked_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='synced_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='created_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='updated_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO' AND REPLACE(LOWER(TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))),'()','')='current_timestamp')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND COLUMN_NAME='updated_at' AND REPLACE(LOWER(EXTRA),'()','') LIKE '%on update current_timestamp%')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='source_version' AND CHARACTER_SET_NAME='ascii')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='object_key' AND CHARACTER_SET_NAME='ascii')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='sha256' AND CHARACTER_SET_NAME='ascii')
AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND COLUMN_NAME='updated_at' AND REPLACE(LOWER(EXTRA),'()','') LIKE '%on update current_timestamp%')
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_profiles' AND INDEX_NAME='PRIMARY'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='id'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='PRIMARY'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='id'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_source_version'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='profile_id,user_id,engine,resource_id,variant,source_version'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_remote_key'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='profile_id,object_key'
    AND MIN(NON_UNIQUE)=0 AND MAX(NON_UNIQUE)=0
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_queue'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='status,available_at,id'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_account'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='user_id,engine,resource_id,variant'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA='u328475485_watermark' AND TABLE_NAME='cloud_storage_objects' AND INDEX_NAME='cloud_lifecycle'
 GROUP BY TABLE_NAME,INDEX_NAME
 HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='lifecycle_checked_at,id'
    AND MIN(NON_UNIQUE)=1 AND MAX(NON_UNIQUE)=1
    AND SUM(SUB_PART IS NOT NULL)=0
    AND SUM(UPPER(INDEX_TYPE)<>'BTREE')=0
    AND SUM(COALESCE(COLLATION,'A')<>'A')=0
)
AND EXISTS (
 SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
 WHERE CONSTRAINT_SCHEMA='u328475485_watermark' AND TABLE_SCHEMA='u328475485_watermark'
   AND TABLE_NAME='cloud_storage_objects' AND CONSTRAINT_NAME='cloud_profile_fk'
 GROUP BY CONSTRAINT_SCHEMA,TABLE_SCHEMA,TABLE_NAME,CONSTRAINT_NAME
 HAVING COUNT(*)=1 AND MAX(COLUMN_NAME)='profile_id'
   AND MAX(REFERENCED_TABLE_SCHEMA)='u328475485_watermark'
   AND MAX(REFERENCED_TABLE_NAME)='cloud_storage_profiles'
   AND MAX(REFERENCED_COLUMN_NAME)='id'
)
AND EXISTS (SELECT 1 FROM `u328475485_watermark`.`settings` WHERE name='cloud_storage_schema_version' AND BINARY COALESCE(JSON_UNQUOTE(value_json),'')=BINARY '1')
THEN 'APPLIED'
ELSE 'NOT READY: inspect earlier SQL errors, existing column/index definitions and prerequisite_status'
END AS update_status;
