'use strict';
// Static SQL/source verification. This does not execute a database migration.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '..');
const built = spawnSync('python3', ['bin/build-update-sql.py', '--check'], {cwd: root, encoding: 'utf8'});
assert.equal(built.status, 0, built.stdout + built.stderr);
const sql = fs.readFileSync(path.join(root, 'database/u328475485_watermark_update.sql'), 'utf8');
let checks = 0;
const check = (value, message) => { assert.ok(value, message); checks++; };
const statements = [];
let start = 0, quoted = false, comment = false;
let normalized = '';
for (let i = 0; i < sql.length; i++) {
  const char = sql[i];
  if (comment) { if (char === '\n') { comment = false; normalized += '\n'; } continue; }
  if (!quoted && char === '-' && sql[i + 1] === '-') { comment = true; i++; continue; }
  if (char === "'") {
    normalized += char;
    if (quoted && sql[i + 1] === "'") { normalized += sql[++i]; continue; }
    quoted = !quoted; continue;
  }
  if (char === ';' && !quoted) { statements.push(normalized.slice(start).trim()); normalized += ';'; start = normalized.length; }
  else normalized += char;
}
check(!quoted, 'SQL string literals are closed');
check(normalized.slice(start).trim() === '', 'Final SQL statement is terminated');
check(statements[0] === 'USE `u328475485_watermark`', 'Update targets the requested existing database');
check(sql.includes("BINARY DATABASE()=BINARY 'u328475485_watermark'"), 'Target preflight is case-exact');
check(sql.includes('@rv_schema_version=6') && sql.includes('@rv_suite_version=7') && sql.includes('@rv_product_version=8') && sql.includes('@rv_finish_version=1'), 'Known v8.5 baseline markers are required');
for (const field of ['workspace', 'saas', 'cloud']) check(sql.includes(`@rv_${field}_version IN (0,1)`), `Newer ${field} schemas are rejected`);
const prepared = [];
for (const statement of statements) {
  if (!statement.startsWith('SET @rv_sql=')) continue;
  const match = /^SET @rv_sql=IF\(([\s\S]*),('(?:[^']|'')*'),'DO 0'\)$/.exec(statement);
  assert.ok(match, 'Every prepared operation has a safe DO 0 branch');
  prepared.push({guard: match[1], query: match[2].slice(1, -1).replaceAll("''", "'")});
}
check(prepared.length > 70, 'Complete guarded migration has been generated');
check(statements.filter(s => s === 'PREPARE rv_stmt FROM @rv_sql').length === prepared.length && statements.filter(s => s === 'EXECUTE rv_stmt').length === prepared.length && statements.filter(s => s === 'DEALLOCATE PREPARE rv_stmt').length === prepared.length, 'Every prepared operation is executed and deallocated exactly once');
check(prepared.filter(p => /^ALTER TABLE /i.test(p.query)).length === 32, 'Exactly 27 workspace and 5 SaaS columns are added');
check(prepared.filter(p => /^CREATE (?:UNIQUE )?INDEX /i.test(p.query)).length === 5, 'Three workspace and two unique SaaS indexes are added');
check(prepared.filter(p => /^CREATE TABLE IF NOT EXISTS /i.test(p.query)).length === 3, 'Only SaaS grants and the two cloud tables are created');
for (const item of prepared) {
  if (/^(ALTER TABLE|CREATE (?:UNIQUE )?INDEX|CREATE TABLE IF NOT EXISTS)/i.test(item.query)) assert.ok(item.guard.includes('@rv_ok=1'), 'Every permanent DDL statement is preflight guarded');
  if (/^(INSERT|UPDATE|CREATE TEMPORARY)/i.test(item.query)) assert.ok(/@rv_(?:ok|data_ok|backfill)=1/.test(item.guard), 'Every data or temporary-schema mutation is guarded');
  assert.ok(!/^(DROP(?! TEMPORARY)|TRUNCATE|REPLACE|CREATE (?:DATABASE|PROCEDURE|FUNCTION|TRIGGER)|SIGNAL|ROLLBACK)\b/i.test(item.query), 'No destructive or unsupported prepared statement');
}
checks += 3;
check(!statements.some(s => /^(DROP(?! TEMPORARY)|TRUNCATE|REPLACE|DELIMITER|CREATE (?:DATABASE|PROCEDURE|FUNCTION|TRIGGER))\b/i.test(s)), 'No destructive permanent SQL or routine privileges');
check(statements.filter(s => s === 'START TRANSACTION').length === 1 && statements.filter(s => s === 'ROLLBACK').length === 1, 'One data transaction has an unconditional rollback fallback');
check(prepared.filter(p => p.query === 'COMMIT').length === 1 && prepared.find(p => p.query === 'COMMIT').guard === '@rv_commit_requested=1', 'Commit is conditional on validated data and markers');
check(sql.includes('@rv_commit_affected=ROW_COUNT()') && sql.includes('@rv_commit_affected=0'), 'Final success depends on commit execution status');
for (const name of ['install', 'media', 'cloud', 'maintenance']) {
  check(sql.includes(`GET_LOCK(@rv_${name}_lock,5)`) && sql.includes(`RELEASE_LOCK(@rv_${name}_lock)`), `${name} lock is acquired and released`);
  check(sql.includes(`IS_USED_LOCK(@rv_${name}_lock)=CONNECTION_ID()`), `${name} lock ownership is verified`);
}
check(sql.includes("CONCAT('revupix-install:',LEFT(SHA2(DATABASE(),256),32))") && sql.includes("CONCAT('revupix_cloud_',LEFT(SHA2(DATABASE(),256),40))") && sql.includes("CONCAT('revupix_maintenance_',LEFT(SHA2(DATABASE(),256),40))"), 'Lock names match the PHP services');
const temps = ['rv_update_orgs_20261202', 'rv_update_members_20261202', 'rv_update_identities_20261202'];
for (const item of prepared) for (const name of temps) assert.ok((item.query.match(new RegExp(`\\b${name}\\b`, 'g')) || []).length <= 1, 'No temporary table is reopened within a query');
checks++;
check(sql.includes('@rv_workspace_version<1'), 'Existing workspace-v1 installations skip the backfill');
const identities = prepared.find(p => p.query.startsWith('INSERT INTO brand_users(')).query;
const mappings = prepared.find(p => p.query.startsWith('INSERT INTO suite_accounts(')).query;
check(identities.includes('INSERT INTO brand_users(id,') && mappings.includes('SELECT user_id,brand_user_id FROM rv_update_identities_20261202') && !mappings.includes('email'), 'New embedded identities are linked by fresh explicit IDs, never adopted by email');
check(sql.includes('@rv_identity_collision=0') && sql.includes('@rv_identity_inserted=@rv_expected_identities') && sql.includes('@rv_mapping_inserted=@rv_expected_identities'), 'Identity conflicts and incomplete inserts block commit');
check(sql.includes('@rv_org_snapshot=@rv_expected_orgs') && sql.includes('@rv_member_snapshot=@rv_expected_members') && sql.includes('@rv_identity_snapshot=@rv_expected_identities'), 'Snapshot row counts protect against partial preparation');
check(!prepared.some(p => /^UPDATE organizations\b/i.test(p.query)) && !prepared.some(p => /^UPDATE users[\s\S]*SET[^;]*\bpassword\s*=/i.test(p.query)), 'Existing organization seat limits and account passwords are not overwritten');
check(!prepared.some(p => /^INSERT INTO saas_grants\b/i.test(p.query)), 'Migration creates no unsolicited complimentary grants');
check(sql.includes('@rv_matching_teams=@rv_expected_orgs') && sql.includes('@rv_matching_members=@rv_expected_members') && sql.includes('@rv_missing_profiles=0'), 'Team and profile postconditions are required before markers');
check(sql.includes('@rv_schema_shapes_ok') && sql.includes('CHARACTER_MAXIMUM_LENGTH') && sql.includes('MIN(NON_UNIQUE)') && sql.includes('SUM(SUB_PART IS NOT NULL)=0'), 'Final schema checks validate shapes, index uniqueness and full keys');
console.log(`PASS ${checks} incremental SQL source/safety contracts. MySQL/MariaDB execution remains untested.`);
