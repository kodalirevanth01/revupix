#!/usr/bin/env python3
"""Build/check the exact-database additive update from canonical PHP migrations.

This generates SQL; it never opens a database connection or reads credentials.
"""
from __future__ import annotations

import argparse
import hashlib
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / 'database/u328475485_watermark_update.sql'
DATABASE = 'u328475485_watermark'


def quoted(value: str) -> str:
    return "'" + value.replace("'", "''") + "'"


def php_literal(value: str) -> str:
    assert value[0] == value[-1] and value[0] in "'\"", value
    return value[1:-1].replace('\\"', '"').replace("\\'", "'").replace('\\\\', '\\')


def split_definitions(body: str) -> list[str]:
    parts, start, depth, quote = [], 0, 0, None
    for index, char in enumerate(body):
        if quote:
            if char == quote:
                quote = None
        elif char in "'\"":
            quote = char
        elif char == '(':
            depth += 1
        elif char == ')':
            depth -= 1
        elif char == ',' and depth == 0:
            parts.append(body[start:index].strip())
            start = index + 1
    parts.append(body[start:].strip())
    return parts


def read_sources():
    paths = ['bin/migrate-workspaces.php', 'bin/migrate-saas.php', 'bin/migrate-cloud-storage.php']
    sources = {path: (ROOT / path).read_text() for path in paths}
    workspace, saas, cloud = (sources[path] for path in paths)
    block = re.search(r'\$workspaceColumns = \[(.*?)\n\];', workspace, re.S).group(1)
    columns = []
    for table, definitions in re.findall(r"    '(\w+)' => \[\n(.*?)\n    \],", block, re.S):
        for name, definition in re.findall(r"        '(\w+)' => (\"[^\"]*\"|'[^']*'),", definitions):
            columns.append((table, name, php_literal(definition)))
    assert len(columns) == 27, 'Workspace source shape changed; review the generator.'
    flat = re.search(r'foreach\(\[(.*?)\] as \$name=>\$definition\)', saas, re.S).group(1)
    for name, definition in re.findall(r"'(\w+)'=>('[^']*')", flat):
        columns.append(('users', name, php_literal(definition)))
    for table, name, definition in re.findall(r"saas_migration_column\('([^']+)','([^']+)','([^']+)'\);", saas):
        columns.append((table, name, definition))
    assert len(columns) == 32, 'Expected 27 workspace plus 5 SaaS columns.'
    indexes = [(table, name, fields.split(','), False) for table, name, fields in re.findall(r"\['(\w+)','(workspace_\w+)','([^']+)'\]", workspace)]
    for table, name in re.findall(r"'(users|organizations)'\s*=>\s*'(saas_demo_\w+)'", saas):
        indexes.append((table, name, ['demo_key'], True))
    assert len(indexes) == 5
    creates = []
    for source in (saas, cloud):
        creates.extend(re.findall(r'db\(\)->exec\("(CREATE TABLE IF NOT EXISTS .*?)"\);', source, re.S))
    assert len(creates) == 3
    table_columns, table_indexes = [], []
    for statement in creates:
        match = re.fullmatch(r'CREATE TABLE IF NOT EXISTS (\w+) \((.*)\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', statement, re.S)
        assert match, 'Unexpected CREATE TABLE source shape.'
        table, body = match.groups()
        for part in split_definitions(body):
            index = re.match(r'(UNIQUE KEY|KEY|INDEX) (\w+)\s*\(([^)]+)\)', part)
            if index:
                kind, name, fields = index.groups()
                table_indexes.append((table, name, fields.replace(' ', '').split(','), kind == 'UNIQUE KEY'))
            elif part.startswith(('CONSTRAINT ', 'FOREIGN KEY ', 'PRIMARY KEY ')):
                continue
            else:
                name, definition = part.split(None, 1)
                table_columns.append((table, name, definition))
                if 'PRIMARY KEY' in definition:
                    table_indexes.append((table, 'PRIMARY', [name], True))
    assert len(table_columns) == 51 and len(table_indexes) == 10
    return sources, columns, indexes, creates, table_columns, table_indexes


