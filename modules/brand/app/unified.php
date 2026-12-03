<?php
declare(strict_types=1);
require_once dirname(ROOT,2).'/app/saas-auth.php';
function platform_db():PDO {
    static $pdo;return $pdo??=new PDO(cfg('dsn'),cfg('db_user'),cfg('db_password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
}
function platform_query(string $sql,array $values=[]):PDOStatement {$s=platform_db()->prepare($sql);$s->execute($values);return $s;}
function platform_setting(string $name,mixed $default=null):mixed {$value=platform_query('SELECT value_json FROM settings WHERE name=?',[$name])->fetchColumn();return $value===false?$default:json_decode($value,true);}
/** Provision an explicitly selected, enabled product account for a private invitation. */
function unified_brand_member(string $email):?array {
    $email=strtolower(trim($email));if(!filter_var($email,FILTER_VALIDATE_EMAIL))return null;
    $u=platform_query('SELECT id,name,email,password,role,active FROM users WHERE email=? AND active=1',[$email])->fetch();if(!$u)return null;
    $lock='suite-account:'.$u['id'];if((int)platform_query('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1)fail('The account is being prepared. Try again.',409);
    $p=platform_db();try{$p->beginTransaction();$id=platform_query('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$u['id']])->fetchColumn();
        if(!$id){platform_query('INSERT INTO brand_users(name,email,password_hash,role,active) VALUES(?,?,?,?,1)',[$u['name'],$u['email'],$u['password'],$u['role']==='admin'?'admin':'member']);$id=(int)$p->lastInsertId();platform_query('INSERT INTO suite_accounts(user_id,brand_user_id) VALUES(?,?)',[$u['id'],$id]);}
        $p->commit();return ['id'=>(int)$id];
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}finally{platform_query('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function unified_processing_allowed():bool {return !platform_setting('queue_paused',false)&&disk_free_space(ROOT.'/storage')>=((float)platform_setting('minimum_free_gb',1)*1073741824)&&!is_file(dirname(ROOT,2).'/storage/maintenance');}
function unified_brand_user():?array {
    if(!empty($GLOBALS['suite_api_verified'])){$canonical=(int)platform_query('SELECT user_id FROM suite_accounts WHERE brand_user_id=?',[$GLOBALS['api_user']['id']])->fetchColumn();if(!$canonical)fail('Studio account unavailable.',401);saas_require_password_change_clear($canonical);return $GLOBALS['api_user'];}
    if(!empty($_SERVER['HTTP_AUTHORIZATION'])) return null; // Browser identity is owned by the product, never the former app.
    $u=platform_query('SELECT * FROM users WHERE id=? AND active=1',[(int)($_SESSION['uid']??0)])->fetch();
    if(!$u||(int)$u['session_version']!==(int)($_SESSION['version']??0))return null;
    if(!empty($u['force_password_change']))fail('Change your temporary password in the main workspace before opening the editor.',428);
    $row=platform_query('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$u['id']])->fetch();
    if(!$row){
        $lock='suite-account:'.$u['id'];if((int)platform_query('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1)throw new RuntimeException('Workspace is being initialized. Please retry.');
        try{
            $row=platform_query('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$u['id']])->fetch();
            if(!$row){
                // Existing addresses are linked only by the explicit migration, never guessed at sign-in.
                query('INSERT INTO users(name,email,password_hash,role,active) VALUES(?,?,?,?,?)',[$u['name'],$u['email'],$u['password'],$u['role']==='admin'?'admin':'member',$u['active']]);
                $row=['brand_user_id'=>(int)db()->lastInsertId()];platform_query('INSERT INTO suite_accounts(user_id,brand_user_id) VALUES(?,?)',[$u['id'],$row['brand_user_id']]);
            }
        }finally{platform_query('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
    query('UPDATE users SET name=?,email=?,password_hash=?,role=?,active=? WHERE id=?',[$u['name'],$u['email'],$u['password'],$u['role']==='admin'?'admin':'member',$u['active'],$row['brand_user_id']]);
    return one('SELECT id,name,email,role,active,created_at FROM users WHERE id=?',[$row['brand_user_id']]);
}
function unified_brand_guard(string $action):void {
    $canonicalId=(int)($_SESSION['uid']??0);if(!empty($GLOBALS['suite_api_verified']))$canonicalId=(int)platform_query('SELECT user_id FROM suite_accounts WHERE brand_user_id=?',[$GLOBALS['api_user']['id']])->fetchColumn();if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&$canonicalId){$key='suite-customer:'.$canonicalId;if((int)platform_query('SELECT GET_LOCK(?,5)',[$key])->fetchColumn()!==1)fail('Workspace is busy. Retry shortly.',409);register_shutdown_function(static function()use($key){try{platform_query('SELECT RELEASE_LOCK(?)',[$key]);}catch(Throwable){}});}
    if($canonicalId)saas_require_password_change_clear($canonicalId);
    if($action==='premium.performance'&&!platform_query('SELECT id FROM users WHERE id=? AND role=\'admin\' AND is_owner=1',[$canonicalId])->fetch())fail('Only the product owner can change processing configuration.',403);
    if(in_array($action,['setup','login','logout','password','password.change','account.password','account.recover'],true)||str_starts_with($action,'security.')||str_starts_with($action,'admin.')||str_starts_with($action,'user.'))fail('Manage sign-in, accounts and account security from the main workspace.',409);
    if(!empty($_SERVER['HTTP_AUTHORIZATION'])&&empty($GLOBALS['suite_api_verified']))fail('Use the scoped API endpoint for bearer access.',401);
    if($action==='premium.token-create'){$u=platform_query('SELECT mfa_secret FROM users WHERE id=?',[$_SESSION['uid']??0])->fetch();if($u&&$u['mfa_secret']&&time()-(int)($_SESSION['mfa_at']??0)>300)fail('Sign in again with your authenticator before creating an API key.',403);}
}

function unified_claim_work(string $kind):?array {
 if(!unified_processing_allowed())return null;
 $lock=(string)platform_query("SELECT CONCAT(DATABASE(),'_suite_dispatch')")->fetchColumn();if((int)platform_query('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)return null;
 $table=$kind==='job'?'brand_jobs':'brand_studio_tasks';$extra=$kind==='job'?' AND j.cancel_requested=0 AND j.trashed_at IS NULL AND j.suite_ready=1':'';
 try{if(platform_query("SELECT id FROM jobs WHERE status='running' AND type IN ('backup','restore') LIMIT 1")->fetch())return null;foreach(platform_query("SELECT * FROM (SELECT j.id,s.user_id AS canonical_id,u.role,u.org_id,u.manual_plan_id,u.manual_plan_until,u.manual_granted_at,u.plan_id,u.plan_until,u.last_dispatch_at,ROW_NUMBER() OVER(PARTITION BY s.user_id ORDER BY j.id) AS queue_rank FROM $table j JOIN suite_accounts s ON s.brand_user_id=j.user_id JOIN users u ON u.id=s.user_id WHERE j.status='queued' AND u.active=1 AND (j.available_at IS NULL OR j.available_at<=UTC_TIMESTAMP())$extra  ) candidates WHERE queue_rank=1 ORDER BY last_dispatch_at,id LIMIT 100")->fetchAll()as $c){
  $uid=(int)$c['canonical_id'];$holder=$c['org_id']?platform_query('SELECT * FROM organizations WHERE id=?',[$c['org_id']])->fetch():$c;$comp=!empty($holder['manual_plan_id'])&&!empty($holder['manual_granted_at'])&&(!$holder['manual_plan_until']||strtotime($holder['manual_plan_until'].' UTC')>time());$pid=$comp?$holder['manual_plan_id']:(($holder['plan_until']&&strtotime($holder['plan_until'].' UTC')>time())?$holder['plan_id']:0);$limit=$c['role']==='admin'?16:($pid?(int)platform_query('SELECT max_concurrent FROM plans WHERE id=?',[$pid])->fetchColumn():(int)platform_setting('free_max_concurrent',1));
  if(saas_password_change_required($uid))continue;$grant=saas_user_grant($uid);if($grant&&$c['role']!=='admin')$limit=(int)$grant['concurrency_limit'];
  $active=(int)platform_query("SELECT (SELECT COUNT(*) FROM jobs WHERE user_id=? AND status='running')+(SELECT COUNT(*) FROM brand_jobs j JOIN suite_accounts s ON s.brand_user_id=j.user_id WHERE s.user_id=? AND j.status='processing')+(SELECT COUNT(*) FROM brand_studio_tasks j JOIN suite_accounts s ON s.brand_user_id=j.user_id WHERE s.user_id=? AND j.status='processing')",[$uid,$uid,$uid])->fetchColumn();if($active>=max(1,$limit))continue;
  $pdo=platform_db();$pdo->beginTransaction();try{$row=platform_query("SELECT * FROM $table WHERE id=? AND status='queued' FOR UPDATE",[$c['id']])->fetch();if(!$row){$pdo->commit();continue;}$set=$kind==='job'?',attempts=attempts+1,progress=1,suite_ready=0':'';platform_query("UPDATE $table SET status='processing',started_at=UTC_TIMESTAMP(),heartbeat_at=UTC_TIMESTAMP()$set WHERE id=?",[$row['id']]);platform_query('UPDATE users SET last_dispatch_at=UTC_TIMESTAMP(6) WHERE id=?',[$uid]);platform_query('INSERT INTO processing_attempts(user_id,engine,job_id,started_at) VALUES(?,?,?,UTC_TIMESTAMP(6))',[$uid,$kind==='job'?'brand':'task',$row['id']]);$pdo->commit();return $row;}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }return null;}finally{platform_query('SELECT RELEASE_LOCK(?)',[$lock]);}
}
