<?php
declare(strict_types=1);
require_once __DIR__.'/billing.php';
require_once __DIR__.'/organizations.php';
require_once __DIR__.'/saas-auth.php';

function saas_owner_limits(): array {
    return ['min_password_length'=>12,'max_password_length'=>72,'max_seats'=>1000,'max_concurrency'=>16,
        'max_storage_gb'=>10000,'max_video_limit'=>100000000,'max_duration_seconds'=>21600,
        'max_video_dimension'=>7680,'max_days'=>3650];
}
function saas_owner_identity(int $id): array {
    $owner=sql("SELECT id,name,email,role,is_owner,active FROM users WHERE id=? AND role='admin' AND is_owner=1 AND active=1",[$id])->fetch();
    if(!$owner)fail('Only the product owner can provision accounts or complimentary access.',403);
    if(!saas_schema_ready())fail('Apply the SaaS database update before managing accounts or complimentary access.',409);
    workspaces_require_schema();
    return $owner;
}
function saas_integer(array $d,string $key,int $default,int $min,int $max): int {
    $value=$d[$key]??$default;$number=filter_var($value,FILTER_VALIDATE_INT);
    if(is_bool($value)||$number===false||$number<$min||$number>$max)fail('Enter '.$key.' as a whole number from '.$min.' to '.$max.'.');
    return $number;
}
function saas_generated_password(): string { return 'Rv!'.rtrim(strtr(base64_encode(random_bytes(24)),'+/','-_'),'='); }
function saas_credentials(array $user,string $password,string $role,?string $organization=null): array {
    $base=rtrim(trim((string)setting('public_url','')),'/');
    return ['user_id'=>(int)$user['id'],'name'=>$user['name'],'email'=>$user['email'],'password'=>$password,
        'login_url'=>($base!==''?$base.'/':'').'app.php#login','role'=>$role,
        'organization_id'=>$user['org_id']?(int)$user['org_id']:null,'organization_name'=>$organization,
        'must_change_password'=>true];
}