def baseline_tables() -> list[str]:
    hosting = (ROOT / 'app/hosting-schema.php').read_text()
    result = []
    for group in ['core', 'v2', 'v6', 'v8', 'finish']:
        block = re.search(r"'" + group + r"'\s*=>\s*\[(.*?)\],", hosting, re.S).group(1)
        result.extend(re.findall(r"'([a-z_0-9]+)'", block))
    brand = re.findall(r'CREATE TABLE IF NOT EXISTS (\w+)', (ROOT / 'modules/brand/database/full_install.sql').read_text())
    result.extend('brand_' + name for name in brand)
    result.extend(['suite_accounts', 'suite_transfers'])
    return sorted(set(result))


BASELINE_COLUMNS = {
    'users': ['id', 'name', 'email', 'password', 'role', 'active', 'session_version', 'org_id', 'is_owner', 'created_ip', 'mfa_secret', 'manual_plan_until', 'free_ip_exempt', 'retention_grace_until'],
    'batches': ['id', 'user_id', 'mask_json'],
    'media': ['id', 'batch_id', 'token', 'expected_bytes', 'source_bytes', 'output_bytes', 'charge_key', 'health_json', 'processing_json', 'upload_touched_at', 'content_identity', 'expired_at', 'completed_at'],
    'login_attempts': ['fingerprint', 'failures', 'expires_at'],
    'settings': ['name', 'value_json'],
    'plans': ['id', 'slug', 'monthly_videos', 'per_seat'],
    'organizations': ['id', 'owner_id', 'name', 'seat_limit'],
    'invitations': ['id', 'org_id', 'email', 'used_at', 'expires_at'],
    'jobs': ['media_id', 'payload_json', 'max_attempts'],
    'notifications': ['event_key', 'email_state'],
    'subscriptions': ['provider_id', 'period_end', 'cancel_at_end', 'checkout_url'],
    'backups': ['token', 'with_media'],
    'suite_accounts': ['user_id', 'brand_user_id'],
    'suite_transfers': ['source_token'],
    'suite_video_lifecycle': ['sequence'],
    'brand_users': ['id', 'name', 'email', 'password_hash', 'role', 'active'],
    'brand_teams': ['id', 'owner_id', 'name'],
    'brand_team_members': ['team_id', 'user_id', 'role'],
    'brand_team_publications': ['id', 'team_id', 'publisher_id'],
    'brand_jobs': ['suite_notified'],
    'billing_changes': ['replacement_subscription'],
    'workflow_runs': ['retry_count'],
}


def metadata_union(pairs: list[tuple[str, str]]) -> str:
    return '\n UNION ALL '.join(f'SELECT {quoted(table)} AS table_name,{quoted(column)} AS column_name' for table, column in pairs)


def expected_columns_check(pairs: list[tuple[str, str]]) -> str:
    return f"""NOT EXISTS (
 SELECT 1 FROM (
 {metadata_union(pairs)}
 ) required_columns LEFT JOIN information_schema.COLUMNS present_columns
 ON present_columns.TABLE_SCHEMA=DATABASE()
 AND present_columns.TABLE_NAME=required_columns.table_name
 AND present_columns.COLUMN_NAME=required_columns.column_name
 WHERE present_columns.COLUMN_NAME IS NULL
)"""


def index_check(indexes) -> str:
    cases = []
    for table, name, fields, unique in indexes:
        cases.append(f"""EXISTS (SELECT 1 FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME={quoted(table)} AND INDEX_NAME={quoted(name)}
 GROUP BY TABLE_NAME,INDEX_NAME HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')={quoted(','.join(fields))}
 AND MIN(NON_UNIQUE)={0 if unique else 1} AND MAX(NON_UNIQUE)={0 if unique else 1} AND SUM(SUB_PART IS NOT NULL)=0)""")
    return '\n AND '.join(cases)


