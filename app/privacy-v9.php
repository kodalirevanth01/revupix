<?php
declare(strict_types=1);
require_once __DIR__.'/suite.php';

function privacy_has_billing_changes():bool {
    return (bool)sql("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='billing_changes'")->fetchColumn();
}

function refresh_erasure_billing(int $uid,?callable $request=null):void {
    $request??='provider_request';
    foreach(sql("SELECT * FROM subscriptions WHERE user_id=? AND provider IN ('stripe','razorpay') AND status NOT IN ('cancelled','canceled','expired','completed','incomplete_expired','failed')",[$uid])->fetchAll() as $sub){
        if($sub['provider']==='stripe'&&!$sub['provider_id']&&str_starts_with((string)$sub['checkout_id'],'cs_')){
            $session=$request('stripe','GET','checkout/sessions/'.rawurlencode($sub['checkout_id']));
            if(($session['id']??'')!==$sub['checkout_id'] || (string)($session['client_reference_id']??'')!==(string)$sub['id'] || ($session['mode']??'')!=='subscription') fail('The provider did not confirm the pending checkout identity.',409);
            if(($session['status']??'')==='expired'&&empty($session['subscription'])) sql("UPDATE subscriptions SET status='expired' WHERE id=? AND user_id=? AND status='pending' AND provider_id IS NULL",[$sub['id'],$uid]);
            elseif(is_string($session['subscription']??null) && str_starts_with($session['subscription'],'sub_'))reconcile_subscription('stripe',$session['subscription'],(int)$sub['id'],$request);
        }elseif(str_starts_with((string)$sub['provider_id'],'sub_')){
            reconcile_subscription($sub['provider'],$sub['provider_id'],(int)$sub['id'],$request);
        }
    }
}

function erasure_blockers(int $uid):array {
    $user=sql('SELECT role,is_owner FROM users WHERE id=?',[$uid])->fetch();
    if (!$user) return ['This account has already been removed.'];
    $brand=(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$uid])->fetchColumn();
    $issues=[];
    if ($user['is_owner']) $issues[]='The product owner account is protected.';
    if ($user['role']==='admin' && !sql("SELECT id FROM users WHERE id<>? AND role='admin' AND active=1 LIMIT 1",[$uid])->fetch()) $issues[]='Keep another enabled administrator.';
    if (sql('SELECT id FROM organizations WHERE owner_id=? LIMIT 1',[$uid])->fetch() || sql('SELECT id FROM brand_teams WHERE owner_id=? LIMIT 1',[$brand])->fetch()) $issues[]='Transfer ownership of your organizations and creative teams first.';
    if (sql("SELECT id FROM jobs WHERE user_id=? AND status IN ('queued','running') LIMIT 1",[$uid])->fetch()
        || sql("SELECT id FROM brand_jobs WHERE user_id=? AND status IN ('queued','processing') LIMIT 1",[$brand])->fetch()
        || sql("SELECT id FROM brand_studio_tasks WHERE user_id=? AND status IN ('queued','processing') LIMIT 1",[$brand])->fetch()
        || sql("SELECT id FROM workflow_runs WHERE user_id=? AND status NOT IN ('done','failed','cancelled') LIMIT 1",[$uid])->fetch()) $issues[]='Finish or cancel active processing and workflow steps.';
    if (sql("SELECT id FROM subscriptions WHERE user_id=? AND provider IN ('stripe','razorpay') AND ((provider_id IS NOT NULL AND status NOT IN ('cancelled','canceled','expired','completed','incomplete_expired','failed')) OR (provider_id IS NULL AND status='pending' AND (checkout_id IS NOT NULL OR created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 24 HOUR)))) LIMIT 1",[$uid])->fetch())
        $issues[]='Finish or cancel outstanding checkout and wait for the payment provider to confirm the subscription has ended.';
    if (privacy_has_billing_changes() && sql("SELECT id FROM billing_changes WHERE user_id=? AND status NOT IN ('cancelled','applied') LIMIT 1",[$uid])->fetch()) $issues[]='Resolve your pending billing change.';
    return $issues;
}