/** Internal domain entry point; web callers must also pass the current-password/MFA gate. */
function saas_create_account(int $ownerId,array $d,?string $demoKey=null): array {
    saas_owner_identity($ownerId);workspaces_require_schema();
    $mode=(string)($d['password_mode']??'generate');
    if(!in_array($mode,['generate','custom'],true))fail('Choose a generated or custom temporary password.');
    $password=$mode==='generate'?saas_generated_password():(string)($d['password']??'');
    [$name,$email,$hash]=user_fields(['name'=>$d['name']??'','email'=>$d['email']??'','password'=>$password]);
    $type=(string)($d['workspace_type']??'creator');$orgId=(int)($d['organization_id']??0);
    if($orgId)$type='member';
    if(!in_array($type,['creator','organization','member'],true))fail('Choose creator, new organization or an existing organization member.');
    $role=(string)($d['org_role']??'member');if(!in_array($role,['admin','member'],true))fail('Choose organization administrator or member.');
    $verified=filter_var($d['verified']??false,FILTER_VALIDATE_BOOLEAN);
    $result=workspace_transaction(function()use($ownerId,$d,$demoKey,$name,$email,$hash,$password,$type,$orgId,$role,$verified):array{
        if(sql('SELECT id FROM users WHERE email=?',[$email])->fetch())fail('An account already exists for this email address. Reset its login or manage its organization membership instead.',409);
        $organization=null;
        if($type==='member'){
            $organization=sql('SELECT * FROM organizations WHERE id=? FOR UPDATE',[$orgId])->fetch();
            if(!$organization)fail('Choose an existing organization.',404);
            $members=(int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$orgId])->fetchColumn();
            $pending=(int)sql('SELECT COUNT(DISTINCT LOWER(email)) FROM invitations WHERE org_id=? AND LOWER(email)<>? AND used_at IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()',[$orgId,$email])->fetchColumn();
            if($members+$pending>=organization_capacity($organization))fail('This organization has no free seats. Grant more seats or revoke a pending invitation first.',409);
        }
        sql("INSERT INTO users(name,email,password,role,email_verified_at,created_ip,force_password_change,provisioned_by,demo_key) VALUES(?,?,?,'user',?,?,1,?,?)",[$name,$email,$hash,$verified?gmdate('Y-m-d H:i:s'):null,identity_hash('owner-provisioned:'.$ownerId),$ownerId,$demoKey]);
        $uid=(int)db()->lastInsertId();$organizationName=null;
        if($type==='organization'){
            $new=organization_create($uid,['name'=>(string)($d['organization_name']??''),'full_name'=>$name,'timezone'=>$d['timezone']??'Asia/Kolkata','billing_email'=>$email]);
            $orgId=(int)$new['id'];$organizationName=(string)$d['organization_name'];$credentialRole='Organization owner / administrator';
        }elseif($type==='member'){
            sql("UPDATE users SET org_id=?,org_role=?,workspace_type='organization',onboarding_completed_at=UTC_TIMESTAMP() WHERE id=?",[$orgId,$role,$uid]);
            sql('UPDATE invitations SET revoked_at=UTC_TIMESTAMP() WHERE org_id=? AND LOWER(email)=? AND used_at IS NULL AND revoked_at IS NULL',[$orgId,$email]);
            $general=(int)sql('SELECT id FROM brand_teams WHERE org_id=? AND is_default=1 AND archived_at IS NULL ORDER BY id LIMIT 1',[$orgId])->fetchColumn();
            if($general){$brand=suite_profile($uid);sql('INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,?)',[$general,$brand,$role==='admin'?'manager':'editor']);}
            $organizationName=$organization['name'];$credentialRole=$role==='admin'?'Organization administrator':'Team creator';
        }else{
            workspace_save_profile($uid,['full_name'=>$name,'display_name'=>$d['display_name']??$name,'timezone'=>$d['timezone']??'Asia/Kolkata']);
            $credentialRole='Individual creator';
        }
        audit('owner.account_provisioned',['user'=>$uid,'workspace_type'=>$type,'organization'=>$orgId?:null,'org_role'=>$type==='organization'?'owner':$role,'verified'=>$verified,'demo'=>$demoKey!==null],$ownerId);
        $user=sql('SELECT id,name,email,org_id FROM users WHERE id=?',[$uid])->fetch();
        return ['ok'=>true,'user_id'=>$uid,'organization_id'=>$orgId?:null,'credentials'=>saas_credentials($user,$password,$credentialRole,$organizationName)];
    });
    // The secret exists only in this immediate response. No password is stored in an audit, setting or email.
    if(!empty($d['send_invite']))$result['delivery_message']='Account created. Copy the one-time credentials and share them securely; no password email was sent.';
    return $result;
}

function saas_reset_account(int $ownerId,int $userId): array {
    saas_owner_identity($ownerId);
    return workspace_transaction(function()use($ownerId,$userId):array{
        $u=sql('SELECT u.*,o.name AS organization_name,o.owner_id AS organization_owner FROM users u LEFT JOIN organizations o ON o.id=u.org_id WHERE u.id=? FOR UPDATE',[$userId])->fetch();
        if(!$u)fail('Account not found.',404);
        if($u['is_owner'])fail('Use your own account password settings to change a product-owner password.',403);
        if(!$u['active'])fail('Enable this account before issuing new sign-in credentials.',409);
        $password=saas_generated_password();$hash=password_hash($password,PASSWORD_DEFAULT);
        sql('UPDATE users SET password=?,force_password_change=1,session_version=session_version+1 WHERE id=?',[$hash,$userId]);
        sql('DELETE FROM api_tokens WHERE user_id=?',[$userId]);
        sql('DELETE FROM account_tokens WHERE user_id=?',[$userId]);
        sql('UPDATE brand_users b JOIN suite_accounts s ON s.brand_user_id=b.id SET b.password_hash=?,b.auth_version=b.auth_version+1 WHERE s.user_id=?',[$hash,$userId]);
        sql('DELETE t FROM brand_api_tokens t JOIN suite_accounts s ON s.brand_user_id=t.user_id WHERE s.user_id=?',[$userId]);
        sql('DELETE t FROM brand_studio_sessions t JOIN suite_accounts s ON s.brand_user_id=t.user_id WHERE s.user_id=?',[$userId]);
        audit('owner.account_password_reset',['user'=>$userId,'force_change'=>true],$ownerId);
        $role=$u['org_id']?((int)$u['organization_owner']===$userId?'Organization owner / administrator':($u['org_role']==='admin'?'Organization administrator':'Team creator')):($u['role']==='admin'?'Platform administrator':'Individual creator');
        return ['ok'=>true,'user_id'=>$userId,'organization_id'=>$u['org_id']?(int)$u['org_id']:null,'credentials'=>saas_credentials($u,$password,$role,$u['organization_name'])];
    });
}