def column_property_check(columns) -> str:
    """Detect an existing same-name field whose incompatible shape DDL skipped."""
    expressions = []
    for table, name, definition in columns:
        kind = re.match(r'([A-Z]+)(?:\((\d+)\))?', definition).groups()
        checks = [f"DATA_TYPE={quoted(kind[0].lower())}"]
        if kind[0] in ('VARCHAR', 'CHAR'):
            checks.append(f'CHARACTER_MAXIMUM_LENGTH={kind[1]}')
        if 'NOT NULL' in definition or 'PRIMARY KEY' in definition:
            checks.append("IS_NULLABLE='NO'")
        elif re.search(r'\bNULL\b', definition):
            checks.append("IS_NULLABLE='YES'")
        if kind[0] in ('BIGINT', 'INT', 'TINYINT'):
            checks.append("LOWER(COLUMN_TYPE) " + ('LIKE' if 'UNSIGNED' in definition else 'NOT LIKE') + " '%unsigned%'")
        if 'AUTO_INCREMENT' in definition:
            checks.append("LOWER(EXTRA) LIKE '%auto_increment%'")
        default = re.search(r"\bDEFAULT ('[^']*'|[A-Z_]+|\d+)", definition)
        if default:
            value = default.group(1).strip("'")
            normalized = "TRIM(BOTH '''' FROM COALESCE(COLUMN_DEFAULT,''))"
            if value == 'CURRENT_TIMESTAMP':
                checks.append(f"REPLACE(LOWER({normalized}),'()','')='current_timestamp'")
            else:
                checks.append(f'{normalized}={quoted(value)}')
        expressions.append(f"EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME={quoted(table)} AND COLUMN_NAME={quoted(name)} AND " + ' AND '.join(checks) + ')')
    return '\n AND '.join(expressions)


