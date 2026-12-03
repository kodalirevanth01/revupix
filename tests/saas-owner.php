<?php
declare(strict_types=1);

// Install a separate disposable database first. This script must never target a live installation.
if (PHP_SAPI!=='cli' || getenv('SAAS_TEST_ALLOW')!=='1') {
    exit("Set SAAS_TEST_ALLOW=1 and configure a disposable revupix_saas_test_<8 hex> database.\n");
}
require_once __DIR__.'/../app/saas-owner.php';
require_once __DIR__.'/../app/experience.php';
$database=(string)sql('SELECT DATABASE()')->fetchColumn();
if (!preg_match('/^revupix_saas_test_[0-9a-f]{8}$/D',$database)) throw new RuntimeException('Refusing to mutate a non-disposable SaaS test database.');

$beforeUsers=(int)sql('SELECT COUNT(*) FROM users')->fetchColumn();
require __DIR__.'/../bin/migrate-workspaces.php';
require __DIR__.'/../bin/migrate-saas.php';
$beforeGrants=(int)sql('SELECT COUNT(*) FROM saas_grants')->fetchColumn();
require __DIR__.'/../bin/migrate-saas.php';
if ((int)sql('SELECT COUNT(*) FROM users')->fetchColumn()!==$beforeUsers || (int)sql('SELECT COUNT(*) FROM saas_grants')->fetchColumn()!==$beforeGrants) throw new RuntimeException('Migration created accounts or complimentary grants.');

$checks=0;$tag=bin2hex(random_bytes(5));
function saas_check(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    $checks++;echo 'PASS '.$label."\n";
}
function saas_denied(callable $action,string $label,int $status): void {
    try { $action(); } catch (AppError $error) { saas_check($error->getCode()===$status,$label);return; }
    throw new RuntimeException('FAIL: '.$label.' was allowed');
}
function saas_fixture(string $name,string $role='user',bool $owner=false): int {
    global $tag;
    sql('INSERT INTO users(name,email,password,role,is_owner,email_verified_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[
        $name,$name.'.'.$tag.'@example.test',password_hash(saas_generated_password(),PASSWORD_DEFAULT),$role,$owner?1:0,
    ]);
    return (int)db()->lastInsertId();
}
function saas_fixture_source(): array {
    return ['kind'=>'video','token'=>bin2hex(random_bytes(16)),'name'=>'Allowance fixture.mp4','duration'=>30,'width'=>1920,'height'=>1080];
}
function saas_fixture_tokens(int $uid,int $brand): void {
    $version=(int)sql('SELECT session_version FROM users WHERE id=?',[$uid])->fetchColumn();
    sql("INSERT INTO api_tokens(user_id,name,token_hash,session_version,expires_at) VALUES(?,'SaaS fixture',?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))",[$uid,bin2hex(random_bytes(32)),$version]);
    sql("INSERT INTO account_tokens(user_id,purpose,token_hash,expires_at) VALUES(?,'reset',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))",[$uid,bin2hex(random_bytes(32))]);
    sql("INSERT INTO brand_api_tokens(user_id,name,token_hash,scopes,expires_at) VALUES(?,'SaaS fixture',?,'[]',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))",[$brand,bin2hex(random_bytes(32))]);
    sql("INSERT INTO brand_studio_sessions(token,user_id,label,ip) VALUES(?,?,'SaaS fixture','127.0.0.1')",[bin2hex(random_bytes(32)),$brand]);
}
function saas_tokens_cleared(int $uid,int $brand): bool {
    return (int)sql('SELECT (SELECT COUNT(*) FROM api_tokens WHERE user_id=?)+(SELECT COUNT(*) FROM account_tokens WHERE user_id=?)+(SELECT COUNT(*) FROM brand_api_tokens WHERE user_id=?)+(SELECT COUNT(*) FROM brand_studio_sessions WHERE user_id=?)',[$uid,$uid,$brand,$brand])->fetchColumn()===0;
}