// An irreversible restore barrier lives outside the database and the archives it protects.
function erasure_generation():string {
    $directory=ROOT.'/storage/privacy';
    if (!is_dir($directory)) return '';
    $entries=scandir($directory);
    if ($entries===false) throw new RuntimeException('Cannot read the account-erasure ledger.');
    $markers=array_values(array_filter($entries,fn($name)=>preg_match('/^[0-9a-f]{32}\.erased$/D',$name)));
    return $markers ? hash('sha256',implode("\n",$markers)) : '';
}
function record_erasure_generation(string $token):void {
    if (!preg_match('/^[0-9a-f]{32}$/D',$token)) throw new RuntimeException('Invalid erasure marker.');
    $directory=ROOT.'/storage/privacy';
    if (!is_dir($directory) && !mkdir($directory,0700,true) && !is_dir($directory)) throw new RuntimeException('Cannot initialize the erasure ledger.');
    $path=$directory.'/'.$token.'.erased';
    if (is_file($path)) return;
    $stream=fopen($path,'x');
    if (!$stream) throw new RuntimeException('Cannot save the account-erasure marker.');
    fclose($stream);
}
function check_privacy_backup(array $dump):void {
    if (!hash_equals(erasure_generation(),(string)($dump['privacy_generation']??''))) {
        fail('This backup belongs to a different account-erasure history. Use a backup taken after the latest completed erasure. On a replacement server also copy the latest storage/privacy directory.',409);
    }
}
function privacy_no_erasure_in_progress():void {
    if(sql("SELECT id FROM erasure_jobs WHERE status IN ('queued','processing','retry') LIMIT 1")->fetch()) fail('Wait for the pending account erasure to finish before backing up or restoring.',409);
}

function erasure_manifest(int $uid):array {
    $brand=(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$uid])->fetchColumn();
    $paths=[];
    $email=sql('SELECT email FROM users WHERE id=?',[$uid])->fetchColumn();
    foreach(glob(ROOT.'/storage/mail/*.txt')?:[] as $mail){
        if(is_link($mail)||!preg_match('/^[0-9a-f]{24}\.txt$/D',basename($mail)))continue;
        $stream=fopen($mail,'rb');
        if(!$stream)throw new RuntimeException('Cannot check a local email spool entry.');
        try{$to=trim((string)fgets($stream,1024));}finally{fclose($stream);}
        if($email && strcasecmp($to,'To: '.$email)===0)$paths[]=$mail;
    }
    foreach(sql('SELECT m.* FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$uid])->fetchAll() as $media){
        if(!preg_match('/^[0-9a-f]{32}$/D',$media['token'])) throw new RuntimeException('Unexpected account media identifier.');
        foreach(['source','partial','lock','thumb','clean_thumb','output','preview','live'] as $type) $paths[]=media_path($media,$type);
        foreach(['tmp','tracking'] as $folder) foreach(glob(ROOT.'/storage/'.$folder.'/'.$media['token'].'.*')?:[] as $path) $paths[]=$path;
    }
    $root=ROOT.'/modules/brand/storage/';
    // Only database-generated media paths inside this user's asset and job records are eligible.
    foreach(sql('SELECT path,thumb,render_path,metadata FROM brand_assets WHERE user_id=?',[$brand])->fetchAll() as $a) {
        foreach(array_filter([$a['path'],$a['thumb'],$a['render_path'],json_decode($a['metadata']??'{}',true)['animated_path']??null]) as $relative) $paths[]=$root.$relative;
    }
    foreach(sql('SELECT id,output_path FROM brand_jobs WHERE user_id=?',[$brand])->fetchAll() as $j){
        if ($j['output_path']) $paths[]=$root.$j['output_path'];
        foreach(['logs/job-%d.log','logs/job-stdout-%d.log','logs/progress-%d.txt','tmp/captions-%d.ass'] as $pattern) $paths[]=$root.sprintf($pattern,$j['id']);
    }
    foreach(sql('SELECT path FROM brand_export_archives WHERE user_id=?',[$brand])->fetchAll() as $a) if($a['path']) $paths[]=$root.$a['path'];
    foreach(sql('SELECT id FROM brand_upload_sessions WHERE user_id=?',[$brand])->fetchAll() as $a) if(preg_match('/^[0-9a-f]{40}$/D',$a['id'])) $paths[]=$root.'tmp/upload-'.$a['id'].'.part';
    foreach(sql('SELECT id,kind,input,result FROM brand_studio_tasks WHERE user_id=?',[$brand])->fetchAll() as $t){
        $in=json_decode($t['input']??'{}',true);$out=json_decode($t['result']??'{}',true);
        if($t['kind']==='backup'&&!empty($out['path'])) $paths[]=$root.$out['path'];
        if($t['kind']==='restore'&&!empty($in['path'])) $paths[]=$root.$in['path'];
        $paths[]=$root.'tmp/manifest-'.$t['id'].'.json';
    }
    foreach(sql("SELECT definition FROM brand_premium_items WHERE user_id=? AND kind='font'",[$brand])->fetchAll() as $f){
        $data=json_decode($f['definition'],true);
        if(!empty($data['path'])) $paths[]=$root.$data['path'];
    }
    // Unified instance backups belong to the installation, including archives an admin created.
    return ['brand_id'=>$brand,'marker'=>bin2hex(random_bytes(16)),'paths'=>array_values(array_unique($paths))];
}