def build() -> str:
    sources, columns, indexes, creates, table_columns, table_indexes = read_sources()
    lines = [f"""-- Revupix incremental source update 20261202.2
-- TARGET DATABASE ONLY: {DATABASE}
-- Generated by bin/build-update-sql.py from the three canonical PHP migrations.
-- Existing v8.5 installation required; this is NOT a fresh-install schema.
-- Back up the database, matching application keys and files first. Stop workers
-- and put the application in maintenance before importing this entire file in
-- one connection. Do not continue after an SQL error or import selected fragments.
-- No stored procedures, routines, triggers, DELIMITER, database creation,
-- permanent DROP, TRUNCATE or REPLACE are used. CREATE TEMPORARY TABLES is needed.
-- ALTER/CREATE/INDEX DDL implicitly commits on MySQL/MariaDB. A later failure
-- can leave additive columns/tables installed; it does not roll them back.
-- Account/team backfill and settings markers use one separate transaction.
-- Rerun the whole file after resolving a reported failure; never reset data.
-- Supported application: MySQL 8.0+ or MariaDB 10.3+ (10.11+ recommended),
-- with InnoDB, JSON functions, window functions, prepared statements and
-- multiple named locks. Runtime validation is required.
"""]
    for name, content in sources.items():
        lines.append(f'-- SOURCE-SHA256 {name} {hashlib.sha256(content.encode()).hexdigest()}')
    lines.append(f"""
USE `{DATABASE}`;
SET @rv_old_time_zone=@@SESSION.time_zone;
SET SESSION time_zone='+00:00';
SET @rv_database_ok=(BINARY DATABASE()=BINARY {quoted(DATABASE)});
SET @rv_schema_version=0,@rv_suite_version=0,@rv_product_version=0,@rv_finish_version=0;
SET @rv_workspace_version=0,@rv_saas_version=0,@rv_cloud_version=0,@rv_bad_versions=1;
SET @rv_install_held=0,@rv_media_held=0,@rv_cloud_held=0,@rv_maintenance_held=0;
SET @rv_data_ok=0,@rv_committed=0,@rv_commit_requested=0,@rv_commit_affected=-1,@rv_expected_orgs=0,@rv_expected_members=0,@rv_expected_identities=0;
SET @rv_install_lock=CONCAT('revupix-install:',LEFT(SHA2(DATABASE(),256),32));
SET @rv_media_lock=CONCAT(DATABASE(),'_suite_media');
SET @rv_cloud_lock=CONCAT('revupix_cloud_',LEFT(SHA2(DATABASE(),256),40));
SET @rv_maintenance_lock=CONCAT('revupix_maintenance_',LEFT(SHA2(DATABASE(),256),40));
""")

    def prepared(statement: str, guard='@rv_ok=1', affected: str | None = None):
        lines.append(f'SET @rv_sql=IF({guard},{quoted(statement)},\'DO 0\');')
        lines.append('PREPARE rv_stmt FROM @rv_sql;')
        lines.append('EXECUTE rv_stmt;')
        if affected:
            lines.append(f'SET {affected}=ROW_COUNT();')
        lines.append('DEALLOCATE PREPARE rv_stmt;')

    base = baseline_tables()
    lines.append('-- Phase 1: read-only baseline and schema-version preflight.')
    lines.append(f"SET @rv_tables_ok=((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND UPPER(ENGINE)='INNODB' AND TABLE_NAME IN ({','.join(quoted(name) for name in base)}))={len(base)});")
    lines.append("SET @rv_view_ok=EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='suite_identity' AND TABLE_TYPE='VIEW');")
    baseline_pairs = [(table, column) for table, fields in BASELINE_COLUMNS.items() for column in fields]
    lines.append('SET @rv_columns_ok=' + expected_columns_check(baseline_pairs) + ';')
    versions = [('schema_version', '@rv_schema_version'), ('suite_version', '@rv_suite_version'), ('product_version', '@rv_product_version'), ('release_85_schema', '@rv_finish_version'), ('workspace_schema_version', '@rv_workspace_version'), ('saas_schema_version', '@rv_saas_version'), ('cloud_storage_schema_version', '@rv_cloud_version')]
    version_select = 'SELECT ' + ','.join(f"COALESCE(MAX(CASE WHEN name={quoted(name)} AND JSON_UNQUOTE(value_json) REGEXP '^[0-9]+$' THEN CAST(JSON_UNQUOTE(value_json) AS UNSIGNED) END),0)" for name, _ in versions)
    version_select += ",COALESCE(SUM(CASE WHEN NOT (JSON_UNQUOTE(value_json) REGEXP '^[0-9]+$') THEN 1 ELSE 0 END),0) INTO " + ','.join(variable for _, variable in versions) + ',@rv_bad_versions FROM settings WHERE name IN (' + ','.join(quoted(name) for name, _ in versions) + ')'
    prepared(version_select, '@rv_database_ok=1 AND @rv_tables_ok=1 AND @rv_columns_ok=1')
    lines.append("SET @rv_versions_ok=(@rv_bad_versions=0 AND @rv_schema_version=6 AND @rv_suite_version=7 AND @rv_product_version=8 AND @rv_finish_version=1 AND @rv_workspace_version IN (0,1) AND @rv_saas_version IN (0,1) AND @rv_cloud_version IN (0,1));")
    lines.append("SET @rv_target_types_ok=NOT EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('saas_grants','cloud_storage_profiles','cloud_storage_objects') AND (TABLE_TYPE<>'BASE TABLE' OR UPPER(COALESCE(ENGINE,''))<>'INNODB'));")
    lines.append('SET @rv_preflight_ok=(@rv_database_ok=1 AND @rv_tables_ok=1 AND @rv_view_ok=1 AND @rv_columns_ok=1 AND @rv_versions_ok=1 AND @rv_target_types_ok=1);')
    lines.append('SET @rv_install_held=IF(@rv_preflight_ok=1,COALESCE(GET_LOCK(@rv_install_lock,5),0),0);')
    lines.append('SET @rv_media_held=IF(@rv_install_held=1,COALESCE(GET_LOCK(@rv_media_lock,5),0),0);')
    lines.append('SET @rv_cloud_held=IF(@rv_media_held=1,COALESCE(GET_LOCK(@rv_cloud_lock,5),0),0);')
    lines.append('SET @rv_maintenance_held=IF(@rv_cloud_held=1,COALESCE(GET_LOCK(@rv_maintenance_lock,5),0),0);')
    lines.append('SET @rv_ok=(@rv_preflight_ok=1 AND @rv_install_held=1 AND @rv_media_held=1 AND @rv_cloud_held=1 AND @rv_maintenance_held=1 AND IS_USED_LOCK(@rv_install_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_media_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_cloud_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_maintenance_lock)=CONNECTION_ID());')
    lines.append("SELECT IF(@rv_ok=1,'PREFLIGHT PASSED','BLOCKED - NO APPLICATION DATA WILL CHANGE') AS preflight_status,CASE WHEN @rv_database_ok<>1 THEN 'Wrong target database' WHEN @rv_tables_ok<>1 OR @rv_view_ok<>1 OR @rv_columns_ok<>1 THEN 'Missing or incompatible v8.5 baseline; use the application upgrade first' WHEN @rv_versions_ok<>1 THEN 'Unsupported, missing or newer version markers' WHEN @rv_target_types_ok<>1 THEN 'A target table name belongs to a conflicting object or engine' WHEN @rv_ok<>1 THEN 'Application, installer, backup, cloud transfer or account maintenance is busy; stop workers and retry' ELSE 'Additive update permitted' END AS detail;")

    lines.append('\n-- Phase 2: additive DDL. Each operation is guarded independently.')
    for table, name, definition in columns:
        lines.append(f'-- ADD-COLUMN {table}.{name}: {definition}')
        prepared(f'ALTER TABLE `{table}` ADD COLUMN `{name}` {definition}', f"@rv_ok=1 AND NOT EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME={quoted(table)} AND COLUMN_NAME={quoted(name)})")
    for table, name, fields, unique in indexes:
        lines.append(f'-- ADD-INDEX {table}.{name}: {",".join(fields)} unique={int(unique)}')
        prepared(f'CREATE {"UNIQUE " if unique else ""}INDEX `{name}` ON `{table}` ({",".join(fields)})', f"@rv_ok=1 AND NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME={quoted(table)} AND INDEX_NAME={quoted(name)})")
    for create in creates:
        prepared(create)
    all_columns = columns + table_columns
    lines.append('\n-- Do not mark a partially created schema as complete.')
    lines.append('SET @rv_schema_columns_ok=' + expected_columns_check([(table, name) for table, name, _ in all_columns]) + ';')
    lines.append('SET @rv_schema_shapes_ok=' + column_property_check(all_columns) + ';')
    lines.append('SET @rv_schema_indexes_ok=' + index_check(indexes + table_indexes) + ';')
    lines.append('SET @rv_ok=(@rv_ok=1 AND @rv_schema_columns_ok=1 AND @rv_schema_shapes_ok=1 AND @rv_schema_indexes_ok=1 AND IS_USED_LOCK(@rv_install_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_media_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_cloud_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_maintenance_lock)=CONNECTION_ID());')

    lines.append("""
-- Phase 3: one transactional backfill. Temporary snapshots are each referenced
-- at most once in a query, avoiding MySQL's 'Cannot reopen table' restriction.
-- Only organizations whose active owner belongs to the organization qualify.
-- Existing default teams and every independent creative team are preserved.
DROP TEMPORARY TABLE IF EXISTS rv_update_orgs_20261202;
DROP TEMPORARY TABLE IF EXISTS rv_update_members_20261202;
DROP TEMPORARY TABLE IF EXISTS rv_update_identities_20261202;
START TRANSACTION;
SET @rv_data_ok=(@rv_ok=1);
SET @rv_backfill=(@rv_data_ok=1 AND @rv_workspace_version<1);
SET @rv_identity_collision=-1,@rv_identity_inserted=-1,@rv_mapping_inserted=-1,@rv_teams_inserted=-1,@rv_members_inserted=-1;
SET @rv_backfill_verified=0,@rv_markers_written=0,@rv_final_markers_ok=0;
SET @rv_temp_orgs_ready=0,@rv_temp_members_ready=0,@rv_temp_identities_ready=0;
SET @rv_org_snapshot=-1,@rv_member_snapshot=-1,@rv_identity_snapshot=-1;
""")
    prepared('CREATE TEMPORARY TABLE rv_update_orgs_20261202 (sequence_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,org_id BIGINT UNSIGNED NOT NULL UNIQUE,owner_id BIGINT UNSIGNED NOT NULL,team_id BIGINT UNSIGNED NULL) ENGINE=InnoDB', '@rv_data_ok=1')
    prepared("CREATE TEMPORARY TABLE rv_update_members_20261202 (user_id BIGINT UNSIGNED PRIMARY KEY,org_id BIGINT UNSIGNED NOT NULL,brand_user_id BIGINT UNSIGNED NULL,creative_role VARCHAR(20) NOT NULL) ENGINE=InnoDB", '@rv_data_ok=1')
    prepared('CREATE TEMPORARY TABLE rv_update_identities_20261202 (sequence_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL UNIQUE,brand_user_id BIGINT UNSIGNED NULL) ENGINE=InnoDB', '@rv_data_ok=1')
    prepared('SELECT COUNT(*)=0 INTO @rv_temp_orgs_ready FROM rv_update_orgs_20261202', '@rv_data_ok=1')
    prepared('SELECT COUNT(*)=0 INTO @rv_temp_members_ready FROM rv_update_members_20261202', '@rv_data_ok=1')
    prepared('SELECT COUNT(*)=0 INTO @rv_temp_identities_ready FROM rv_update_identities_20261202', '@rv_data_ok=1')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND @rv_temp_orgs_ready=1 AND @rv_temp_members_ready=1 AND @rv_temp_identities_ready=1);')
    lines.append('SET @rv_backfill=(@rv_data_ok=1 AND @rv_workspace_version<1);')
    prepared("UPDATE users SET workspace_type='organization',onboarding_completed_at=COALESCE(onboarding_completed_at,UTC_TIMESTAMP()) WHERE org_id IS NOT NULL", '@rv_backfill=1')
    prepared("UPDATE users u JOIN organizations o ON o.id=u.org_id AND o.owner_id=u.id SET u.org_role='admin'", '@rv_backfill=1')
    prepared("SELECT COUNT(*) INTO @rv_expected_orgs FROM organizations o JOIN users u ON u.id=o.owner_id AND u.org_id=o.id AND u.active=1 WHERE NOT EXISTS(SELECT 1 FROM brand_teams t WHERE t.org_id=o.id AND t.is_default=1)", '@rv_data_ok=1 AND @rv_backfill=1')
    prepared("INSERT INTO rv_update_orgs_20261202(org_id,owner_id) SELECT o.id,o.owner_id FROM organizations o JOIN users u ON u.id=o.owner_id AND u.org_id=o.id AND u.active=1 WHERE NOT EXISTS(SELECT 1 FROM brand_teams t WHERE t.org_id=o.id AND t.is_default=1) ORDER BY o.id", '@rv_data_ok=1 AND @rv_backfill=1', '@rv_org_snapshot')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR @rv_org_snapshot=@rv_expected_orgs));')
    prepared('SELECT COUNT(*) INTO @rv_expected_members FROM users u JOIN rv_update_orgs_20261202 o ON o.org_id=u.org_id WHERE u.active=1', '@rv_data_ok=1 AND @rv_backfill=1')
    prepared("INSERT INTO rv_update_members_20261202(user_id,org_id,brand_user_id,creative_role) SELECT u.id,u.org_id,a.brand_user_id,CASE WHEN u.id=o.owner_id OR u.org_role='admin' THEN 'manager' ELSE 'editor' END FROM users u JOIN rv_update_orgs_20261202 o ON o.org_id=u.org_id LEFT JOIN suite_accounts a ON a.user_id=u.id WHERE u.active=1 ORDER BY u.id", '@rv_data_ok=1 AND @rv_backfill=1', '@rv_member_snapshot')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR @rv_member_snapshot=@rv_expected_members));')
    prepared('SELECT COUNT(*) INTO @rv_expected_identities FROM rv_update_members_20261202 WHERE brand_user_id IS NULL', '@rv_data_ok=1 AND @rv_backfill=1')
    prepared('INSERT INTO rv_update_identities_20261202(user_id) SELECT user_id FROM rv_update_members_20261202 WHERE brand_user_id IS NULL ORDER BY user_id', '@rv_data_ok=1 AND @rv_backfill=1', '@rv_identity_snapshot')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR @rv_identity_snapshot=@rv_expected_identities));')
    # Email is a collision check only. Never use it to adopt/map a brand account.
    prepared("SELECT COUNT(*) INTO @rv_identity_collision FROM rv_update_identities_20261202 i JOIN users u ON u.id=i.user_id JOIN brand_users b ON CONVERT(b.email USING utf8mb4) COLLATE utf8mb4_unicode_ci=CONVERT(u.email USING utf8mb4) COLLATE utf8mb4_unicode_ci", '@rv_data_ok=1 AND @rv_backfill=1')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR @rv_identity_collision=0));')
    lines.append('SET @rv_brand_base=NULL,@rv_team_base=NULL;')
    prepared("SELECT GREATEST(COALESCE(MAX(id),0),COALESCE((SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='brand_users'),1)-1) INTO @rv_brand_base FROM brand_users", '@rv_data_ok=1 AND @rv_backfill=1')
    prepared("SELECT GREATEST(COALESCE(MAX(id),0),COALESCE((SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='brand_teams'),1)-1) INTO @rv_team_base FROM brand_teams", '@rv_data_ok=1 AND @rv_backfill=1')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR (@rv_brand_base IS NOT NULL AND @rv_team_base IS NOT NULL)));')
    lines.append('-- Fresh explicit IDs bind newly inserted identities without adopting by email.')
    prepared('UPDATE rv_update_identities_20261202 SET brand_user_id=@rv_brand_base+sequence_id', '@rv_data_ok=1 AND @rv_backfill=1')
    prepared("INSERT INTO brand_users(id,name,email,password_hash,role,active) SELECT i.brand_user_id,u.name,u.email,u.password,CASE WHEN u.role='admin' THEN 'admin' ELSE 'member' END,1 FROM rv_update_identities_20261202 i JOIN users u ON u.id=i.user_id ORDER BY i.sequence_id", '@rv_data_ok=1 AND @rv_backfill=1', '@rv_identity_inserted')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR @rv_identity_inserted=@rv_expected_identities));')
    prepared('INSERT INTO suite_accounts(user_id,brand_user_id) SELECT user_id,brand_user_id FROM rv_update_identities_20261202 ORDER BY sequence_id', '@rv_data_ok=1 AND @rv_backfill=1', '@rv_mapping_inserted')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR @rv_mapping_inserted=@rv_expected_identities));')
    prepared('UPDATE rv_update_members_20261202 m JOIN rv_update_identities_20261202 i ON i.user_id=m.user_id SET m.brand_user_id=i.brand_user_id', '@rv_data_ok=1 AND @rv_backfill=1')
    prepared('UPDATE rv_update_orgs_20261202 SET team_id=@rv_team_base+sequence_id', '@rv_data_ok=1 AND @rv_backfill=1')
    prepared("INSERT INTO brand_teams(id,owner_id,name,org_id,description,is_default) SELECT o.team_id,m.brand_user_id,'General',o.org_id,'The shared creative team for this organization.',1 FROM rv_update_orgs_20261202 o JOIN rv_update_members_20261202 m ON m.user_id=o.owner_id ORDER BY o.sequence_id", '@rv_data_ok=1 AND @rv_backfill=1', '@rv_teams_inserted')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR @rv_teams_inserted=@rv_expected_orgs));')
    prepared('INSERT INTO brand_team_members(team_id,user_id,role) SELECT o.team_id,m.brand_user_id,m.creative_role FROM rv_update_members_20261202 m JOIN rv_update_orgs_20261202 o ON o.org_id=m.org_id ORDER BY o.sequence_id,m.user_id', '@rv_data_ok=1 AND @rv_backfill=1', '@rv_members_inserted')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND (@rv_backfill=0 OR @rv_members_inserted=@rv_expected_members));')
    lines.append('SET @rv_matching_teams=0,@rv_matching_members=0,@rv_matching_identities=0,@rv_missing_profiles=0;')
    prepared("SELECT COUNT(*) INTO @rv_matching_teams FROM rv_update_orgs_20261202 o JOIN brand_teams t ON t.id=o.team_id AND t.org_id=o.org_id AND t.is_default=1 JOIN suite_accounts a ON a.user_id=o.owner_id AND a.brand_user_id=t.owner_id JOIN brand_team_members m ON m.team_id=t.id AND m.user_id=t.owner_id AND m.role='manager'", '@rv_data_ok=1 AND @rv_backfill=1')
    prepared('SELECT COUNT(*) INTO @rv_matching_members FROM rv_update_members_20261202 m JOIN rv_update_orgs_20261202 o ON o.org_id=m.org_id JOIN brand_team_members b ON b.team_id=o.team_id AND b.user_id=m.brand_user_id AND b.role=m.creative_role JOIN suite_accounts a ON a.user_id=m.user_id AND a.brand_user_id=m.brand_user_id', '@rv_data_ok=1 AND @rv_backfill=1')
    prepared('SELECT COUNT(*) INTO @rv_matching_identities FROM rv_update_identities_20261202 i JOIN suite_accounts a ON a.user_id=i.user_id AND a.brand_user_id=i.brand_user_id JOIN brand_users b ON b.id=i.brand_user_id JOIN users u ON u.id=i.user_id WHERE BINARY b.password_hash=BINARY u.password', '@rv_data_ok=1 AND @rv_backfill=1')
    prepared("SELECT COUNT(*) INTO @rv_missing_profiles FROM users u LEFT JOIN organizations o ON o.id=u.org_id AND o.owner_id=u.id WHERE u.org_id IS NOT NULL AND (u.workspace_type<>'organization' OR u.onboarding_completed_at IS NULL OR (o.id IS NOT NULL AND u.org_role<>'admin'))", '@rv_data_ok=1 AND @rv_backfill=1')
    lines.append('SET @rv_backfill_verified=(@rv_backfill=0 OR (@rv_matching_teams=@rv_expected_orgs AND @rv_matching_members=@rv_expected_members AND @rv_matching_identities=@rv_expected_identities AND @rv_missing_profiles=0));')
    lines.append('SET @rv_data_ok=(@rv_data_ok=1 AND @rv_backfill_verified=1 AND IS_USED_LOCK(@rv_install_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_media_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_cloud_lock)=CONNECTION_ID() AND IS_USED_LOCK(@rv_maintenance_lock)=CONNECTION_ID());')
    prepared("INSERT INTO settings(name,value_json) VALUES('workspace_schema_version','1'),('saas_schema_version','1'),('cloud_storage_schema_version','1') ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)", '@rv_data_ok=1')
    prepared("INSERT INTO settings(name,value_json) SELECT 'cloud_storage_profile_id','0' WHERE NOT EXISTS(SELECT 1 FROM settings WHERE name='cloud_storage_profile_id' AND JSON_TYPE(value_json)<>'NULL') ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)", '@rv_data_ok=1')
    prepared("SELECT (COUNT(*)=3 AND MIN(JSON_UNQUOTE(value_json)='1')=1) INTO @rv_final_markers_ok FROM settings WHERE name IN ('workspace_schema_version','saas_schema_version','cloud_storage_schema_version')", '@rv_data_ok=1')
    lines.append('SET @rv_commit_requested=(@rv_data_ok=1 AND @rv_final_markers_ok=1);')
    lines.append("-- COMMIT is preparable; ROLLBACK is deliberately unconditional, never prepared.")
    prepared('COMMIT', '@rv_commit_requested=1', '@rv_commit_affected')
    lines.append('SET @rv_committed=(@rv_commit_requested=1 AND @rv_commit_affected=0);')
    lines.append('ROLLBACK;')
    lines.append("""
DROP TEMPORARY TABLE IF EXISTS rv_update_orgs_20261202;
DROP TEMPORARY TABLE IF EXISTS rv_update_members_20261202;
DROP TEMPORARY TABLE IF EXISTS rv_update_identities_20261202;
SET @rv_release_maintenance=IF(@rv_maintenance_held=1,RELEASE_LOCK(@rv_maintenance_lock),NULL);
SET @rv_release_cloud=IF(@rv_cloud_held=1,RELEASE_LOCK(@rv_cloud_lock),NULL);
SET @rv_release_media=IF(@rv_media_held=1,RELEASE_LOCK(@rv_media_lock),NULL);
SET @rv_release_install=IF(@rv_install_held=1,RELEASE_LOCK(@rv_install_lock),NULL);
SET SESSION time_zone=@rv_old_time_zone;
SELECT IF(@rv_committed=1,'UPDATE COMPLETE 20261202.2','UPDATE NOT COMMITTED - REVIEW PREFLIGHT AND ANY SQL ERRORS') AS update_status,
 CASE WHEN @rv_committed=1 THEN 'Accounts, passwords, subscriptions, seat limits, settings secrets and media preserved. Validate the updated application before reopening access.'
 WHEN @rv_identity_collision>0 THEN 'An unmapped brand identity already uses an account email. No identity was adopted; resolve the mapping deliberately, then retry.'
 ELSE 'Application-data transaction rolled back. Additive DDL may remain. Keep maintenance enabled, review the first error, and rerun the entire update after correction.' END AS detail,
 @rv_committed AS committed,
 IF(@rv_committed=1 AND @rv_backfill=1,@rv_expected_orgs,0) AS general_teams_created,
 IF(@rv_committed=1 AND @rv_backfill=1,@rv_expected_members,0) AS creative_memberships_created,
 IF(@rv_committed=1 AND @rv_backfill=1,@rv_expected_identities,0) AS new_embedded_identities;
""")
    return '\n'.join(lines).rstrip() + '\n'


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true', help='Compare SQL with canonical source without writing.')
    args = parser.parse_args()
    generated = build()
    if args.check:
        if not OUTPUT.exists() or OUTPUT.read_text() != generated:
            raise SystemExit('FAIL incremental SQL differs from canonical migrations; review then regenerate.')
        print('PASS incremental SQL matches canonical sources: 32 added columns, 5 added indexes, 3 new tables, 83 final columns, 15 final indexes. MySQL execution remains required.')
    else:
        OUTPUT.parent.mkdir(parents=True, exist_ok=True)
        OUTPUT.write_text(generated)
        print(f'Generated {OUTPUT.relative_to(ROOT)} ({len(generated.encode())} bytes).')


if __name__ == '__main__':
    main()