// Only migration DDL above commits. All test accounts, usage, tokens and audit records below roll back.
db()->beginTransaction();
try {
    put_setting('mail_mode','disabled');put_setting('enforce_ip',false);
    saas_check(saas_schema_ready(true)&&workspaces_schema_ready(true),'Repeatable migrations produce the complete owner/workspace schema without seeding credentials');
    $owner=saas_fixture('owner','admin',true);$administrator=saas_fixture('administrator','admin');$unrelated=saas_fixture('unrelated');
    saas_denied(fn()=>saas_owner_state($administrator),'Platform administrators cannot open owner account controls',403);
    saas_denied(fn()=>saas_create_account($unrelated,[]),'Ordinary accounts cannot provision sign-in accounts',403);
    saas_denied(fn()=>saas_grant_create($administrator,['target'=>'user','id'=>$unrelated,'unlimited'=>true,'reason'=>'No permission']),'Platform administrators cannot issue unlimited complimentary access',403);

    put_setting('public_url','');
    $personal=saas_create_account($owner,['name'=>'Individual '.$tag,'email'=>'individual.'.$tag.'@example.test','workspace_type'=>'creator','verified'=>true]);
    $uid=(int)$personal['user_id'];$temporary=$personal['credentials']['password'];
    $row=sql('SELECT * FROM users WHERE id=?',[$uid])->fetch();
    saas_check($row['role']==='user'&&!$row['is_owner']&&!$row['org_id']&&password_verify($temporary,$row['password']),'Provisioning creates an ordinary creator with a securely hashed password');
    saas_check($personal['credentials']['login_url']==='app.php#login','An unset public URL retains installation-relative canonical sign-in links');
    saas_check($temporary!==saas_generated_password()&&strlen($temporary)>=32,'Generated credentials contain fresh random material');
    saas_check(saas_password_change_required($uid)&&!dispatch_allowed($uid),'Temporary credentials block processing until changed');
    saas_denied(fn()=>saas_require_password_change_clear($uid),'Protected workspace APIs reject temporary passwords',428);
    saas_denied(fn()=>saas_create_account($owner,['name'=>'Duplicate','email'=>$row['email']]),'Duplicate email provisioning is rejected clearly',409);
    saas_check(!account_plan($uid)['paid'],'Creating a login does not automatically grant complimentary processing');
    $brand=suite_profile($uid);saas_fixture_tokens($uid,$brand);
    saas_denied(fn()=>saas_forced_password_change($uid,['current_password'=>'incorrect','password'=>saas_generated_password()]),'Temporary password replacement verifies the current credential',403);
    saas_denied(fn()=>saas_forced_password_change($uid,['current_password'=>$temporary,'password'=>$temporary]),'A temporary password cannot be retained as the final password',400);
    $newPassword=saas_generated_password();saas_forced_password_change($uid,['current_password'=>$temporary,'password'=>$newPassword]);
    $changed=sql('SELECT password,session_version FROM users WHERE id=?',[$uid])->fetch();
    saas_check(!saas_password_change_required($uid)&&password_verify($newPassword,$changed['password'])&&(int)$changed['session_version']>(int)$row['session_version'],'First sign-in replaces the password and invalidates earlier sessions');
    saas_check(saas_tokens_cleared($uid,$brand),'Password replacement revokes API tokens, reset links and editor sessions');
    saas_check(password_verify($newPassword,(string)sql('SELECT password_hash FROM brand_users WHERE id=?',[$brand])->fetchColumn()),'Password replacement updates the linked editor identity');

    $common=['target'=>'user','id'=>$uid,'unlimited'=>true,'concurrency'=>2,'storage_gb'=>23,'max_video_seconds'=>4200,'max_video_dimension'=>4096,'reason'=>'SaaS integration validation'];
    $grant=saas_grant_create($owner,$common);
    $entitlement=account_plan($uid);
    saas_check($entitlement['complimentary']&&$entitlement['limit']===null&&$entitlement['remaining']===null,'An owner unlimited grant becomes the effective video entitlement');
    saas_check($entitlement['storage_limit']===23*1073741824&&$entitlement['processing']===['max_video_seconds'=>4200,'max_video_dimension'=>4096,'max_concurrent'=>2],'Effective storage and render safety limits use the owner grant');
    $first=saas_fixture_source();reserve_video($first,$uid);settle_usage($first['token'],true);
    $scope=array_key_first($entitlement['keys']);sql('UPDATE usage_counters SET used=1000000 WHERE scope_key=?',[$scope]);
    $second=saas_fixture_source();reserve_video($second,$uid);
    saas_check(account_plan($uid)['remaining']===null&&account_plan($uid)['reserved']===1,'Unlimited access remains reservable after large recorded usage');
    settle_usage($second['token'],false);
    saas_denied(fn()=>enforce_video_limits($uid,['kind'=>'video','duration'=>4201,'width'=>1920]),'Unlimited video count still enforces duration safety limits',402);
    saas_denied(fn()=>enforce_video_limits($uid,['kind'=>'video','duration'=>30,'width'=>4097]),'Unlimited video count still enforces dimension safety limits',402);
    sql("INSERT INTO jobs(user_id,type,status,payload_json) VALUES(?,'render','running','{}')",[$uid]);$cleanJob=(int)db()->lastInsertId();
    saas_check(dispatch_allowed($uid),'One active job leaves capacity in a two-job grant');
    sql("INSERT INTO brand_studio_tasks(user_id,kind,input,status) VALUES(?,'caption','{}','processing')",[$brand]);$task=(int)db()->lastInsertId();
    saas_check(processing_active_count($uid)===2&&!dispatch_allowed($uid),'Concurrent cleanup and editor tasks share the grant dispatch limit');
    sql('DELETE FROM jobs WHERE id=?',[$cleanJob]);sql('DELETE FROM brand_studio_tasks WHERE id=?',[$task]);

    $finite=saas_grant_create($owner,array_replace($common,['unlimited'=>false,'video_limit'=>2]));
    saas_check((bool)sql('SELECT revoked_at FROM saas_grants WHERE id=?',[$grant['grant_id']])->fetchColumn(),'Replacing a grant preserves an audited revoked history');
    $videoA=saas_fixture_source();$videoB=saas_fixture_source();reserve_video($videoA,$uid);reserve_video($videoB,$uid);
    saas_denied(fn()=>reserve_video(saas_fixture_source(),$uid),'Finite grant allowance counts reserved videos before dispatch',402);
    settle_usage($videoA['token'],false);reserve_video(saas_fixture_source(),$uid);
    saas_check(account_plan($uid)['reserved']===2,'Cancelled reservations release finite grant capacity');
    $personalPlan=(int)sql("SELECT id FROM plans WHERE kind='personal' AND active=1 LIMIT 1")->fetchColumn();
    saas_check($personalPlan>0,'The disposable installation includes a personal paid plan');
    sql('UPDATE users SET plan_id=?,plan_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY) WHERE id=?',[$personalPlan,$uid]);
    saas_grant_revoke($owner,['grant_id'=>$finite['grant_id'],'reason'=>'Validate paid-plan fallback']);
    $fallback=account_plan($uid);
    saas_check($fallback['paid']&&!$fallback['grant']&&(int)$fallback['plan']['id']===$personalPlan,'Revocation restores an existing paid plan without changing billing fields');
    saas_check(saas_grant_revoke($owner,['grant_id'=>$finite['grant_id'],'reason'=>'Repeat revocation'])['already_revoked'],'Grant revocation is idempotent');
    $expires=saas_grant_create($owner,array_replace($common,['days'=>1]));
    $after=account_plan($uid,new DateTimeImmutable('+2 days',new DateTimeZone('UTC')));
    saas_check(!$after['grant']&&(int)$after['plan']['id']===$personalPlan,'Expiry restores the original paid entitlement automatically');

    put_setting('public_url','https://example.test/revupix');
    $organization=saas_create_account($owner,['name'=>'Studio Admin '.$tag,'email'=>'studio.admin.'.$tag.'@example.test','workspace_type'=>'organization','organization_name'=>'Studio '.$tag,'verified'=>true]);
    $org=(int)$organization['organization_id'];$orgOwner=(int)$organization['user_id'];
    $member=saas_create_account($owner,['name'=>'Studio Creator','email'=>'studio.creator.'.$tag.'@example.test','workspace_type'=>'member','organization_id'=>$org,'org_role'=>'member','verified'=>true]);
    $orgAdmin=saas_create_account($owner,['name'=>'Studio Manager','email'=>'studio.manager.'.$tag.'@example.test','organization_id'=>$org,'org_role'=>'admin','verified'=>true]);
    saas_check($organization['credentials']['login_url']==='https://example.test/revupix/app.php#login','Configured sign-in URLs preserve subdirectory installations');
    saas_check(organization_state($orgOwner)['current_role']==='owner'&&organization_state((int)$member['user_id'])['current_role']==='member'&&organization_state((int)$orgAdmin['user_id'])['current_role']==='admin','Owner provisioning creates organization owner, administrator and member roles');
    saas_check(count(organization_state($orgOwner)['teams'][0]['members'])===3,'Provisioned organization accounts join the real General creative team');
    saas_denied(fn()=>saas_grant_create($orgOwner,$common),'Organization owners cannot grant product-wide complimentary access',403);
    saas_denied(fn()=>saas_grant_create($owner,array_replace($common,['id'=>$member['user_id']])),'Organization members cannot receive an ineffective personal grant',409);
    organization_invite($orgOwner,['email'=>'reserved.'.$tag.'@example.test']);
    saas_denied(fn()=>saas_grant_create($owner,array_replace($common,['target'=>'organization','id'=>$org,'seats'=>3])),'Grant seat reductions include pending invitations',409);
    $orgGrant=saas_grant_create($owner,array_replace($common,['target'=>'organization','id'=>$org,'seats'=>6,'unlimited'=>false,'video_limit'=>2]));
    saas_check(organization_state($orgOwner)['seats']['limit']===6,'Organization seat capacity uses the active owner grant');
    foreach([$organization,$member,$orgAdmin] as $provisioned)saas_forced_password_change((int)$provisioned['user_id'],['current_password'=>$provisioned['credentials']['password'],'password'=>saas_generated_password()]);
    reserve_video(saas_fixture_source(),$orgOwner);reserve_video(saas_fixture_source(),(int)$member['user_id']);
    saas_denied(fn()=>reserve_video(saas_fixture_source(),(int)$orgAdmin['user_id']),'A finite organization allowance is shared across members, not multiplied per seat',402);

    saas_fixture_tokens($uid,$brand);$reset=saas_reset_account($owner,$uid);
    saas_check(saas_password_change_required($uid)&&password_verify($reset['credentials']['password'],(string)sql('SELECT password FROM users WHERE id=?',[$uid])->fetchColumn())&&saas_tokens_cleared($uid,$brand),'Owner reset issues fresh one-time credentials and revokes existing sessions and tokens');
    saas_denied(fn()=>saas_reset_account($owner,$owner),'Provisioning controls cannot reset the product-owner login',403);
    sql('UPDATE users SET active=0 WHERE id=?',[$unrelated]);
    saas_denied(fn()=>saas_reset_account($owner,$unrelated),'Disabled accounts cannot receive working temporary sign-in credentials',409);
    $state=saas_owner_state($owner);
    $serialized=json_encode($state,JSON_THROW_ON_ERROR);
    saas_check(!str_contains($serialized,$temporary)&&!str_contains($serialized,$reset['credentials']['password'])&&!str_contains($serialized,'password_hash'),'Owner state exposes account status and grant history without passwords');

    // A separately installed disposable database must not already contain starter workspaces.
    saas_check(!setting('saas_demo_setup')&&!sql('SELECT id FROM users WHERE demo_key IS NOT NULL LIMIT 1')->fetch(),'The demo fixture begins without starter credentials');
    $sample=saas_demo_create($owner);$sampleAgain=saas_demo_create($owner);
    saas_check($sample['created']&&count($sample['credentials'])===5&&!$sampleAgain['created']&&$sampleAgain['credentials']===[],'Starter setup creates five accounts once and never replays their passwords');
    saas_check(count(array_unique(array_column($sample['credentials'],'password')))===5,'Every sample creator and administrator receives a distinct generated password');
    foreach($sample['credentials'] as $credential)saas_check(account_plan((int)$credential['user_id'])['remaining']===null&&saas_password_change_required((int)$credential['user_id']),'Each starter account has unlimited complimentary access and a mandatory password change');
    $demoRecord=json_encode(setting('saas_demo_setup'),JSON_THROW_ON_ERROR);
    $auditRecords=json_encode(sql('SELECT detail_json FROM audit_log WHERE user_id=?',[$owner])->fetchAll(),JSON_THROW_ON_ERROR);
    foreach($sample['credentials'] as $credential)saas_check(!str_contains($demoRecord,$credential['password'])&&!str_contains($auditRecords,$credential['password']),'Starter passwords are absent from settings and audit records');
    echo "ALL $checks SAAS DOMAIN CHECKS PASSED\n";
} finally {
    if (db()->inTransaction()) db()->rollBack();
}