function saas_grant_create(int $ownerId,array $d): array {
    saas_owner_identity($ownerId);
    $target=(string)($d['target']??'');$id=(int)($d['id']??0);
    if(!in_array($target,['user','organization'],true)||$id<1)fail('Choose a creator or organization to receive access.');
    $unlimited=filter_var($d['unlimited']??false,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
    if($unlimited===null)fail('Choose a finite or unlimited video allowance.');
    $limit=$unlimited?null:saas_integer($d,'video_limit',5000,1,100000000);
    $seats=$target==='organization'?saas_integer($d,'seats',5,1,1000):1;
    $concurrency=saas_integer($d,'concurrency',2,1,16);$storage=saas_integer($d,'storage_gb',20,1,10000)*1073741824;
    $seconds=saas_integer($d,'max_video_seconds',3600,1,21600);$dimension=saas_integer($d,'max_video_dimension',3840,64,7680);
    $days=saas_integer($d,'days',0,0,3650);$until=$days?gmdate('Y-m-d H:i:s',time()+86400*$days):null;
    $reason=trim((string)($d['reason']??''));if(mb_strlen($reason)<3||mb_strlen($reason)>500)fail('Enter an audit reason between 3 and 500 characters.');
    return workspace_transaction(function()use($ownerId,$target,$id,$unlimited,$limit,$seats,$concurrency,$storage,$seconds,$dimension,$until,$reason):array{
        $table=$target==='organization'?'organizations':'users';$row=sql("SELECT * FROM $table WHERE id=? FOR UPDATE",[$id])->fetch();
        if(!$row)fail('Account or organization not found.',404);
        if($target==='user'&&$row['org_id'])fail('This account belongs to an organization. Grant access to the organization instead.',409);
        if($target==='user'&&$row['is_owner'])fail('The product owner already has administrative processing access.');
        if($target==='organization'){
            $occupied=(int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$id])->fetchColumn();
            $pending=(int)sql('SELECT COUNT(DISTINCT LOWER(email)) FROM invitations WHERE org_id=? AND used_at IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()',[$id])->fetchColumn();
            if($seats<$occupied+$pending)fail('Include enough seats for current members and pending invitations.',409);
        }
        sql("UPDATE saas_grants SET revoked_at=UTC_TIMESTAMP(),revoked_by=?,revoke_reason='Replaced by a new owner grant' WHERE target_type=? AND target_id=? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at>UTC_TIMESTAMP())",[$ownerId,$target,$id]);
        sql('INSERT INTO saas_grants(target_type,target_id,unlimited,video_limit,seats,concurrency_limit,storage_bytes,max_video_seconds,max_video_dimension,starts_at,expires_at,granted_by,reason) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),?,?,?)',[$target,$id,$unlimited?1:0,$limit,$seats,$concurrency,$storage,$seconds,$dimension,$until,$ownerId,$reason]);
        $grant=(int)db()->lastInsertId();
        $scope=$target==='organization'?'u.org_id=?':'u.id=?';
        sql("UPDATE media m JOIN batches b ON b.id=m.batch_id JOIN users u ON u.id=b.user_id SET m.processing_json=JSON_SET(m.processing_json,'$.next_check',0) WHERE $scope AND JSON_UNQUOTE(JSON_EXTRACT(m.processing_json,'$.stage'))='waiting_allowance'",[$id]);
        audit('owner.saas_granted',['grant'=>$grant,'target'=>$target,'id'=>$id,'unlimited'=>$unlimited,'video_limit'=>$limit,'seats'=>$seats,'concurrency'=>$concurrency,'storage_bytes'=>$storage,'until'=>$until,'reason'=>$reason],$ownerId);
        remember_retention_coverage($target==='organization'?(int)$row['owner_id']:$id,$target==='organization'?$id:null);
        return ['ok'=>true,'grant_id'=>$grant,'complimentary'=>true,'unlimited'=>$unlimited,'expires_at'=>$until];
    });
}

