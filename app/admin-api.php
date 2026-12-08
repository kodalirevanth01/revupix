<?php
declare(strict_types=1);
require_once __DIR__.'/release.php';
owner_only();
if(str_starts_with($action,'admin.r03.')){require_once __DIR__.'/r03-owner.php';r03_dispatch($action);}
if($action==='backups'||str_starts_with($action,'backup.'))owner_only();
if (in_array($action,['admin.brand','admin.brand.save'],true)) {
    require_once __DIR__.'/brand-admin.php';
    if ($action === 'admin.brand') json_response(brand_editor_state());
    $raw = file_get_contents('php://input',false,null,0,10500001);
    if (strlen($raw) > 10500000) fail('The branding upload is too large.',413);
    $data = json_decode($raw,true);
    if (!is_array($data)) fail('Invalid brand settings.');
    json_response(brand_save($data,$uid));
}
if($action==='admin.release')json_response(['checks'=>release_checks()]);
if($action==='admin.test-email'){
    owner_only();
    $d=input();require_password($d);
    if((int)sql("SELECT COUNT(*) FROM audit_log WHERE user_id=? AND event='email.test_sent' AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)",[$uid])->fetchColumn())fail('Wait a minute before sending another test.',429);
    $recipient=($d['destination']??'admin')==='sender' ? (string)setting('smtp_from') : $u['email'];
    if(!filter_var($recipient,FILTER_VALIDATE_EMAIL))fail('Set a valid sender address first.');
    account_mail($recipient,'Email delivery test','Your email settings accepted this test message. Confirm that it arrived in your inbox before enabling registration.');
    audit('email.test_sent',[],$uid);json_response(['ok'=>true,'message'=>'Test accepted by the mail transport. Check '.$recipient.' to confirm delivery.']);
}
if($action==='admin.gateway-check'){$d=input();require_password($d);json_response(['plans'=>check_gateway_plans((string)($d['provider']??''))]);}
if($action==='admin'){
    $settings=[];$secrets=['stripe_secret','stripe_webhook','razorpay_key','razorpay_secret','razorpay_webhook','smtp_password'];foreach(sql("SELECT * FROM settings WHERE name NOT IN ('site_identity','site_identity_logo_website','site_identity_logo_studio','site_identity_logo_icon','site_identity_logo_demo','site_identity_logo_social')")->fetchAll()as $s){if(str_starts_with($s['name'],'r02_org_mail_'))continue;$settings[$s['name']]=in_array($s['name'],$secrets,true)?(json_decode($s['value_json'],true)!==''):json_decode($s['value_json'],true);}
    $users=isset($_GET['view'])&&$_GET['view']!=='imports'?[]:sql('SELECT u.id,u.name,u.email,u.role,u.active,u.email_verified_at,u.video_limit,u.retained_videos_override,u.free_ip_exempt,u.storage_limit,u.plan_id,u.plan_until,u.org_id,u.is_owner,u.manual_plan_id,u.manual_plan_until,u.manual_reason,u.manual_granted_at,(SELECT COALESCE(SUM(m.source_bytes+m.output_bytes),0) FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=u.id) AS storage_bytes FROM users u ORDER BY u.id')->fetchAll();
    json_response(['is_owner'=>(bool)sql('SELECT is_owner FROM users WHERE id=?',[$uid])->fetchColumn(),'settings'=>$settings,'users'=>$users,'plans'=>sql("SELECT * FROM plans WHERE slug NOT LIKE 'r03-complimentary-%' ORDER BY id")->fetchAll(),'organizations'=>isset($_GET['view'])?[]:sql('SELECT * FROM organizations ORDER BY id')->fetchAll(),'audit'=>sql('SELECT a.id,a.user_id,a.event,a.detail_json,a.created_at,u.name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 200')->fetchAll(),'release'=>['https'=>str_starts_with((string)setting('public_url'),'https://'),'mail'=>setting('mail_mode')==='smtp','stripe'=>secret('stripe_secret')!==''&&secret('stripe_webhook')!=='','razorpay'=>secret('razorpay_key')!==''&&secret('razorpay_secret')!==''&&secret('razorpay_webhook')!=='','extension_published'=>(bool)setting('extension_store_url'),'worker'=>worker_online()]]);
}
if($action==='admin.settings'){
    $d=input();require_password($d);$values=$d['settings']??[];if(!is_array($values))fail('Invalid settings.');foreach(array_keys($values) as $key)if($key==='mail_mode'||str_starts_with((string)$key,'smtp_')){owner_only();break;}db()->beginTransaction();
    $beforeLimits=[];
    foreach(['free_videos','retained_videos'] as $key){
        if(array_key_exists($key,$values)){
            $existing=sql('SELECT value_json FROM settings WHERE name=? FOR UPDATE',[$key])->fetchColumn();
            $beforeLimits[$key]=$existing===false ? 10 : (int)json_decode($existing,true);
        }
    }
    $numbers=['usage_warning_percent'=>[0,99],'free_max_video_seconds'=>[1,21600],'free_max_video_dimension'=>[64,7680],'free_max_concurrent'=>[1,4],'abandoned_upload_hours'=>[1,8760],'unfinished_media_days'=>[0,3650],'temporary_file_hours'=>[1,8760],'backup_keep'=>[1,1000],'backup_days'=>[1,3650],'minimum_free_gb'=>[0,10000],'worker_threads'=>[1,16],'job_retry_limit'=>[1,5],'job_retry_delay'=>[5,3600],'free_videos'=>[0,100000000],'ip_free_videos'=>[0,100000000],'retained_videos'=>[1,1000],'retention_grace_days'=>[1,365],'retention_days'=>[0,3650],'storage_gb'=>[1,10000],'smtp_port'=>[1,65535]];
    $bools=['queue_paused','quality_checks','quality_retry','refund_revoke_full','enforce_ip','delete_sources','allow_registration','require_verified_email','billing_stripe','billing_razorpay','force_https'];
    $texts=['public_url','support_email','extension_store_url','smtp_host','smtp_user','smtp_from','mail_mode','business_name','business_address'];$secrets=['stripe_secret','stripe_webhook','razorpay_key','razorpay_secret','razorpay_webhook','smtp_password'];
    foreach($values as $key=>$value){if(isset($numbers[$key])){if(!is_numeric($value)||$value<$numbers[$key][0]||$value>$numbers[$key][1])fail('Invalid value for '.$key);put_setting($key,(int)$value);}elseif(in_array($key,$bools,true))put_setting($key,(bool)$value);elseif(in_array($key,$secrets,true)){if((string)$value!=='')put_setting($key,protect_secret((string)$value));}elseif(in_array($key,$texts,true)){
            $value=trim((string)$value);if(strlen($value)>500)fail('Setting is too long.');
            if(in_array($key,['support_email','smtp_from'],true)&&$value!==''&&!filter_var($value,FILTER_VALIDATE_EMAIL))fail('Enter a valid email address.');
            if($key==='public_url'&&(!filter_var($value,FILTER_VALIDATE_URL)||!in_array(parse_url($value,PHP_URL_SCHEME),['http','https'],true)||parse_url($value,PHP_URL_USER)||parse_url($value,PHP_URL_PASS)||parse_url($value,PHP_URL_QUERY)||parse_url($value,PHP_URL_FRAGMENT)))fail('Enter a valid public application URL without credentials, query or fragment.');if($key==='extension_store_url'&&$value!==''&&!str_starts_with($value,'https://chromewebstore.google.com/detail/'))fail('Use the real Chrome Web Store listing URL.');if($key==='mail_mode'&&!in_array($value,['disabled','log','smtp'],true))fail('Invalid email mode.');put_setting($key,$value);
        }elseif(in_array($key,['refund_policy','additional_terms'],true)){if(!is_string($value)||strlen($value)>10000)fail('Policy text must be at most 10000 bytes.');put_setting($key,trim($value));}
        elseif($key==='watch_roots'){if(!is_array($value))fail('Import roots must be a list.');$roots=[];foreach($value as $path){$real=realpath((string)$path);if(!$real||!is_dir($real))fail('Every import root must be an existing folder.');if(strlen($real)<5)fail('Choose a specific import folder, not a drive root.');$roots[]=$real;}put_setting($key,$roots);}
    }
    foreach($beforeLimits as $key=>$old){
        notify_default_limit_reduction($key==='free_videos'?'daily':'saved',$old,(int)$values[$key]);
    }
    db()->commit();audit('admin.settings_updated',['fields'=>array_keys($values)],$uid);json_response(['ok'=>true]);
}
if($action==='admin.plan'){
    $incoming=input();require_password($incoming);if(!empty($incoming['id'])&&sql("SELECT id FROM plans WHERE id=? AND slug LIKE 'r03-complimentary-%'",[(int)$incoming['id']])->fetch())fail('Manage internal complimentary plans through Owner workspace.',403);if(!empty($incoming['id'])&&(int)sql("SELECT COUNT(*) FROM subscriptions WHERE plan_id=? AND status NOT IN ('expired','failed')",[(int)$incoming['id']])->fetchColumn())fail('This plan has subscriptions. Create a new plan to change pricing or allowances.');
    $d=input();$name=clean_name((string)($d['name']??''),100);$kind=$d['kind']??'personal';if(!$name||!in_array($kind,['personal','organization'],true))fail('Enter a valid plan name and type.');$currency=strtoupper((string)($d['currency']??'INR'));if(!preg_match('/^[A-Z]{3}$/',$currency))fail('Use a three-letter currency code.');
    $values=[$name,$kind,max(0,(int)($d['monthly_videos']??1000)),max(0,(int)($d['price_minor']??0)),$currency,max(1,min(10000,(int)($d['max_seats']??1))),!empty($d['per_seat'])?1:0,clean_name((string)($d['stripe_price']??''),190),clean_name((string)($d['razorpay_plan']??''),190),!empty($d['active'])?1:0];
    if(!empty($d['id'])){$values[]=(int)$d['id'];sql('UPDATE plans SET name=?,kind=?,monthly_videos=?,price_minor=?,currency=?,max_seats=?,per_seat=?,stripe_price=?,razorpay_plan=?,active=? WHERE id=?',$values);}else{$values[]=bin2hex(random_bytes(6));sql('INSERT INTO plans(name,kind,monthly_videos,price_minor,currency,max_seats,per_seat,stripe_price,razorpay_plan,active,slug) VALUES(?,?,?,?,?,?,?,?,?,?,?)',$values);}$planId=!empty($d['id'])?(int)$d['id']:(int)db()->lastInsertId();$seconds=max(1,min(21600,(int)($d['max_video_seconds']??3600)));$dimension=max(64,min(7680,(int)($d['max_video_dimension']??3840)));$concurrent=max(1,min(4,(int)($d['max_concurrent']??2)));sql('UPDATE plans SET max_video_seconds=?,max_video_dimension=?,max_concurrent=? WHERE id=?',[$seconds,$dimension,$concurrent,$planId]);audit('admin.plan_saved',['name'=>$name],$uid);json_response(['ok'=>true]);
}
if(in_array($action,['admin.user','admin.password'],true)){if((int)sql('SELECT is_owner FROM users WHERE id=?',[(int)(input()['id']??0)])->fetchColumn()&&!(int)sql('SELECT is_owner FROM users WHERE id=?',[$uid])->fetchColumn())fail('Only the product owner can manage this account.',403);}
if($action==='admin.user'){
    $d=input();require_password($d);$id=(int)($d['id']??0);
    db()->beginTransaction();
    try {
        $row=sql('SELECT * FROM users WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$row)fail('User not found.',404);
        if(!empty($row['is_owner']))fail('The SaaS owner account is protected.',403);
        if(isset($d['active'])&&!$d['active']&&sql('SELECT id FROM organizations WHERE owner_id=? LIMIT 1',[$id])->fetch())fail('Transfer organization ownership before suspending its owner.',409);
        if($id===$uid&&isset($d['active'])&&!$d['active'])fail('You cannot disable yourself.');
        save_account_limits($row,$d);
        if(isset($d['active'])&&(bool)$d['active']!==(bool)$row['active']){sql('DELETE FROM api_tokens WHERE user_id=?',[$id]);sql("UPDATE account_tokens SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND purpose='reset' AND used_at IS NULL",[$id]);}
        db()->commit();
    } catch(Throwable $e) {if(db()->inTransaction())db()->rollBack();throw $e;}
    json_response(['ok'=>true]);
}
if($action==='admin.password'){$d=input();require_password($d);$id=(int)($d['id']??0);if($id===$uid||sql('SELECT is_owner FROM users WHERE id=?',[$id])->fetchColumn())fail('Manage the owner password in Account settings.',403);$password=(string)($d['password']??'');if(strlen($password)<12||strlen($password)>72)fail('Use a password between 12 and 72 characters.');sql('UPDATE users SET password=?,session_version=session_version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$id]);sql('DELETE FROM api_tokens WHERE user_id=?',[$id]);audit('admin.password_reset',['user'=>$id],$uid);json_response(['ok'=>true]);}
if($action==='admin.grant'){require_once __DIR__.'/owner-grants.php';json_response(complimentary_grant(input()));}
if($action==='admin.cleanup'){$d=input();require_password($d);json_response(['expired'=>retention_sweep()]);}
if($action==='backups')json_response(['backups'=>sql('SELECT id,name,bytes,with_media,pinned,created_at FROM backups ORDER BY id DESC')->fetchAll()]);
if($action==='backup.create'){$d=input();require_password($d);$id=enqueue_task($uid,'backup',null,['with_media'=>(bool)($d['with_media']??false)]);json_response(['job'=>$id]);}
if($action==='backup.restore'){$d=input();require_password($d);if(($d['confirmation']??'')!=='RESTORE')fail('Type RESTORE to replace the current app data.');if((int)sql("SELECT COUNT(*) FROM jobs WHERE status IN ('queued','running')")->fetchColumn())fail('Wait until all processing jobs have finished.');$id=enqueue_task($uid,'restore',null,['backup'=>(int)($d['id']??0)]);audit('backup.restore_requested',['backup'=>(int)$d['id']],$uid);json_response(['job'=>$id]);}
if($action==='backup.import'){
    $d=input();require_password($d);$name=basename((string)($d['filename']??''));if(!preg_match('/^[a-zA-Z0-9_. -]+\.zip$/',$name))fail('Use a ZIP filename from the private backup import folder.');$path=ROOT.'/storage/backups/import/'.$name;if(!is_file($path))fail('Place the backup ZIP in storage/backups/import on the server first.');$token=bin2hex(random_bytes(16));$dest=ROOT.'/storage/backups/'.$token.'.zip';if(!copy($path,$dest))fail('Cannot import backup.');sql('INSERT INTO backups(user_id,token,name,bytes,with_media) VALUES(?,?,?,?,0)',[$uid,$token,$name,filesize($dest)]);json_response(['ok'=>true]);
}
if($action==='watch.create'){
    $d=input();$path=approved_watch_path((string)($d['path']??''));$owner=(int)($d['user_id']??$uid);if(!sql('SELECT id FROM users WHERE id=? AND active=1',[$owner])->fetch())fail('User not found.');$preset=!empty($d['preset_id'])?(int)$d['preset_id']:null;if($preset&&!sql('SELECT id FROM presets WHERE id=? AND user_id=?',[$preset,$owner])->fetch())fail('Preset must belong to the selected user.');sql('INSERT INTO watched_folders(user_id,path,name,preset_id,auto_queue) VALUES(?,?,?,?,?)',[$owner,$path,clean_name((string)($d['name']??basename($path)),100),$preset,!empty($d['auto_queue'])?1:0]);audit('watch.created',['owner'=>$owner,'path'=>$path],$uid);json_response(['ok'=>true]);
}
fail('Unknown administrator action.',404);