function erase_private_file(string $path):void {
    $normalized=str_replace('\\','/',$path);
    $primary=str_replace('\\','/',ROOT).'/storage/';
    $brand=str_replace('\\','/',ROOT).'/modules/brand/storage/';
    if (str_contains($normalized,"\0")) throw new RuntimeException('Invalid account media path.');
    $base=str_starts_with($normalized,$brand)?$brand:$primary;
    $allow=$base===$brand?'uploads|exports|tmp|logs|backups|fonts|thumbs':'uploads|outputs|tmp|tracking|thumbs|previews|mail';
    if (preg_match('~(?:^|/)\.{1,2}(?:/|$)~',substr($normalized,strlen($base))) || !str_starts_with($normalized,$base) || !preg_match('~^(?:'.$allow.')/[a-zA-Z0-9_./ -]+$~D',substr($normalized,strlen($base)))) throw new RuntimeException('Account file is outside the media folders.');
    if (!file_exists($path) && !is_link($path)) return;
    $real=realpath($path);$realBase=realpath($base);
    if (!$real || !$realBase || is_link($path) || !is_file($path) || !str_starts_with(str_replace('\\','/',$real),rtrim(str_replace('\\','/',$realBase),'/').'/')) throw new RuntimeException('An account media path cannot be verified.');
    if (!unlink($path)) throw new RuntimeException('An account file is busy. Erasure will retry.');
}

/** Account erasure remains pending until every managed private cloud copy is removed. */
function erasure_cloud_ready(int $uid): void {
    require_once __DIR__.'/cloud-storage.php';
    if(!cloud_storage_ready())return;
    cloud_storage_coordinated(function()use($uid):void{
        sql("UPDATE cloud_storage_objects SET status='delete_pending',attempts=0,available_at=UTC_TIMESTAMP() WHERE user_id=? AND status NOT IN ('deleted','delete_pending','deleting','delete_failed')",[$uid]);
    });
    if((int)sql("SELECT COUNT(*) FROM cloud_storage_objects WHERE user_id=? AND status<>'deleted'",[$uid])->fetchColumn())
        fail('Private cloud file deletion is pending. Keep the cloud worker running and resolve any failed deletion in the owner storage queue.',409);
}

function erase_account_records(int $uid,int $brand,int $request):void {
    $user=sql('SELECT email FROM users WHERE id=? FOR UPDATE',[$uid])->fetch();
    if (!$user) throw new RuntimeException('Account disappeared during erasure.');
    foreach(sql("SELECT media_token FROM usage_reservations WHERE user_id=? AND state='reserved'",[$uid])->fetchAll(PDO::FETCH_COLUMN) as $token) settle_usage($token,false);
    sql('DELETE FROM suite_accounts WHERE user_id=?',[$uid]);
    foreach(['brand_team_publications'=>'publisher_id','brand_review_comments'=>'user_id','brand_batch_runs'=>'user_id','brand_jobs'=>'user_id','brand_projects'=>'user_id','brand_assets'=>'user_id','brand_audit_logs'=>'user_id'] as $table=>$col) sql("DELETE FROM $table WHERE $col=?",[$brand]);
    sql('DELETE FROM brand_users WHERE id=?',[$brand]);
    sql("UPDATE support_messages SET body='Message removed after account erasure',author_id=NULL WHERE author_id=?",[$uid]);
    sql('DELETE FROM ownership_transfers WHERE from_user=? OR to_user=?',[$uid,$uid]);
    if(privacy_has_billing_changes()) sql('DELETE FROM billing_changes WHERE user_id=?',[$uid]);
    foreach(['usage_reservations','subscriptions','audit_log'] as $table) sql("DELETE FROM $table WHERE user_id=?",[$uid]);
    sql('DELETE FROM invitations WHERE LOWER(email)=?',[strtolower($user['email'])]);
    sql('DELETE FROM account_requests WHERE user_id=? AND id<>?',[$uid,$request]);
    sql("UPDATE account_requests SET user_id=NULL,status='completed',reason='Account erased',staff_note='Account, local media and managed private cloud copies erased.',completed_at=UTC_TIMESTAMP() WHERE id=?",[$request]);
    if((int)setting('cloud_storage_schema_version',0)>=1)sql("DELETE FROM cloud_storage_objects WHERE user_id=? AND status='deleted'",[$uid]);
    if((int)setting('saas_schema_version',0)>=1)sql("DELETE FROM saas_grants WHERE target_type='user' AND target_id=?",[$uid]);
    sql('DELETE FROM users WHERE id=?',[$uid]);
}