function saas_grant_revoke(int $ownerId,array $d): array {
    saas_owner_identity($ownerId);$id=(int)($d['grant_id']??0);$reason=trim((string)($d['reason']??''));
    if(mb_strlen($reason)<3||mb_strlen($reason)>500)fail('Enter a revocation reason between 3 and 500 characters.');
    return workspace_transaction(function()use($ownerId,$id,$reason):array{
        $hint=sql('SELECT target_type,target_id FROM saas_grants WHERE id=?',[$id])->fetch();if(!$hint)fail('Grant not found.',404);$table=$hint['target_type']==='organization'?'organizations':'users';sql("SELECT id FROM $table WHERE id=? FOR UPDATE",[$hint['target_id']]);
        $grant=sql('SELECT * FROM saas_grants WHERE id=? FOR UPDATE',[$id])->fetch();if(!$grant)fail('Grant not found.',404);
        if($grant['revoked_at'])return ['ok'=>true,'already_revoked'=>true];
        sql('UPDATE saas_grants SET revoked_at=UTC_TIMESTAMP(),revoked_by=?,revoke_reason=? WHERE id=?',[$ownerId,$reason,$id]);
        audit('owner.saas_revoked',['grant'=>$id,'target'=>$grant['target_type'],'id'=>(int)$grant['target_id'],'reason'=>$reason],$ownerId);
        $members=$grant['target_type']==='organization'?sql('SELECT id FROM users WHERE org_id=?',[$grant['target_id']])->fetchAll(PDO::FETCH_COLUMN):[$grant['target_id']];
        foreach($members as $member)if(sql('SELECT id FROM users WHERE id=?',[$member])->fetch())video_policy((int)$member);
        return ['ok'=>true];
    });
}

function saas_owner_state(int $ownerId): array {
    saas_owner_identity($ownerId);
    $accounts=sql('SELECT u.id,u.name,u.email,u.role,u.is_owner,u.active,u.org_id,u.org_role,u.force_password_change,u.workspace_type,u.email_verified_at,u.created_at,u.demo_key,o.name AS organization_name FROM users u LEFT JOIN organizations o ON o.id=u.org_id ORDER BY u.id DESC LIMIT 1000')->fetchAll();
    $organizations=sql('SELECT o.id,o.name,o.owner_id,o.seat_limit,o.demo_key,u.name AS owner_name,(SELECT COUNT(*) FROM users m WHERE m.org_id=o.id) AS member_count FROM organizations o LEFT JOIN users u ON u.id=o.owner_id ORDER BY o.id DESC LIMIT 1000')->fetchAll();
    foreach($organizations as &$organization)$organization['effective_seat_limit']=organization_capacity($organization);unset($organization);
    $grants=sql("SELECT g.*,CASE WHEN g.target_type='organization' THEN o.name ELSE u.name END AS target_name,a.name AS granted_by_name,CASE WHEN g.revoked_at IS NOT NULL THEN 'revoked' WHEN g.expires_at IS NOT NULL AND g.expires_at<=UTC_TIMESTAMP() THEN 'expired' ELSE 'active' END AS status FROM saas_grants g LEFT JOIN users u ON g.target_type='user' AND u.id=g.target_id LEFT JOIN organizations o ON g.target_type='organization' AND o.id=g.target_id LEFT JOIN users a ON a.id=g.granted_by ORDER BY g.id DESC LIMIT 1000")->fetchAll();
    foreach($grants as &$grant){$grant['unlimited']=(bool)$grant['unlimited'];$grant['storage_gb']=(int)($grant['storage_bytes']/1073741824);}unset($grant);
    $demo=setting('saas_demo_setup',null);
    return ['accounts'=>$accounts,'organizations'=>$organizations,'grants'=>$grants,'limits'=>saas_owner_limits(),
        'counts'=>['accounts'=>(int)sql('SELECT COUNT(*) FROM users')->fetchColumn(),'organizations'=>(int)sql('SELECT COUNT(*) FROM organizations')->fetchColumn()],
        'demo'=>['initialized'=>(bool)$demo,'created_at'=>$demo['created_at']??null]];
}

