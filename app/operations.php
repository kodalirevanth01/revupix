<?php
declare(strict_types=1);
require_once __DIR__.'/product.php';
require_once __DIR__.'/unified-db.php';
require_once __DIR__.'/privacy-v9.php';
require_once __DIR__.'/finish-data-upgrade.php';
function backup_tables():array{return ['settings','plans','users','organizations','invitations','presets','batches','media','usage_counters','usage_reservations','subscriptions','webhook_events','audit_log','watched_folders','watched_imports','notifications','support_tickets','support_messages','billing_invoices',...array_map(fn($t)=>'brand_'.$t,brand_tables()),'suite_accounts','suite_transfers','suite_video_lifecycle','workflows','workflow_runs','account_requests','processing_attempts','ownership_transfers',...(privacy_has_billing_changes()?['billing_changes']:[]),...((int)setting('saas_schema_version',0)>=1?['saas_grants']:[]),...((int)setting('cloud_storage_schema_version',0)>=1?['cloud_storage_profiles','cloud_storage_objects']:[])];}
function backup_media_roots():array{return ['media/uploads'=>ROOT.'/storage/uploads','media/outputs'=>ROOT.'/storage/outputs','media/thumbs'=>ROOT.'/storage/thumbs','media/previews'=>ROOT.'/storage/previews','brand/uploads'=>ROOT.'/modules/brand/storage/uploads','brand/exports'=>ROOT.'/modules/brand/storage/exports'];}
function suite_backup_guard(callable $operation):array {
    require_once __DIR__.'/cloud-storage.php';
    $lock=(string)sql("SELECT CONCAT(DATABASE(),'_suite_media')")->fetchColumn();
    if((int)sql('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1)fail('The studio is busy. Retry the backup shortly.',409);
    $cloudLock=cloud_storage_lock_name();$cloudHeld=false;$maintenanceLock=account_maintenance_lock_name();$maintenanceHeld=false;
    $marker=ROOT.'/storage/maintenance';$owned=!is_file($marker);
    try {
        $cloudHeld=(int)sql('SELECT GET_LOCK(?,5)',[$cloudLock])->fetchColumn()===1;
        if(!$cloudHeld)fail('Wait for the active cloud transfer to finish before backing up or restoring.',409);
        $maintenanceHeld=(int)sql('SELECT GET_LOCK(?,5)',[$maintenanceLock])->fetchColumn()===1;
        if(!$maintenanceHeld)fail('Account maintenance is busy. Retry the backup shortly.',409);
        privacy_no_erasure_in_progress();
        if((int)sql("SELECT (SELECT COUNT(*) FROM jobs WHERE status='running' AND type NOT IN ('backup','restore'))+(SELECT COUNT(*) FROM brand_jobs WHERE status='processing')+(SELECT COUNT(*) FROM brand_studio_tasks WHERE status='processing')")->fetchColumn())fail('Wait for active video processing and background tasks to finish before backing up or restoring.',409);
        if($owned)file_put_contents($marker,'The studio is creating or restoring a backup. Please retry shortly.');
        return $operation();
    }finally{
        if($owned)@unlink($marker);
        if($maintenanceHeld)sql('SELECT RELEASE_LOCK(?)',[$maintenanceLock]);
        if($cloudHeld)sql('SELECT RELEASE_LOCK(?)',[$cloudLock]);
        sql('SELECT RELEASE_LOCK(?)',[$lock]);
    }
}
function create_backup(int $uid,bool $withMedia,?callable $tick=null):array{return suite_backup_guard(fn()=>create_backup_contents($uid,$withMedia,$tick));}
function create_backup_contents(int $uid,bool $withMedia,?callable $tick=null):array{
    $token=bin2hex(random_bytes(16));$manifest=ROOT.'/storage/tmp/'.$token.'.manifest.json';$dumpfile=ROOT.'/storage/tmp/'.$token.'.database.json';$target=ROOT.'/storage/backups/'.$token.'.zip';
    $dump=['format'=>'watermark-remover','version'=>9,'privacy_generation'=>erasure_generation(),'created_at'=>gmdate(DATE_ATOM),'with_media'=>$withMedia,'tables'=>[]];
    db()->beginTransaction();try{foreach(backup_tables()as $table)$dump['tables'][$table]=sql('SELECT * FROM `'.$table.'`')->fetchAll();db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
    file_put_contents($dumpfile,json_encode($dump,JSON_THROW_ON_ERROR));$entries=[['path'=>$dumpfile,'name'=>'database.json'],['path'=>ROOT.'/config/app.key','name'=>'app.key'],['path'=>ROOT.'/modules/brand/config/auth.key','name'=>'brand.key']];
    if($withMedia)foreach(backup_media_roots()as $prefix=>$directory)foreach(glob($directory.'/*')?:[]as $file)if(is_file($file)&&!is_link($file)&&preg_match(str_starts_with($prefix,'brand/')?'/^[a-zA-Z0-9_.-]+$/D':'/^[a-f0-9]{32}\.(media|mp4|png|jpg|cleaned\.jpg)$/D',basename($file)))$entries[]=['path'=>$file,'name'=>$prefix.'/'.basename($file)];
    try{file_put_contents($manifest,json_encode($entries));run_process([cfg('python'),ROOT.'/bin/media_tools.py','archive',$manifest,$target],3600,$tick);sql('INSERT INTO backups(user_id,token,name,bytes,with_media) VALUES(?,?,?,?,?)',[$uid,$token,'Watermark Remover '.date('d M Y H:i'),filesize($target),$withMedia?1:0]);$id=(int)db()->lastInsertId();audit('backup.created',['id'=>$id,'with_media'=>$withMedia],$uid);return ['id'=>$id,'bytes'=>filesize($target)];}finally{@unlink($manifest);@unlink($dumpfile);}
}
function restore_backup(int $uid,int $id):array{return suite_backup_guard(fn()=>restore_backup_contents($uid,$id));}
function restore_backup_contents(int $uid,int $id):array{
    $restoreTables=backup_tables();
    $backup=sql('SELECT * FROM backups WHERE id=?',[$id])->fetch();if(!$backup)fail('Backup not found.',404);
    $staging=ROOT.'/storage/tmp/restore-'.bin2hex(random_bytes(12));mkdir($staging,0700,true);
    $marker=ROOT.'/storage/maintenance';$oldKey=file_get_contents(ROOT.'/config/app.key');$oldBrandKey=file_get_contents(ROOT.'/modules/brand/config/auth.key');$undo=[];
    try{
        run_process([cfg('python'),ROOT.'/bin/backup_extract.py',ROOT.'/storage/backups/'.$backup['token'].'.zip',$staging],1800);
        $dump=json_decode(file_get_contents($staging.'/database.json'),true,512,JSON_THROW_ON_ERROR);
        if(($dump['format']??'')!=='watermark-remover'||!in_array($dump['version']??0,[2,3,4,5,6,7,8,9],true))fail('This is not a compatible application backup.');
        if($dump['version']<9)fail('This backup predates the SaaS and cloud storage update. Restore it into its matching previous installation, then run the current upgrade.');
        $brandKey=trim(file_get_contents($staging.'/brand.key'));if(!preg_match('/^[a-f0-9]{64}$/D',$brandKey))fail('Invalid branding encryption key.');
        $key=trim(file_get_contents($staging.'/app.key'));if(!preg_match('/^[a-f0-9]{64}$/',$key))fail('Invalid backup encryption key.');
        if($dump['version']<6)foreach(['notifications','support_tickets','support_messages','billing_invoices']as $newTable)$dump['tables'][$newTable]=[];
        $dump['tables']['billing_changes']??=[];
        check_privacy_backup($dump);
        $dump['tables']['ownership_transfers']??=[];
        foreach($restoreTables as $table){if(!isset($dump['tables'][$table])||!is_array($dump['tables'][$table]))fail('Incomplete backup: '.$table);$columns=sql('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_COLUMN);foreach($dump['tables'][$table]as $row)if(!is_array($row)||array_diff(array_keys($row),$columns))fail('Unknown columns in backup.');}
        require_once __DIR__.'/cloud-backup.php';
        $dump=cloud_backup_prepare_restore($dump,$key);
        create_backup($uid,true);file_put_contents($marker,'Restoring a backup. Please try again shortly.');
        // Stage copies for rollback before changing the database.
        foreach(backup_media_roots()as $prefix=>$directory)foreach(glob($staging.'/'.$prefix.'/*')?:[]as $file){$dest=$directory.'/'.basename($file);$previous=null;if(is_file($dest)){$previous=$staging.'/undo-'.count($undo);if(!copy($dest,$previous))throw new RuntimeException('Cannot stage rollback copy.');}$undo[]=[$dest,$previous];if(!copy($file,$dest))throw new RuntimeException('Cannot restore media.');}
        db()->exec('SET FOREIGN_KEY_CHECKS=0');db()->beginTransaction();
        try{
            sql('DELETE FROM jobs');sql('DELETE FROM api_tokens');sql('DELETE FROM account_tokens');sql('DELETE FROM login_attempts');
            foreach(array_reverse($restoreTables)as $table)db()->exec('DELETE FROM `'.$table.'`');
            foreach($restoreTables as $table)foreach($dump['tables'][$table]as $row){if(!$row)continue;$columns=array_keys($row);sql('INSERT INTO `'.$table.'` (`'.implode('`,`',$columns).'`) VALUES('.implode(',',array_fill(0,count($row),'?')).')',array_values($row));}
            if($dump['version']<6)foreach(['users','organizations']as $table)db()->exec('UPDATE '.$table.' o SET manual_plan_id=plan_id,manual_plan_until=plan_until'.($table==='organizations'?',manual_seats=seat_limit':'').' WHERE plan_until>UTC_TIMESTAMP() AND NOT EXISTS(SELECT 1 FROM subscriptions s WHERE s.'.($table==='organizations'?'org_id':'user_id').'=o.id AND s.plan_id=o.plan_id AND s.period_end=o.plan_until)');
            sql('UPDATE users SET session_version=session_version+1,mfa_pending=NULL,mfa_pending_until=NULL');sql("UPDATE usage_counters SET reserved=0");sql("UPDATE usage_reservations SET state='released' WHERE state='reserved'");sql("UPDATE media SET status='ready',progress=0 WHERE status IN ('queued','processing')");
            if((int)setting('schema_version',2)<3){put_setting('free_videos',200);put_setting('ip_free_videos',200);put_setting('schema_version',3);}
            foreach(['abandoned_upload_hours'=>72,'unfinished_media_days'=>14,'temporary_file_hours'=>48,'backup_keep'=>5,'backup_days'=>30,'queue_paused'=>false,'minimum_free_gb'=>1,'worker_threads'=>4,'job_retry_limit'=>2,'job_retry_delay'=>30,'quality_checks'=>true,'quality_retry'=>true,'refund_revoke_full'=>true]as $n=>$v)sql('INSERT IGNORE INTO settings(name,value_json) VALUES(?,?)',[$n,json_encode($v)]);put_setting('schema_version',6);sql("UPDATE notifications SET email_state='off' WHERE email_state='pending'");
            if(empty($dump['with_media']))sql("UPDATE media SET status='expired',expired_at=UTC_TIMESTAMP(),source_bytes=0,output_bytes=0,error='Metadata-only backup restored. Upload the media again.'");
            sql('DELETE FROM brand_api_tokens');sql('DELETE FROM brand_studio_sessions');sql("UPDATE brand_jobs SET status='failed',suite_ready=0,suite_settled=1,error='Restore interrupted this export. Retry it.' WHERE status IN ('queued','processing')");sql("UPDATE brand_studio_tasks SET status='failed',error='Restore interrupted this task. Retry it.' WHERE status IN ('queued','processing')");put_setting('suite_version',7);put_setting('product_version',8);sql('UPDATE suite_video_lifecycle SET purge_json=NULL');if(empty($dump['with_media']))sql('UPDATE suite_video_lifecycle SET expired_at=COALESCE(expired_at,UTC_TIMESTAMP())');
            if(empty($dump['with_media'])){sql("UPDATE brand_assets SET trashed_at=UTC_TIMESTAMP()");sql("UPDATE brand_jobs SET trashed_at=UTC_TIMESTAMP(),output_path=NULL,output_bytes=0");}
            backfill_retention_cutover();
            backfill_billing_invoice_plans();
            put_setting('release_85_schema',1);
            if(file_put_contents(ROOT.'/modules/brand/config/auth.key',$brandKey)===false)throw new RuntimeException('Cannot restore branding key.');
            if(file_put_contents(ROOT.'/config/app.key',$key)===false)throw new RuntimeException('Cannot restore encryption key.');db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{db()->exec('SET FOREIGN_KEY_CHECKS=1');}
        return ['restored'=>true,'sign_in_again'=>true];
    }catch(Throwable $e){foreach(array_reverse($undo)as [$dest,$previous]){if($previous)copy($previous,$dest);else @unlink($dest);}file_put_contents(ROOT.'/config/app.key',$oldKey);file_put_contents(ROOT.'/modules/brand/config/auth.key',$oldBrandKey);throw $e;}
    finally{@unlink($marker);remove_staging($staging);}
}
function remove_staging(string $directory):void{
    $base=realpath(ROOT.'/storage/tmp');$resolved=realpath($directory);if(!$resolved||!str_starts_with(strtolower($resolved),strtolower($base.DIRECTORY_SEPARATOR)))throw new RuntimeException('Unsafe temporary directory.');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($resolved,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($iterator as $entry){if($entry->isLink()||$entry->isFile())@unlink($entry->getPathname());else @rmdir($entry->getPathname());}@rmdir($resolved);
}
function approved_watch_path(string $path):string{
    $resolved=realpath($path);if(!$resolved||!is_dir($resolved))fail('Choose an existing folder on the server.');
    foreach(setting('watch_roots',[])as $root){$root=realpath($root);if($root&&(strtolower($root)===strtolower($resolved)||str_starts_with(strtolower($resolved),strtolower(rtrim($root,'/\\').DIRECTORY_SEPARATOR))))return $resolved;}
    fail('This folder is outside the administrator-approved import roots.');
}
function watch_scan():int{
    $count=0;$folders=sql('SELECT w.* FROM watched_folders w JOIN users u ON u.id=w.user_id WHERE w.active=1 AND u.active=1')->fetchAll();
    foreach($folders as $folder){try{
        $path=approved_watch_path($folder['path']);$preset=$folder['preset_id']?sql('SELECT * FROM presets WHERE id=? AND user_id=?',[$folder['preset_id'],$folder['user_id']])->fetch():null;
        foreach(new DirectoryIterator($path)as $entry){if(!$entry->isFile()||$entry->isLink()||!preg_match('/\.(png|jpg|jpeg|webp|mp4|mov|mkv|webm|avi)$/i',$entry->getFilename())||time()-$entry->getMTime()<15)continue;
            $fingerprint=hash('sha256',$entry->getPathname().'|'.$entry->getSize().'|'.$entry->getMTime());if(sql('SELECT id FROM watched_imports WHERE folder_id=? AND fingerprint=?',[$folder['id'],$fingerprint])->fetch())continue;
            $size=$entry->getSize();$plan=account_plan((int)$folder['user_id']);$used=(int)sql('SELECT COALESCE(SUM(m.source_bytes+m.output_bytes),0) FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$folder['user_id']])->fetchColumn();if($size>cfg('max_file_bytes')||$used+$size>$plan['storage_limit'])throw new RuntimeException('Storage or file limit reached.');
            $info=probe_media($entry->getPathname());$name=$folder['name'].' · '.date('d M Y');$batch=sql('SELECT b.id,(SELECT COUNT(*) FROM media WHERE batch_id=b.id) AS files FROM batches b WHERE user_id=? AND name=? ORDER BY id DESC LIMIT 1',[$folder['user_id'],$name])->fetch();
            if(!$batch||$batch['files']>=cfg('max_batch_files')){sql('INSERT INTO batches(user_id,name,mask_json,areas_json,options_json) VALUES(?,?,?,?,?)',[$folder['user_id'],$name,json_encode(sample_mask()),$preset['areas_json']??null,$preset['options_json']??null]);$bid=(int)db()->lastInsertId();}else $bid=(int)$batch['id'];
            $token=bin2hex(random_bytes(16));sql("INSERT INTO media(batch_id,name,token,expected_bytes,source_bytes,kind,mime,width,height,duration,status) VALUES(?,?,?,?,?,?,?,?,?,?,'ready')",[$bid,clean_name($entry->getFilename()),$token,$size,$size,$info['kind'],$info['mime'],$info['width'],$info['height'],$info['duration']]);$id=(int)db()->lastInsertId();$m=load_media($id);
            try{if(!copy($entry->getPathname(),media_path($m,'source')))throw new RuntimeException('Cannot copy watched file.');thumbnail($m);sql('INSERT INTO watched_imports(folder_id,fingerprint,media_id) VALUES(?,?,?)',[$folder['id'],$fingerprint,$id]);if($folder['auto_queue']){require_once __DIR__.'/workflows-v8.php';workflow_attach((int)$folder['user_id'],$id);queue_files((int)$folder['user_id'],$bid,[$id]);}$count++;audit('watch.imported',['folder'=>$folder['id'],'media'=>$id],(int)$folder['user_id']);}
            catch(Throwable $e){sql("UPDATE media SET status='failed',error=? WHERE id=?",[mb_substr($e->getMessage(),0,500),$id]);throw $e;}
            if($count>=10)break;
        }sql('UPDATE watched_folders SET last_scan=UTC_TIMESTAMP(),error=NULL WHERE id=?',[$folder['id']]);
    }catch(Throwable $e){sql('UPDATE watched_folders SET last_scan=UTC_TIMESTAMP(),error=? WHERE id=?',[mb_substr($e->getMessage(),0,500),$folder['id']]);}}
    return $count;
}
function account_mail(string $to,string $subject,string $body):void{
    require_once __DIR__.'/brand-settings.php';
    $name = brand_config(true)['name'];
    $subject = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name.' | '.$subject);
    $body .= "\n\n".$name." · By Revuteck";
    $mode=setting('mail_mode','disabled');
    if($mode==='log'){
        $entry='To: '.$to."\nSubject: ".$subject."\n\n".$body;
        if(file_put_contents(ROOT.'/storage/mail/'.bin2hex(random_bytes(12)).'.txt',$entry)!==strlen($entry))fail('Could not write the local email log.',502);
        return;
    }
    if($mode!=='smtp')fail('Email delivery is not configured. Ask an administrator for help.',503);
    $host=(string)setting('smtp_host');$port=(int)setting('smtp_port',587);$from=(string)setting('smtp_from');
    if(!preg_match('/^[a-zA-Z0-9.-]+$/',$host)||!filter_var($from,FILTER_VALIDATE_EMAIL)||!filter_var($to,FILTER_VALIDATE_EMAIL))fail('Check the SMTP configuration.');
    $subject=mb_encode_mimeheader($subject,'UTF-8','B',"\r\n",9);
    $message='From: '.$from."\r\nTo: ".$to."\r\nSubject: ".$subject."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n".$body;
    $message = preg_replace('/\r\n|\r|\n/', "\r\n", $message);
    $offset = 0;
    $length = strlen($message);
    $encryption=(string)setting('smtp_encryption',$port===465?'ssl':'tls');
    if(!in_array($encryption,['tls','ssl'],true))fail('Choose secure SMTP transport in the owner workspace.');
    $ch = curl_init(($encryption==='ssl' ? 'smtps://' : 'smtp://').$host.':'.$port);
    $options = [
        CURLOPT_UPLOAD=>true, CURLOPT_INFILESIZE=>$length,
        CURLOPT_READFUNCTION=>static function($ch,$stream,int $size) use ($message,&$offset): string {
            $chunk=substr($message,$offset,$size);
            $offset+=strlen($chunk);
            return $chunk;
        },
        CURLOPT_MAIL_FROM=>$from, CURLOPT_MAIL_RCPT=>[$to],
        CURLOPT_USERPWD=>(string)setting('smtp_user').':'.secret('smtp_password'),
        CURLOPT_TIMEOUT=>25, CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_RETURNTRANSFER=>true, CURLOPT_USE_SSL=>CURLUSESSL_ALL,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
    ];
    if(cfg('smtp_ca_file'))$options[CURLOPT_CAINFO]=cfg('smtp_ca_file');
    if(!curl_setopt_array($ch,$options))fail('Could not initialize secure email delivery.',502);
    $ok=curl_exec($ch);
    $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    if($ok===false || $offset!==$length || $status<200 || $status>=300){
        error_log('SMTP transfer failed (transport '.curl_errno($ch).', response '.$status.').');
        fail('Email was not accepted. Check your SMTP settings.',502);
    }
}
function send_account_link(int $uid,string $purpose):void{
    $u=sql('SELECT id,email FROM users WHERE id=?',[$uid])->fetch();if(!$u)return;
    $token=bin2hex(random_bytes(32));sql('INSERT INTO account_tokens(user_id,purpose,token_hash,expires_at) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR))',[$uid,$purpose,hash('sha256',$token)]);
    $url=rtrim((string)setting('public_url'),'/').'/app.php#'.$purpose.'/'.$token;
    account_mail($u['email'],$purpose==='verify'?'Verify your email address':'Reset your password',"Open this link within one hour:\n\n".$url."\n\nIf you did not request this, you can ignore this message.");
}
