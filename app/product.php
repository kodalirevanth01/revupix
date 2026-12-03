<?php
declare(strict_types=1);
require_once __DIR__.'/media.php';
require_once __DIR__.'/health.php';
require_once __DIR__.'/saas-auth.php';
require_once __DIR__.'/account-allowance.php';
require_once __DIR__.'/allowance-notices.php';
require_once __DIR__.'/auto-wait.php';
require_once __DIR__.'/policy-v8.php';
require_once __DIR__.'/retention-v8.php';
require_once __DIR__.'/scheduler-v8.php';
require_once __DIR__.'/batch-autofinish.php';
function setting(string $name,mixed $fallback=null):mixed{$v=sql('SELECT value_json FROM settings WHERE name=?',[$name])->fetchColumn();return $v===false?$fallback:json_decode($v,true);}
function put_setting(string $name,mixed $value):void{sql('INSERT INTO settings(name,value_json) VALUES(?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)',[$name,json_encode($value,JSON_THROW_ON_ERROR)]);}
function app_key():string{$k=trim(file_get_contents(ROOT.'/config/app.key'));if(!preg_match('/^[a-f0-9]{64}$/iD',$k))throw new RuntimeException('Invalid application key.');return hex2bin($k);}
function protect_secret(string $value):string{$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($value,'aes-256-gcm',app_key(),OPENSSL_RAW_DATA,$iv,$tag);if(!is_string($cipher)||strlen($tag)!==16)throw new RuntimeException('Could not protect the configured secret.');return base64_encode($iv.$tag.$cipher);}
function secret(string $name):string{$data=base64_decode((string)setting($name,''),true);if(!$data||strlen($data)<28)return '';return openssl_decrypt(substr($data,28),'aes-256-gcm',app_key(),OPENSSL_RAW_DATA,substr($data,0,12),substr($data,12,16))?:'';}
function client_ip():string{
    $ip=$_SERVER['REMOTE_ADDR']??'127.0.0.1';$trusted=cfg('trusted_proxies')??[];
    if(in_array($ip,$trusted,true)&&!empty($_SERVER['HTTP_X_FORWARDED_FOR'])){$candidate=trim(explode(',',$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);if(filter_var($candidate,FILTER_VALIDATE_IP))$ip=$candidate;}
    return $ip;
}
function identity_hash(string $value):string{return hash_hmac('sha256',strtolower(trim($value)),app_key());}
function audit(string $event,array $detail=[],?int $uid=null):void{sql('INSERT INTO audit_log(user_id,event,detail_json,ip_hash) VALUES(?,?,?,?)',[$uid??($_SESSION['uid']??null),$event,json_encode($detail,JSON_INVALID_UTF8_SUBSTITUTE),identity_hash(client_ip())]);}
function valid_areas(mixed $areas):array{
    if(!is_array($areas)||count($areas)<1||count($areas)>8)fail('Add between one and eight watermark areas.');$out=[];
    foreach($areas as $a){$v=valid_mask($a);$v['start']=max(0,min(21600,(float)($a['start']??0)));$v['end']=max(0,min(21600,(float)($a['end']??0)));if($v['end']&&$v['end']<=$v['start'])fail('Area end time must be after its start time.');$out[]=$v;}return $out;
}
function output_options(mixed $options):array{
    $o=is_array($options)?$options:[];
    return ['quality'=>in_array($o['quality']??'',['compact','high','maximum'],true)?$o['quality']:'high','resolution'=>in_array((string)($o['resolution']??''),['source','720','1080','2160'],true)?(string)$o['resolution']:'source','audio'=>in_array($o['audio']??'',['preserve','aac','mute'],true)?$o['audio']:'preserve','mode'=>in_array($o['mode']??'',['standard','enhanced'],true)?$o['mode']:'standard','suffix'=>preg_replace('/[^a-zA-Z0-9_-]/','',substr((string)($o['suffix']??'_cleaned'),0,40))?:'_cleaned','filename_pattern'=>preg_replace('/[^a-zA-Z0-9{}_ -]/','',substr((string)($o['filename_pattern']??'{original}{suffix}'),0,150))?:'{original}{suffix}','tracking'=>(bool)($o['tracking']??false),'repair_playback'=>(bool)($o['repair_playback']??false),'audio_denoise'=>(bool)($o['audio_denoise']??false),'audio_normalize'=>(bool)($o['audio_normalize']??false),'repair_audio'=>(bool)($o['repair_audio']??false),'audio_offset_ms'=>max(-5000,min(5000,(int)($o['audio_offset_ms']??0))),'reduce_flicker'=>(bool)($o['reduce_flicker']??false),'stabilize_cleanup'=>(bool)($o['stabilize_cleanup']??false)];
}
function output_filename(array $m):string{$o=effective_options($m);$name=strtr($o['filename_pattern'],['{original}'=>pathinfo($m['name'],PATHINFO_FILENAME),'{suffix}'=>$o['suffix'],'{index}'=>(string)$m['id'],'{date}'=>substr($m['completed_at']??gmdate('Y-m-d'),0,10)]);$name=mb_substr(preg_replace('/[^a-zA-Z0-9_. -]/','_',$name),0,180);return ($name?:'cleaned').'.'.($m['kind']==='video'?'mp4':'png');}
function effective_areas(array $m):array{$json=$m['areas_json']??null;if(!$json)$json=$m['batch_areas']??null;return $json?valid_areas(json_decode($json,true)):[valid_mask(json_decode($m['mask_json']?:$m['batch_mask'],true))+['start'=>0,'end'=>0]];}
function effective_options(array $m):array{return output_options(json_decode($m['options_json']??$m['batch_options']??'{}',true));}
function load_media(int $id):array{$m=sql('SELECT m.*,b.user_id,b.mask_json AS batch_mask,b.areas_json AS batch_areas,b.options_json AS batch_options FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.id=?',[$id])->fetch();if(!$m)fail('File not found.',404);return $m;}
function free_week(?DateTimeImmutable $at=null):array{
    $zone=new DateTimeZone('Asia/Kolkata');
    $local=($at??new DateTimeImmutable('now',new DateTimeZone('UTC')))->setTimezone($zone);
    $start=$local->setTime(0,0)->modify('-'.((int)$local->format('N')-1).' days');
    $utc=new DateTimeZone('UTC');
    return ['key'=>'week:'.$start->format('Y-m-d'),'start'=>$start->setTimezone($utc)->format('Y-m-d H:i:s'),'end'=>$start->modify('+7 days')->setTimezone($utc)->format('Y-m-d H:i:s'),'timezone'=>$zone->getName()];
}
function account_plan(int $uid,?DateTimeImmutable $at=null,?string $requestIpHash=null):array{
    $u=sql('SELECT * FROM users WHERE id=?',[$uid])->fetch();if(!$u)fail('Account not found.',404);
    $org=$u['org_id']?sql('SELECT * FROM organizations WHERE id=?',[$u['org_id']])->fetch():null;$holder=$org?:$u;$now=$at??new DateTimeImmutable('now',new DateTimeZone('UTC'));$nowEpoch=$now->getTimestamp();
    $comp=!empty($holder['manual_plan_id'])&&(!empty($holder['manual_granted_at']))&&(!$holder['manual_plan_until']||strtotime($holder['manual_plan_until'].' UTC')>$nowEpoch);
    $pid=$comp?$holder['manual_plan_id']:(($holder['plan_id']&&$holder['plan_until']&&strtotime($holder['plan_until'].' UTC')>$nowEpoch)?$holder['plan_id']:null);$plan=$pid?sql('SELECT * FROM plans WHERE id=?',[$pid])->fetch():false;
    $scope=$org?'org:'.$org['id']:'user:'.$uid;$day=free_day($now);$reset=$day['end'];$start=$day['start'];
    if($plan){$seats=$comp?(int)($holder['manual_seats']??1):(int)($org['seat_limit']??1);$limit=(int)$plan['monthly_videos']*(($org&&$plan['per_seat'])?$seats:1);
        if($comp){$month=$now->setTimezone(new DateTimeZone('UTC'))->modify('first day of this month')->setTime(0,0);$start=$month->format('Y-m-d H:i:s');$reset=$month->modify('+1 month')->format('Y-m-d H:i:s');if($holder['manual_plan_until']&&$holder['manual_plan_until']<$reset)$reset=$holder['manual_plan_until'];$keys=[$scope.':complimentary:'.$month->format('Y-m')=>$limit];}
        else{$start=null;$reset=$holder['plan_until'];$keys=[$scope.':'.strtotime($reset.' UTC')=>$limit];}
    }else{$limit=$u['video_limit']!==null?(int)$u['video_limit']:(int)setting('free_videos',10);if($limit===-1)$limit=null;
        $keys=['email:'.identity_hash($u['email']).':'.$day['key']=>$limit];$ipHash=$requestIpHash??(PHP_SAPI==='cli'?($u['created_ip']?:identity_hash(client_ip())):identity_hash(client_ip()));if(setting('enforce_ip',false)&&empty($u['free_ip_exempt'])&&$u['role']!=='admin')$keys['ip:'.$ipHash.':'.$day['key']]=(int)setting('ip_free_videos',10);}
    $grant=saas_active_grant($org?'organization':'user',$org?(int)$org['id']:$uid,$now);
    if($grant){
        $limit=$grant['unlimited']?null:(int)$grant['video_limit'];
        $month=$now->setTimezone(new DateTimeZone('UTC'))->modify('first day of this month')->setTime(0,0);
        $start=$month->format('Y-m-d H:i:s');$reset=$month->modify('+1 month')->format('Y-m-d H:i:s');
        if($grant['expires_at']&&$grant['expires_at']<$reset)$reset=$grant['expires_at'];
        $keys=[$scope.':saas-grant:'.$grant['id'].':'.$month->format('Y-m')=>$limit];
    }
    if($u['role']==='admin')$keys=[];$used=0;$reserved=0;$remaining=$u['role']==='admin'?null:$limit;$ipRemaining=null;
    foreach($keys as $k=>$max){$c=sql('SELECT * FROM usage_counters WHERE scope_key=?',[$k])->fetch()?:['used'=>0,'reserved'=>0];$available=$max===null?null:max(0,$max-$c['used']-$c['reserved']);
        if($available!==null)$remaining=$remaining===null?$available:min($remaining,$available);if(str_starts_with($k,'ip:'))$ipRemaining=$available;else{$used=(int)$c['used'];$reserved=(int)$c['reserved'];}}
    if($u['role']==='admin'){$c=sql("SELECT SUM(state='used') AS used,SUM(state='reserved') AS reserved FROM usage_reservations WHERE user_id=? AND period_start=?",[$uid,$day['start']])->fetch();$used=(int)$c['used'];$reserved=(int)$c['reserved'];}
    $grantPublic=$grant?array_intersect_key($grant,array_flip(['id','unlimited','video_limit','seats','concurrency_limit','storage_bytes','max_video_seconds','max_video_dimension','expires_at'])):null;
    if($grantPublic)$grantPublic['unlimited']=(bool)$grantPublic['unlimited'];
    return ['admin_exempt'=>$u['role']==='admin',
        'name'=>$u['role']==='admin'?'Owner / administrator':($grant?($grant['unlimited']?'Complimentary · Unlimited':'Complimentary creator access'):($plan['name']??'Free')),
        'paid'=>(bool)$plan||(bool)$grant,'complimentary'=>($comp&&(bool)$plan)||(bool)$grant,
        'is_owner'=>(bool)($u['is_owner']??false),'plan'=>$plan?:null,'grant'=>$grantPublic,'organization'=>$org?:null,
        'limit'=>$u['role']==='admin'?null:$limit,'used'=>$used,'reserved'=>$reserved,'remaining'=>$remaining,'ip_remaining'=>$ipRemaining,
        'period'=>$plan||$grant?'billing':'day','period_start'=>$start,'reset_at'=>$reset,'reset_timezone'=>$plan||$grant?'UTC':$day['timezone'],
        'keys'=>$keys,'storage_limit'=>$grant?(int)$grant['storage_bytes']:($u['storage_limit']??(int)setting('storage_gb',20)*1073741824),
        'email_verified'=>(bool)$u['email_verified_at'],'until'=>$grant?$grant['expires_at']:($plan?($comp?$holder['manual_plan_until']:$holder['plan_until']):null),
        'processing'=>['max_video_seconds'=>(int)($grant['max_video_seconds']??$plan['max_video_seconds']??setting('free_max_video_seconds',600)),
            'max_video_dimension'=>(int)($grant['max_video_dimension']??$plan['max_video_dimension']??setting('free_max_video_dimension',1920)),
            'max_concurrent'=>$u['role']==='admin'?16:(int)($grant['concurrency_limit']??$plan['max_concurrent']??setting('free_max_concurrent',1))]];
}
function reserve_video(array $m,int $uid,?string $requestIpHash=null):void{
    if($m['kind']!=='video')return;
    // Every engine serializes a customer's reservations before looking up a new token.
    // A non-locking missing-token read avoids gap-lock deadlocks between different uploads.
    sql('SELECT id FROM users WHERE id=? FOR UPDATE',[$uid]);
    $old=sql('SELECT * FROM usage_reservations WHERE media_token=?',[$m['token']])->fetch();if($old&&in_array($old['state'],['used','reserved'],true))return;
    enforce_video_limits($uid,$m);register_video_source($uid,$m,$m['_brand_asset']??null);
    $requestIpHash ??= PHP_SAPI==='cli' ? (sql('SELECT created_ip FROM users WHERE id=?',[$uid])->fetchColumn() ?: identity_hash(client_ip())) : identity_hash(client_ip());
    $plan=account_plan($uid,null,$requestIpHash);
    if(setting('require_verified_email',true)&&!$plan['email_verified']&&!in_array($requestIpHash,[identity_hash('127.0.0.1'),identity_hash('::1')],true))fail('Verify your email address before processing videos.',403);
    $keys=$plan['keys'];ksort($keys);
    foreach($keys as $key=>$max){sql('INSERT INTO usage_counters(scope_key) VALUES(?) ON DUPLICATE KEY UPDATE scope_key=VALUES(scope_key)',[$key]);$c=sql('SELECT * FROM usage_counters WHERE scope_key=? FOR UPDATE',[$key])->fetch();if($max!==null && $c['used']+$c['reserved']>=$max)throw new AutoAllowanceExhausted($plan['paid']?'Your billing-period video allowance has been used.':('Your daily '.(str_starts_with($key,'ip:')?'shared-IP ':'').'video allowance has been used. It renews at 00:00 India time each day, or choose a monthly plan.'),$plan['reset_at'],$requestIpHash,(int)$max);sql('UPDATE usage_counters SET reserved=reserved+1 WHERE scope_key=?',[$key]);}
    sql("INSERT INTO usage_reservations(media_token,user_id,keys_json,state,period_start,period_end) VALUES(?,?,?,'reserved',?,?) ON DUPLICATE KEY UPDATE keys_json=VALUES(keys_json),state='reserved',period_start=VALUES(period_start),period_end=VALUES(period_end),created_at=UTC_TIMESTAMP()",[$m['token'],$uid,json_encode(array_keys($keys)),$plan['period_start'],$plan['reset_at']]);
}
function settle_usage(string $token,bool $success): void {
    $owned = !db()->inTransaction();
    if ($owned) db()->beginTransaction();
    try {
        $reservation = sql('SELECT * FROM usage_reservations WHERE media_token=? FOR UPDATE', [$token])->fetch();
        if ($reservation && $reservation['state'] === 'reserved') {
            $keys = json_decode($reservation['keys_json'], true, 512, JSON_THROW_ON_ERROR);
            foreach ($keys as $key) {
                sql('UPDATE usage_counters SET reserved=GREATEST(0,reserved-1),used=used+? WHERE scope_key=?', [(int)$success, $key]);
            }
            sql("UPDATE usage_reservations SET state=?,charged_at=IF(?,UTC_TIMESTAMP(),charged_at) WHERE media_token=?",
                [$success ? 'used' : 'released', (int)$success, $token]);
            if ($success) notify_video_charge((int)$reservation['user_id'], $keys);
        }
        if ($owned) db()->commit();
    } catch (Throwable $e) {
        if ($owned && db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
function queue_files(int $uid,int $bid,array $ids=[],bool $reprocess=false,bool $automatic=false,?string $requestIpHash=null):int{
    own_batch($bid,$uid);db()->beginTransaction();
    try{sql('SELECT id FROM users WHERE id=? FOR UPDATE',[$uid]);$b=sql('SELECT * FROM batches WHERE id=? FOR UPDATE',[$bid])->fetch();$rows=sql('SELECT * FROM media WHERE batch_id=? FOR UPDATE',[$bid])->fetchAll();$n=0;
        foreach($rows as $m){if($ids&&!in_array((int)$m['id'],$ids,true))continue;if(!$m['kind']||$m['expired_at']||!is_file(media_path($m,'source')))continue;if(!in_array($m['status'],$reprocess?['ready','failed','canceled','done']:['ready','failed','canceled'],true))continue;
            if((int)sql("SELECT COUNT(*) FROM jobs WHERE media_id=? AND status IN ('queued','running')",[$m['id']])->fetchColumn())continue;
            insert_render_job($uid,$b,$m,$automatic,$requestIpHash);$n++;
        }if(!$n)fail('Select ready files or choose Reprocess completed files.');sql('UPDATE batches SET run_version=run_version+1 WHERE id=?',[$bid]);db()->commit();audit('batch.queued',['batch'=>$bid,'files'=>$n],$uid);return $n;
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function enqueue_task(int $uid,string $type,?int $mid,array $payload=[]):int{
    db()->beginTransaction();try{if($mid){$m=own_media($mid,$uid);if($type==='health'&&$m['kind']!=='video')fail('Video checks are available for videos only.');sql('SELECT id FROM batches WHERE id=? FOR UPDATE',[$m['batch_id']]);sql('SELECT id FROM media WHERE id=? FOR UPDATE',[$mid]);if($m['expired_at']||!is_file(media_path($m,'source')))fail('This source file has expired. Upload it again.');if((int)sql("SELECT COUNT(*) FROM jobs WHERE media_id=? AND status IN ('queued','running')",[$mid])->fetchColumn())fail('This file already has pending work.');}
    sql('INSERT INTO jobs(user_id,media_id,type,payload_json) VALUES(?,?,?,?)',[$uid,$mid,$type,json_encode($payload)]);$id=(int)db()->lastInsertId();db()->commit();return $id;}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function cancel_jobs(int $uid,int $bid,array $ids=[]):void{
    cancel_auto_waits($uid,$bid,$ids);
    own_batch($bid,$uid);$rows=sql("SELECT j.*,m.token FROM jobs j JOIN media m ON m.id=j.media_id WHERE m.batch_id=? AND j.user_id=? AND j.status IN ('queued','running')",[$bid,$uid])->fetchAll();
    foreach($rows as $j){if($ids&&!in_array((int)$j['media_id'],$ids,true))continue;$changed=sql("UPDATE jobs SET status='canceled',cancel_requested=1,completed_at=UTC_TIMESTAMP() WHERE id=? AND status='queued'",[$j['id']])->rowCount();if($changed){if($j['type']==='render'){settle_usage($j['token'],false);if (!restore_saved_result($j)) sql("UPDATE media SET status='canceled',progress=0 WHERE id=?",[$j['media_id']]);}}else sql("UPDATE jobs SET cancel_requested=1 WHERE id=? AND status='running'",[$j['id']]);}
}
function expire_media(array $m,string $reason):bool{
    db()->beginTransaction();sql('SELECT id FROM batches WHERE id=? FOR UPDATE',[$m['batch_id']]);$fresh=sql('SELECT status FROM media WHERE id=? FOR UPDATE',[$m['id']])->fetchColumn();
    if($fresh!=='done'||(int)sql("SELECT COUNT(*) FROM jobs WHERE media_id=? AND status IN ('queued','running')",[$m['id']])->fetchColumn()){db()->rollBack();return false;}
    $lock=fopen(media_path($m,'lock'),'c');if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);db()->rollBack();return false;}
    try{
        $types=['output','preview','clean_thumb','live'];if(setting('delete_sources',true))$types=array_merge($types,['source','partial','thumb']);
        foreach($types as $type){$path=media_path($m,$type);if(is_file($path)&&!@unlink($path)){db()->rollBack();audit('retention.retry',['media'=>$m['id']],(int)$m['user_id']);return false;}}
        sql("UPDATE media SET status='expired',expired_at=UTC_TIMESTAMP(),output_bytes=0,source_bytes=?,preview_at=NULL,error=? WHERE id=?",[setting('delete_sources',true)?0:$m['source_bytes'],$reason,$m['id']]);db()->commit();audit('media.expired',['media'=>$m['id'],'reason'=>$reason],(int)$m['user_id']);return true;
    }finally{if(db()->inTransaction())db()->rollBack();flock($lock,LOCK_UN);fclose($lock);}
}
function retention_sweep(?int $uid=null):int{
    if((int)setting('product_version',0)>=8)return retention_sweep_v8($uid);
    $keep=max(1,(int)setting('retained_videos',20));$days=max(0,(int)setting('retention_days',0));$count=0;
    $users=$uid?[['id'=>$uid]]:sql('SELECT id FROM users')->fetchAll();
    foreach($users as $u){$rows=sql("SELECT m.*,b.user_id FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=? AND m.status='done' AND m.kind='video' ORDER BY m.completed_at DESC,m.id DESC",[$u['id']])->fetchAll();foreach($rows as $i=>$m){$age=$days&&strtotime($m['completed_at'].' UTC')<time()-$days*86400;if($i>=$keep||$age)if(expire_media($m,$age?'Removed by the retention age policy.':'Only your latest '.$keep.' cleaned videos are retained.'))$count++;}}
    return $count;
}
function require_password(array $d):void{$u=user();$hash=sql('SELECT password FROM users WHERE id=?',[$u['id']])->fetchColumn();if(!password_verify((string)($d['confirm_password']??''),$hash))fail('Enter your current password to confirm this action.',403);if(function_exists('mfa_stepup'))mfa_stepup($d,(int)$u['id']);}
function public_organization(?array $org):?array{if($org)foreach(array_keys($org)as $key)if(str_starts_with($key,'manual_')||$key==='billing_email')unset($org[$key]);return $org;}
function public_account(int $uid):array{$plan=account_plan($uid);unset($plan['keys']);$plan['organization']=public_organization($plan['organization']);return $plan;}
require_once __DIR__.'/suite-storage.php';
function product_state(int $uid):array{
    $plan=public_account($uid);$used=(int)sql('SELECT COALESCE(SUM(m.source_bytes+m.output_bytes),0) FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$uid])->fetchColumn();
    $retention=video_policy($uid);
    return ['account'=>$plan,'storage_bytes'=>$used+branding_storage_bytes($uid),'retained_videos'=>$retention['keep'],'retention'=>$retention,'retention_days'=>$retention['days'],'delete_sources'=>true,'presets'=>sql('SELECT * FROM presets WHERE user_id=? ORDER BY name',[$uid])->fetchAll(),'plans'=>sql('SELECT id,name,kind,monthly_videos,price_minor,currency,max_seats,per_seat FROM plans WHERE active=1')->fetchAll(),'providers'=>['stripe'=>(bool)setting('billing_stripe',false)&&secret('stripe_secret')!=='','razorpay'=>(bool)setting('billing_razorpay',false)&&secret('razorpay_secret')!==''],'jobs'=>sql('SELECT id,media_id,type,status,progress,error,result_json,created_at FROM jobs WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid])->fetchAll()];
}
if(PHP_SAPI!=='cli'&&setting('force_https',false)&&!in_array(client_ip(),['127.0.0.1','::1'],true)){
    if(!request_is_https()){http_response_code(403);header('Content-Type: application/json');echo json_encode(['error'=>'Use the configured HTTPS address to access this application.']);exit;}
}