function saas_demo_create(int $ownerId): array {
    saas_owner_identity($ownerId);$lock='revupix-demo:'.substr(hash('sha256',(string)sql('SELECT DATABASE()')->fetchColumn()),0,32);
    if((int)sql('SELECT GET_LOCK(?,10)',[$lock])->fetchColumn()!==1)fail('Starter workspace setup is already running. Retry shortly.',409);
    try{return workspace_transaction(function()use($ownerId):array{
        if(setting('saas_demo_setup'))return ['ok'=>true,'created'=>false,'credentials'=>[],'message'=>'Starter workspaces already exist. Use Reset login to issue a new temporary password for a sample account.'];
        if(sql("SELECT id FROM users WHERE demo_key IS NOT NULL LIMIT 1")->fetch()||sql("SELECT id FROM organizations WHERE demo_key IS NOT NULL LIMIT 1")->fetch())fail('Starter workspace records already exist. Review them before creating another set.',409);
        $tag=bin2hex(random_bytes(4));$credentials=[];$organizationIds=[];
        $personal=saas_create_account($ownerId,['name'=>'Sample Creator','email'=>'creator.'.$tag.'@example.test','workspace_type'=>'creator','verified'=>true],'sample-creator');
        $credentials[]=$personal['credentials'];
        $common=['unlimited'=>true,'seats'=>5,'concurrency'=>2,'storage_gb'=>20,'max_video_seconds'=>3600,'max_video_dimension'=>3840,'days'=>0,'reason'=>'Owner-created starter workspace for application validation'];
        saas_grant_create($ownerId,$common+['target'=>'user','id'=>$personal['user_id']]);
        foreach([1=>'Sample Studio One',2=>'Sample Studio Two'] as $number=>$name){
            $administrator=saas_create_account($ownerId,['name'=>$name.' Admin','email'=>'studio'.$number.'.admin.'.$tag.'@example.test','workspace_type'=>'organization','organization_name'=>$name,'verified'=>true],'sample-studio-'.$number.'-admin');
            $org=(int)$administrator['organization_id'];$organizationIds[]=$org;
            sql('UPDATE organizations SET demo_key=? WHERE id=?',['sample-studio-'.$number,$org]);
            $credentials[]=$administrator['credentials'];
            $creator=saas_create_account($ownerId,['name'=>$name.' Creator','email'=>'studio'.$number.'.creator.'.$tag.'@example.test','workspace_type'=>'member','organization_id'=>$org,'org_role'=>'member','verified'=>true],'sample-studio-'.$number.'-creator');
            $credentials[]=$creator['credentials'];
            saas_grant_create($ownerId,$common+['target'=>'organization','id'=>$org]);
        }
        put_setting('saas_demo_setup',['created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>$ownerId,'organizations'=>$organizationIds,'user_ids'=>array_column($credentials,'user_id')]);
        audit('owner.demo_workspaces_created',['organizations'=>$organizationIds,'accounts'=>count($credentials)],$ownerId);
        return ['ok'=>true,'created'=>true,'credentials'=>$credentials,'message'=>'Two sample organizations and one individual creator are ready. Copy these generated passwords now. Each account must change its temporary password at first sign-in.'];
    });}finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}

function saas_owner_action(string $action,array $u,array $d=[]): array {
    $owner=saas_owner_identity((int)$u['id']);
    if($action==='admin.saas.state')return saas_owner_state((int)$owner['id']);
    require_password($d);
    return match($action){
        'admin.saas.account.create'=>saas_create_account((int)$owner['id'],$d),
        'admin.saas.account.reset'=>saas_reset_account((int)$owner['id'],(int)($d['user_id']??0)),
        'admin.saas.grant.create'=>saas_grant_create((int)$owner['id'],$d),
        'admin.saas.grant.revoke'=>saas_grant_revoke((int)$owner['id'],$d),
        'admin.saas.demo.create'=>saas_demo_create((int)$owner['id']),
        default=>throw new AppError('Unknown owner account action.',404),
    };
}
