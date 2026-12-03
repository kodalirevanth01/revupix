<?php
declare(strict_types=1);
require_once __DIR__.'/schema-indexes.php';

// This module is safe in either engine. It does not load the product or administrator API.
function saas_db(): PDO { return function_exists('platform_db') ? platform_db() : db(); }
function saas_query(string $query,array $values=[]): PDOStatement {
    $statement=saas_db()->prepare($query);$statement->execute($values);return $statement;
}
function saas_auth_columns_ready(bool $refresh=false): bool {
    static $ready=null;if($refresh)$ready=null;
    return $ready??=!!saas_query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='force_password_change'")->fetchColumn();
}
function saas_required_columns(): array {
    return ['users.force_password_change','users.password_changed_at','users.provisioned_by','users.demo_key','organizations.demo_key',
        'saas_grants.id','saas_grants.target_type','saas_grants.target_id','saas_grants.unlimited','saas_grants.video_limit',
        'saas_grants.seats','saas_grants.concurrency_limit','saas_grants.storage_bytes','saas_grants.max_video_seconds',
        'saas_grants.max_video_dimension','saas_grants.starts_at','saas_grants.expires_at','saas_grants.granted_by',
        'saas_grants.reason','saas_grants.revoked_at','saas_grants.revoked_by','saas_grants.revoke_reason','saas_grants.created_at'];
}
function saas_schema_ready(bool $refresh=false): bool {
    static $ready=null;if($refresh)$ready=null;if($ready!==null)return $ready;
    $columns=saas_query("SELECT CONCAT(TABLE_NAME,'.',COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','organizations','saas_grants')")->fetchAll(PDO::FETCH_COLUMN);
    if(array_diff(saas_required_columns(),$columns))return $ready=false;
    $version=(int)json_decode((string)saas_query("SELECT value_json FROM settings WHERE name='saas_schema_version'")->fetchColumn(),true);
    return $ready=$version===1&&schema_stage_indexes_ready(saas_db(),'saas');
}
function saas_password_change_required(int $uid): bool {
    if(!saas_auth_columns_ready())return false;
    return (bool)saas_query('SELECT force_password_change FROM users WHERE id=?',[$uid])->fetchColumn();
}
function saas_require_password_change_clear(int $uid): void {
    if(saas_password_change_required($uid))fail('Change your temporary password before using the workspace.',428);
}
function saas_forced_password_change(int $uid,array $d): array {
    $password=(string)($d['password']??'');$current=(string)($d['current_password']??$d['confirm_password']??'');
    if(strlen($password)<12||strlen($password)>72)fail('Use a password between 12 and 72 characters.');
    $pdo=saas_db();$owns=!$pdo->inTransaction();if($owns)$pdo->beginTransaction();
    try{
        $u=saas_query('SELECT id,password,active,force_password_change FROM users WHERE id=? FOR UPDATE',[$uid])->fetch();
        if(!$u||!$u['active']||!$u['force_password_change'])fail('This temporary-password change is no longer required.',409);
        if(!password_verify($current,$u['password']))fail('Enter your current temporary password.',403);
        if(password_verify($password,$u['password']))fail('Choose a new password that differs from your temporary password.');
        $hash=password_hash($password,PASSWORD_DEFAULT);
        saas_query('UPDATE users SET password=?,force_password_change=0,password_changed_at=UTC_TIMESTAMP(),session_version=session_version+1 WHERE id=?',[$hash,$uid]);
        saas_query('DELETE FROM api_tokens WHERE user_id=?',[$uid]);
        saas_query('DELETE FROM account_tokens WHERE user_id=?',[$uid]);
        saas_query('UPDATE brand_users b JOIN suite_accounts s ON s.brand_user_id=b.id SET b.password_hash=?,b.auth_version=b.auth_version+1 WHERE s.user_id=?',[$hash,$uid]);
        saas_query('DELETE t FROM brand_api_tokens t JOIN suite_accounts s ON s.brand_user_id=t.user_id WHERE s.user_id=?',[$uid]);
        saas_query('DELETE t FROM brand_studio_sessions t JOIN suite_accounts s ON s.brand_user_id=t.user_id WHERE s.user_id=?',[$uid]);
        // Never log a password or the credential response.
        saas_query("INSERT INTO audit_log(user_id,event,detail_json) VALUES(?,'account.temporary_password_changed','{}')",[$uid]);
        if($owns)$pdo->commit();
        return ['ok'=>true,'sign_in_required'=>true];
    }catch(Throwable $error){if($owns&&$pdo->inTransaction())$pdo->rollBack();throw $error;}
}

function saas_active_grant(string $target,int $id,?DateTimeImmutable $at=null): ?array {
    if(!in_array($target,['user','organization'],true)||!saas_schema_ready())return null;
    $now=($at??new DateTimeImmutable('now',new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    return saas_query('SELECT * FROM saas_grants WHERE target_type=? AND target_id=? AND revoked_at IS NULL AND starts_at<=? AND (expires_at IS NULL OR expires_at>?) ORDER BY id DESC LIMIT 1',[$target,$id,$now,$now])->fetch()?:null;
}
function saas_user_grant(int $uid,?DateTimeImmutable $at=null): ?array {
    if(!saas_schema_ready())return null;
    $org=(int)saas_query('SELECT org_id FROM users WHERE id=?',[$uid])->fetchColumn();
    return saas_active_grant($org?'organization':'user',$org?:$uid,$at);
}
