<?php
declare(strict_types=1);
require __DIR__.'/../app/billing.php';
require_once __DIR__.'/../app/experience.php';
require_once __DIR__.'/../app/features.php';
require_once __DIR__.'/../app/brand-settings.php';
require_once __DIR__.'/../app/organizations.php';
require_once __DIR__.'/../app/saas-auth.php';
require_once __DIR__.'/../app/cloud-storage.php';
try{
    $action=$_GET['action']??'bootstrap';$post=$_SERVER['REQUEST_METHOD']==='POST';$reads=['admin.saas.state','admin.saas.cloud.state','admin.saas.cloud.jobs','invitation.preview','admin.brand','ownership.state','admin.erasure-preflight','admin.erasure-jobs','workflows','timeline','retention.state','upload.pending','account.requests','admin.account-requests','suite.state','notifications','queue.state','security.state','support','support.ticket','billing.invoices','admin.operations','admin.release','usage','catalog','bootstrap','batch','presets','organization','billing','devices','storage','admin','jobs','backups','watch'];
    if($post)check_csrf();elseif(!in_array($action,$reads,true))fail('POST required.',405);
    if($action==='catalog')json_response(['features'=>studio_features(),'free_videos'=>(int)setting('free_videos',10),'retained_videos'=>(int)setting('retained_videos',10),'registration'=>(bool)setting('allow_registration',true),'plans'=>sql('SELECT id,name,kind,monthly_videos,price_minor,currency,max_seats,per_seat FROM plans WHERE active=1')->fetchAll(),'free_period'=>'day','reset_at'=>free_day()['end'],'reset_timezone'=>'Asia/Kolkata','extension_store_url'=>setting('extension_store_url','')]);
    if(in_array($action,['register','forgot','account.verify','account.reset'],true)){
        $d=input();$fingerprint=identity_hash('account-action:'.client_ip());sql('DELETE FROM login_attempts WHERE expires_at<UTC_TIMESTAMP()');$attempts=(int)sql('SELECT failures FROM login_attempts WHERE fingerprint=?',[$fingerprint])->fetchColumn();if($attempts>=20)fail('Too many requests. Please try again in one hour.',429);sql('INSERT INTO login_attempts(fingerprint,failures,expires_at) VALUES(?,1,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR)) ON DUPLICATE KEY UPDATE failures=failures+1',[$fingerprint]);
        if($action==='register'){
            workspaces_require_schema();
            if(!(int)sql('SELECT COUNT(*) FROM users')->fetchColumn())fail('The hosting owner must finish administrator setup in the studio before registration opens.',409);
            if(!setting('allow_registration',true))fail('Public registration is currently closed.');if(!in_array(client_ip(),['127.0.0.1','::1'],true)&&setting('require_verified_email',true)&&setting('mail_mode')!=='smtp')fail('Account registration requires email verification. Configure SMTP or explicitly turn off required email verification in Administration.',503);
            $type=(string)($d['workspace_type']??'creator');
            if(!in_array($type,['creator','organization'],true))fail('Choose creator or organization.');
            $fields=user_fields($d);$fields[]=identity_hash(client_ip());
            db()->beginTransaction();
            sql("INSERT INTO users(name,email,password,created_ip,role) VALUES(?,?,?,?,'user')",$fields);
            $uid=(int)db()->lastInsertId();
            if($type==='organization')organization_create($uid,array_merge($d,['name'=>(string)($d['organization_name']??''),'full_name'=>$fields[0]]));
            else workspace_save_profile($uid,$d+['full_name'=>$fields[0]],'creator');
            audit('account.registered',['workspace_type'=>$type],$uid);
            db()->commit();
            login_as(sql('SELECT * FROM users WHERE id=?',[$uid])->fetch());
            $sent=false;if(setting('mail_mode')!=='disabled'){try{send_account_link($uid,'verify');$sent=true;}catch(Throwable $e){error_log('Account verification delivery failed ('.get_class($e).').');}}
            json_response(['ok'=>true,'verification_sent'=>$sent,'csrf'=>csrf(),'workspace_profile'=>workspace_profile($uid)]);
        }
        if($action==='forgot'){$u=sql('SELECT id FROM users WHERE email=?',[strtolower(trim((string)($d['email']??'')))])->fetch();if($u&&setting('mail_mode')!=='disabled')send_account_link((int)$u['id'],'reset');json_response(['ok'=>true,'message'=>'If an account exists and email delivery is enabled, a reset link has been sent.']);}
        $purpose=$action==='account.verify'?'verify':'reset';$token=(string)($d['token']??'');if(!preg_match('/^[a-f0-9]{64}$/',$token))fail('Invalid or expired link.');
        db()->beginTransaction();$row=sql('SELECT * FROM account_tokens WHERE token_hash=? AND purpose=? AND used_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE',[hash('sha256',$token),$purpose])->fetch();if(!$row)fail('Invalid or expired link.');
        if($purpose==='verify')sql('UPDATE users SET email_verified_at=UTC_TIMESTAMP() WHERE id=?',[$row['user_id']]);else{$password=(string)($d['password']??'');if(strlen($password)<12||strlen($password)>72)fail('Use a password between 12 and 72 characters.');sql('UPDATE users SET password=?,session_version=session_version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$row['user_id']]);sql('DELETE FROM api_tokens WHERE user_id=?',[$row['user_id']]);require_once __DIR__.'/../app/saas-auth.php';if(saas_password_change_required((int)$row['user_id']))sql('UPDATE users SET force_password_change=0,password_changed_at=UTC_TIMESTAMP() WHERE id=?',[$row['user_id']]);sql('UPDATE brand_users b JOIN suite_accounts a ON a.brand_user_id=b.id JOIN users u ON u.id=a.user_id SET b.password_hash=u.password,b.auth_version=b.auth_version+1 WHERE u.id=?',[$row['user_id']]);sql('DELETE t FROM brand_api_tokens t JOIN suite_accounts a ON a.brand_user_id=t.user_id WHERE a.user_id=?',[$row['user_id']]);}
        sql('UPDATE account_tokens SET used_at=UTC_TIMESTAMP() WHERE id=?',[$row['id']]);if($purpose==='reset')sql("DELETE FROM account_tokens WHERE user_id=? AND purpose='reset'",[$row['user_id']]);db()->commit();audit('account.'.$purpose,[],(int)$row['user_id']);json_response(['ok'=>true]);
    }
    $u=user();$uid=(int)$u['id'];if($post){request_customer_lock($uid);user();}
    if($action==='bootstrap'&&!empty($u['password_change_required']))json_response(['user'=>$u,'csrf'=>csrf(),'password_change_required'=>true]);
    if($action==='bootstrap'||$action==='creator.setup'||$action==='workspace.profile'||str_starts_with($action,'organization')||str_starts_with($action,'invitation.'))workspaces_require_schema();
    if ($action==='bootstrap'&&(!saas_schema_ready()||!cloud_storage_ready()))json_response(['error'=>'The SaaS owner must apply the current database update.','upgrade_required'=>true,'upgrade_url'=>'upgrade.php'],409);
    if ($action==='bootstrap') {
        try { hosting_wake_worker(); }
        catch (Throwable $error) { error_log('Automatic worker start unavailable ('.get_class($error).').'); }
    }
    if(str_starts_with($action,'suite.')){require_once __DIR__.'/../app/suite.php';if($action==='suite.state')json_response(suite_state($uid));if($action==='suite.transfer')json_response(suite_transfer($uid,(int)(input()['id']??0)));}
require __DIR__.'/../app/experience-api.php';require __DIR__.'/../app/privacy-api.php';require __DIR__.'/../app/v8-api.php';
    if($action==='account.password'){
        $d=input();$d['confirm_password']=$d['current_password']??$d['confirm_password']??'';require_password($d);
        if(saas_password_change_required($uid))$result=saas_forced_password_change($uid,$d);
        else{
            $password=(string)($d['password']??'');if(strlen($password)<12||strlen($password)>72)fail('Use a password between 12 and 72 characters.');
            sql('UPDATE users SET password=?,session_version=session_version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$uid]);
            sql('DELETE FROM api_tokens WHERE user_id=?',[$uid]);
            sql("DELETE FROM account_tokens WHERE user_id=? AND purpose='reset'",[$uid]);
            sql('UPDATE brand_users b JOIN suite_accounts a ON a.brand_user_id=b.id JOIN users u ON u.id=a.user_id SET b.password_hash=u.password,b.auth_version=b.auth_version+1 WHERE u.id=?',[$uid]);
            sql('DELETE t FROM brand_api_tokens t JOIN suite_accounts a ON a.brand_user_id=t.user_id WHERE a.user_id=?',[$uid]);
            audit('account.password_changed',[],$uid);$result=['ok'=>true,'sign_in_required'=>true];
        }
        $_SESSION=[];session_regenerate_id(true);json_response($result+['csrf'=>csrf()]);
    }
    if($action==='usage'){json_response(['account'=>public_account($uid)]);}
    if($action==='bootstrap'){$state=product_state($uid);$state['brand']=brand_public_identity();$state['workspace']=workspace_summary($uid);$state['workspace_profile']=$state['workspace']['profile'];$state['engines']=runtime_health();$state['user']=$u;$state['security']=security_action('security.state',$uid);$state['csrf']=csrf();$state['worker']=worker_online();$state['batches']=sql("SELECT b.id,b.name,b.created_at,b.priority,b.labels_json,COUNT(m.id) AS total,SUM(m.status='done') AS completed,SUM(m.status IN ('queued','processing')) AS pending,SUM(m.status='failed' AND m.kind IS NOT NULL AND m.expired_at IS NULL) AS failed,SUM(m.status='expired') AS expired FROM batches b LEFT JOIN media m ON m.batch_id=b.id WHERE b.user_id=? GROUP BY b.id ORDER BY b.id DESC",[$uid])->fetchAll();json_response($state);}
    if($action==='batch'){$b=own_batch((int)($_GET['id']??0),$uid);$b['areas']=$b['areas_json']?json_decode($b['areas_json'],true):[json_decode($b['mask_json'],true)+['start'=>0,'end'=>0]];$b['options']=output_options(json_decode($b['options_json']??'{}',true));unset($b['areas_json'],$b['options_json'],$b['mask_json']);$files=sql('SELECT * FROM media WHERE batch_id=? ORDER BY id',[$b['id']])->fetchAll();$jobs=sql('SELECT j.id,j.media_id,j.type,j.status,j.progress,j.error,j.result_json,j.available_at,j.attempts,j.retry_reason FROM jobs j JOIN media m ON m.id=j.media_id WHERE m.batch_id=? AND j.user_id=? ORDER BY j.id DESC LIMIT 200',[$b['id'],$uid])->fetchAll();json_response(['batch'=>$b,'files'=>array_map('public_batch_media',$files),'jobs'=>$jobs,'account'=>public_account($uid),'worker'=>worker_online(),'engines'=>runtime_health()]);}
    if($action==='workspace.save'){
        $d=input();$bid=(int)($d['batch']??0);own_batch($bid,$uid);$areas=valid_areas($d['areas']??[]);$options=output_options($d['options']??[]);$mid=(int)($d['id']??0);db()->beginTransaction();sql('SELECT id FROM batches WHERE id=? FOR UPDATE',[$bid]);
        if((int)sql("SELECT COUNT(*) FROM jobs j JOIN media m ON m.id=j.media_id WHERE m.batch_id=? AND j.status IN ('queued','running')",[$bid])->fetchColumn())fail('Wait for this batch’s active jobs to finish.');
        $rows=sql('SELECT m.*,b.mask_json AS batch_mask,b.areas_json AS batch_areas FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.batch_id=? FOR UPDATE',[$bid])->fetchAll();$found=!$mid;
        foreach($rows as $m){if($mid&&(int)$m['id']!==$mid)continue;$found=true;$changed=json_encode(effective_areas($m))!==json_encode($areas);sql('UPDATE media SET areas_json=?,options_json=?,mask_json=?,preview_at=NULL,track_json=IF(?,NULL,track_json) WHERE id=?',[$mid?json_encode($areas):null,$mid?json_encode($options):null,$mid?json_encode($areas[0]):null,$changed?1:0,$m['id']]);}
        if(!$found)fail('File not found.',404);if(!$mid)sql('UPDATE batches SET areas_json=?,options_json=?,mask_json=? WHERE id=?',[json_encode($areas),json_encode($options),json_encode($areas[0]),$bid]);db()->commit();audit('workspace.saved',['batch'=>$bid,'media'=>$mid],$uid);json_response(['ok'=>true]);
    }
    if ($action === 'batch.autofinish') json_response(batch_autofinish($uid,(int)(input()['batch'] ?? 0)));
    if($action==='queue'){$d=input();$ids=array_map('intval',$d['ids']??[]);$n=queue_files($uid,(int)($d['batch']??0),$ids,(bool)($d['reprocess']??false),(bool)($d['automatic']??false));json_response(['ok'=>true,'queued'=>$n]);}
    if($action==='cancel'){$d=input();cancel_jobs($uid,(int)($d['batch']??0),array_map('intval',$d['ids']??[]));json_response(['ok'=>true]);}
    if($action==='priority'){$d=input();$bid=(int)($d['batch']??0);own_batch($bid,$uid);$priority=max(-10,min(10,(int)($d['priority']??0)));sql('UPDATE batches SET priority=? WHERE id=?',[$priority,$bid]);sql("UPDATE jobs j JOIN media m ON m.id=j.media_id SET j.priority=? WHERE m.batch_id=? AND j.user_id=? AND j.status='queued'",[$priority,$bid,$uid]);json_response(['ok'=>true]);}
    if($action==='task'){$d=input();$type=$d['type']??'';if(!in_array($type,['detect','track','preview','health'],true))fail('Invalid task.');$ids=array_slice(array_unique(array_map('intval',$d['ids']??[])),0,100);if(!$ids)fail('Select at least one file.');$jobs=[];foreach($ids as $mid)$jobs[]=enqueue_task($uid,$type,$mid,['start'=>max(0,(float)($d['start']??0)),'duration'=>max(1,min(10,(float)($d['duration']??3)))]);json_response(['jobs'=>$jobs]);}
    if($action==='jobs')json_response(['jobs'=>sql('SELECT id,media_id,type,status,progress,error,result_json,created_at FROM jobs WHERE user_id=? ORDER BY id DESC LIMIT 200',[$uid])->fetchAll()]);
    if($action==='presets')json_response(['presets'=>sql('SELECT * FROM presets WHERE user_id=? ORDER BY name',[$uid])->fetchAll()]);
    if($action==='preset.save'){$d=input();$name=clean_name((string)($d['name']??''),100);if(!$name)fail('Name your preset.');sql('INSERT INTO presets(user_id,name,areas_json,options_json) VALUES(?,?,?,?)',[$uid,$name,json_encode(valid_areas($d['areas']??[])),json_encode(output_options($d['options']??[]))]);json_response(['ok'=>true]);}
    if($action==='preset.delete'){$d=input();sql('DELETE FROM presets WHERE id=? AND user_id=?',[(int)$d['id'],$uid]);json_response(['ok'=>true]);}
    if($action==='storage'){$p=video_policy($uid);json_response(['retained'=>$p['keep'],'days'=>$p['days'],'delete_sources'=>setting('delete_sources',true),'files'=>array_map('public_media',sql('SELECT m.* FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=? ORDER BY m.completed_at DESC,m.id DESC LIMIT 500',[$uid])->fetchAll())]);}
    if($action==='verification.send'){if(setting('mail_mode')==='disabled')fail('Email delivery is not configured yet.');$recent=(int)sql("SELECT COUNT(*) FROM account_tokens WHERE user_id=? AND purpose='verify' AND expires_at>DATE_ADD(UTC_TIMESTAMP(),INTERVAL 55 MINUTE)",[$uid])->fetchColumn();if($recent)fail('Wait five minutes before requesting another verification link.',429);send_account_link($uid,'verify');json_response(['ok'=>true]);}
    if($action==='devices')json_response(['devices'=>sql('SELECT id,name,expires_at,last_used_at,created_at FROM api_tokens WHERE user_id=? ORDER BY id DESC',[$uid])->fetchAll()]);
    if($action==='device.create'){$d=input();require_password($d);$name=clean_name((string)($d['name']??'Chrome extension'),100);if((int)sql('SELECT COUNT(*) FROM api_tokens WHERE user_id=?',[$uid])->fetchColumn()>=20)fail('Remove an older device first.');$token='wr_'.bin2hex(random_bytes(32));$version=sql('SELECT session_version FROM users WHERE id=?',[$uid])->fetchColumn();sql('INSERT INTO api_tokens(user_id,name,token_hash,session_version,expires_at) VALUES(?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 90 DAY))',[$uid,$name,hash('sha256',$token),$version]);audit('device.created',['name'=>$name],$uid);json_response(['token'=>$token,'expires_days'=>90,'url'=>setting('public_url')]);}
    if($action==='device.revoke'){$d=input();sql('DELETE FROM api_tokens WHERE id=? AND user_id=?',[(int)$d['id'],$uid]);audit('device.revoked',['id'=>(int)$d['id']],$uid);json_response(['ok'=>true]);}
    if($action==='billing'){$state=product_state($uid);json_response(['account'=>$state['account'],'plans'=>$state['plans'],'providers'=>$state['providers'],'changes'=>sql("SELECT c.id,c.subscription_id,c.plan_id,c.seats,c.status,c.effective_at,c.error,p.name AS plan_name FROM billing_changes c JOIN plans p ON p.id=c.plan_id WHERE c.user_id=? AND c.status NOT IN ('cancelled','applied') ORDER BY c.id DESC",[$uid])->fetchAll(),'subscriptions'=>sql('SELECT s.id,s.plan_id,s.provider,s.seats,s.status,s.payment_problem,s.period_end,s.cancel_at_end,s.created_at,p.kind AS plan_kind,p.currency AS plan_currency FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.user_id=? ORDER BY s.id DESC',[$uid])->fetchAll()]);}
    if($action==='subscription.change'){$d=input();require_password($d);json_response(subscription_change($uid,$d));}
    if($action==='subscription.change-cancel'){$d=input();require_password($d);cancel_billing_change($uid,(int)$d['id']);json_response(['ok'=>true]);}
    if($action==='subscription.replace'){$d=input();require_password($d);json_response(replacement_checkout($uid,(int)$d['id']));}
    if($action==='checkout')json_response(checkout($uid,input()));
    if($action==='subscription.cancel'){$d=input();require_password($d);cancel_subscription($uid,(int)$d['id']);json_response(['ok'=>true]);}
    if($action==='creator.setup')json_response(workspace_save_profile($uid,input(),'creator'));
    if($action==='workspace.profile')json_response(workspace_save_profile($uid,input(),(int)sql('SELECT org_id FROM users WHERE id=?',[$uid])->fetchColumn()?'organization':'creator'));
    if($action==='organization')json_response(organization_state($uid));
    if($action==='organization.create')json_response(organization_create($uid,input()));
    if($action==='organization.update')json_response(organization_update($uid,input()));
    if($action==='organization.invite')json_response(organization_invite($uid,input()));
    if($action==='organization.invitation.resend')json_response(organization_invite($uid,input(),true));
    if($action==='organization.invitation.revoke')json_response(organization_revoke_invitation($uid,input()));
    if($action==='invitation.preview')json_response(organization_invitation_preview($uid,(string)($_GET['token']??'')));
    if($action==='invitation.accept')json_response(organization_accept_invitation($uid,input()));
    if($action==='organization.member.role')json_response(organization_member_role($uid,input()));
    if($action==='organization.remove')json_response(organization_remove_member($uid,input()));
    if($action==='organization.leave')json_response(organization_remove_member($uid,input(),true));
    if(str_starts_with($action,'organization.team.'))json_response(organization_team($uid,input(),substr($action,strlen('organization.team.'))));
    if($action==='watch')json_response(['folders'=>sql('SELECT * FROM watched_folders WHERE user_id=? ORDER BY id DESC',[$uid])->fetchAll()]);
    if($action==='watch.toggle'){$d=input();sql('UPDATE watched_folders SET active=1-active WHERE id=? AND user_id=?',[(int)$d['id'],$uid]);json_response(['ok'=>true]);}
    if($action==='watch.delete'){$d=input();sql('DELETE FROM watched_folders WHERE id=? AND user_id=?',[(int)$d['id'],$uid]);json_response(['ok'=>true]);}
    if($action==='admin'||str_starts_with($action,'admin.')||$action==='backups'||str_starts_with($action,'backup.')||$action==='watch.create'){
        admin();require __DIR__.'/../app/admin-api.php';exit;
    }
    fail('Unknown action.',404);
}catch(Throwable $e){try{if(db()->inTransaction())db()->rollBack();}catch(Throwable){}if($e instanceof AppError)json_response(['error'=>$e->getMessage()]+($e->getCode()===428?['password_change_required'=>true]:[]),$e->getCode()?:400);if($e instanceof PDOException&&$e->getCode()==='23000')json_response(['error'=>'That email or record already exists.'],409);error_log((string)$e);json_response(['error'=>'The request could not be completed. Check the application log.'],500);}