// Serialize erasure against the same backup/restore guard without stopping unrelated media jobs.
function erasure_guard(callable $operation):mixed {
    $lock=(string)sql("SELECT CONCAT(DATABASE(),'_suite_media')")->fetchColumn();
    if((int)sql('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1) fail('Backup or restore in progress. Please retry shortly.',409);
    try{return $operation();}finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}

function erasure_enqueue(int $requestId,int $actor):array {
    return erasure_guard(function()use($requestId,$actor){
        $r=sql("SELECT user_id,status FROM account_requests WHERE id=? AND kind='deletion'",[$requestId])->fetch();
        if(!$r) fail('Deletion request unavailable.',404);
        if(in_array($r['status'],['erasing','completed'],true)) return ['ok'=>true,'status'=>$r['status']];
        if(!in_array($r['status'],['pending','reviewing','needs_action'],true) || !$r['user_id']) fail('A current deletion request is required.',409);
        $uid=(int)$r['user_id'];
        if($uid===$actor) fail('Another administrator must fulfill your request.',409);
        $lock=customer_lock($uid);
        try {
            db()->beginTransaction();
            $r=sql('SELECT * FROM account_requests WHERE id=? FOR UPDATE',[$requestId])->fetch();
            if(!in_array($r['status'],['pending','reviewing','needs_action'],true)) fail('This deletion request changed. Refresh it.',409);
            if($issues=erasure_blockers($uid)) fail(implode(' ',$issues),409);
            $manifest=erasure_manifest($uid);
            sql('INSERT INTO erasure_jobs(request_id,user_id,manifest) VALUES(?,?,?)',[$requestId,$uid,json_encode($manifest,JSON_THROW_ON_ERROR)]);
            sql('UPDATE users SET active=0,session_version=session_version+1 WHERE id=?',[$uid]);
            sql('DELETE FROM api_tokens WHERE user_id=?',[$uid]);sql('DELETE FROM account_tokens WHERE user_id=?',[$uid]);
            sql('UPDATE brand_users SET active=0,auth_version=auth_version+1 WHERE id=?',[$manifest['brand_id']]);
            sql('DELETE FROM brand_api_tokens WHERE user_id=?',[$manifest['brand_id']]);sql('DELETE FROM brand_studio_sessions WHERE user_id=?',[$manifest['brand_id']]);
            sql("UPDATE account_requests SET status='erasing',staff_note='Access closed; account erasure queued.' WHERE id=?",[$requestId]);
            audit('account.erasure_approved',['request'=>$requestId],$actor);
            db()->commit();return ['ok'=>true,'status'=>'erasing'];
        }catch(Throwable $e){if(db()->inTransaction()) db()->rollBack();throw $e;}finally{customer_unlock($lock);}
    });
}

function erasure_tick(?int $onlyRequest=null):void {
    $jobs=sql("SELECT id,request_id,user_id FROM erasure_jobs WHERE status IN ('queued','processing','retry')".($onlyRequest===null?'':' AND request_id=?')." ORDER BY id LIMIT 5",$onlyRequest===null?[]:[$onlyRequest])->fetchAll();
    foreach($jobs as $job){
        try {
            erasure_guard(function()use($job){
                $uid=(int)$job['user_id'];$lock=customer_lock($uid);
                try {
                    $current=sql('SELECT manifest,status FROM erasure_jobs WHERE id=?',[$job['id']])->fetch();
                    if(!$current || $current['status']==='completed') return;
                    if($issues=erasure_blockers($uid)) throw new RuntimeException(implode(' ',$issues));
                    $manifest=json_decode($current['manifest'],true,512,JSON_THROW_ON_ERROR);
                    // Re-scan for files a request already in flight may have finished writing.
                    $refresh=erasure_manifest($uid);
                    $manifest['paths']=array_values(array_unique(array_merge($manifest['paths'],$refresh['paths'])));
                    sql("UPDATE erasure_jobs SET status='processing',manifest=?,error=NULL WHERE id=?",[json_encode($manifest,JSON_THROW_ON_ERROR),$job['id']]);
                    record_erasure_generation($manifest['marker']);
                    erasure_cloud_ready($uid);
                    foreach($manifest['paths'] as $path) erase_private_file($path);
                    db()->beginTransaction();
                    erase_account_records($uid,(int)$manifest['brand_id'],(int)$job['request_id']);
                    sql("UPDATE erasure_jobs SET status='completed',manifest=NULL,error=NULL,completed_at=UTC_TIMESTAMP() WHERE id=?",[$job['id']]);
                    db()->commit();
                }finally{if(db()->inTransaction()) db()->rollBack();customer_unlock($lock);}
            });
        }catch(Throwable $e){
            sql("UPDATE erasure_jobs SET status='retry',error=? WHERE id=? AND status<>'completed'",[mb_substr($e->getMessage(),0,1000),$job['id']]);
        }
    }
}

