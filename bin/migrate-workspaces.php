<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')) { http_response_code(404); exit; }
require_once __DIR__.'/../app/product.php';

/** Additive and restartable: never replaces accounts, memberships, media or credentials. */
if (!function_exists('workspace_migration_column')) {
    function workspace_migration_column(string $table, string $column, string $definition): void {
        if (!sql('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table,$column])->fetch()) {
            db()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }
}
$workspaceColumns = [
    'users' => [
        'workspace_type' => "VARCHAR(20) NOT NULL DEFAULT 'creator'",
        'display_name' => 'VARCHAR(100) NULL',
        'timezone' => "VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata'",
        'onboarding_completed_at' => 'DATETIME NULL',
        'org_role' => "VARCHAR(20) NOT NULL DEFAULT 'member'",
    ],
    'organizations' => [
        'starter_seats' => 'INT NOT NULL DEFAULT 1',
        'legal_name' => 'VARCHAR(150) NULL',
        'website' => 'VARCHAR(255) NULL',
        'industry' => 'VARCHAR(80) NULL',
        'country' => 'VARCHAR(80) NULL',
        'timezone' => "VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata'",
        'description' => 'VARCHAR(1000) NULL',
        'billing_email' => 'VARCHAR(190) NULL',
        'updated_at' => 'DATETIME NULL',
    ],
    'invitations' => [
        'role' => "VARCHAR(20) NOT NULL DEFAULT 'member'",
        'invited_by' => 'BIGINT UNSIGNED NULL',
        'revoked_at' => 'DATETIME NULL',
        'accepted_by' => 'BIGINT UNSIGNED NULL',
        'team_id' => 'BIGINT UNSIGNED NULL',
        'team_role' => "VARCHAR(20) NOT NULL DEFAULT 'editor'",
        'last_sent_at' => 'DATETIME NULL',
    ],
    'brand_teams' => [
        'org_id' => 'BIGINT UNSIGNED NULL',
        'description' => 'VARCHAR(500) NULL',
        'is_default' => 'TINYINT NOT NULL DEFAULT 0',
        'archived_at' => 'DATETIME NULL',
        'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
    ],
    'brand_team_publications' => [
        'revoked_at' => 'DATETIME NULL',
    ],
];
foreach ($workspaceColumns as $table=>$columns) {
    foreach ($columns as $column=>$definition) workspace_migration_column($table,$column,$definition);
}
foreach ([
    ['users','workspace_org_members','org_id,org_role'],
    ['invitations','workspace_pending_invites','org_id,used_at,revoked_at,expires_at'],
    ['brand_teams','workspace_org_teams','org_id,archived_at'],
] as [$table,$name,$columns]) {
    if (!sql('SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?',[$table,$name])->fetch()) {
        db()->exec("CREATE INDEX `$name` ON `$table` ($columns)");
    }
}
if ((int)setting('workspace_schema_version',0)<1) {
    sql("UPDATE users SET workspace_type='organization',onboarding_completed_at=COALESCE(onboarding_completed_at,UTC_TIMESTAMP()) WHERE org_id IS NOT NULL");
    sql("UPDATE users u JOIN organizations o ON o.id=u.org_id AND o.owner_id=u.id SET u.org_role='admin'");
    require_once __DIR__.'/../app/suite.php';
    // Backfill a real shared team for existing organizations without changing purchased seats.
    foreach (sql('SELECT o.id,o.owner_id FROM organizations o JOIN users u ON u.id=o.owner_id AND u.org_id=o.id AND u.active=1 ORDER BY o.id')->fetchAll() as $organization) {
        db()->beginTransaction();
        try {
            sql('SELECT id FROM organizations WHERE id=? FOR UPDATE',[$organization['id']]);
            if (!sql('SELECT id FROM brand_teams WHERE org_id=? AND is_default=1 LIMIT 1',[$organization['id']])->fetch()) {
                $ownerBrand=suite_profile((int)$organization['owner_id']);
                sql("INSERT INTO brand_teams(owner_id,name,org_id,description,is_default) VALUES(?,'General',?,'The shared creative team for this organization.',1)",[$ownerBrand,$organization['id']]);
                $team=(int)db()->lastInsertId();
                foreach (sql('SELECT id,org_role FROM users WHERE org_id=? AND active=1 ORDER BY id',[$organization['id']])->fetchAll() as $member) {
                    $brand=suite_profile((int)$member['id']);
                    $role=(int)$member['id']===(int)$organization['owner_id'] || $member['org_role']==='admin'?'manager':'editor';
                    sql('INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,?)',[$team,$brand,$role]);
                }
            }
            db()->commit();
        } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
    }
    put_setting('workspace_schema_version',1);
}
echo "Workspace setup ready: creator profiles, organization details, invitation lifecycle and linked creative teams. Existing data preserved.\n";
