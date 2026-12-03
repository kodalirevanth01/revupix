<?php
declare(strict_types=1);require_once __DIR__.'/operations.php';require_once __DIR__.'/security.php';
function notify_user(int $uid,string $key,string $kind,string $title,string $body,string $link='#home'):void{
 if(!preg_match('/^#(?:home|brand|notifications|support|billing|account|downloads|team|privacy|batch\/\d+)$/',$link))$link='#home';
 $u=sql('SELECT notify_email,email_verified_at FROM users WHERE id=?',[$uid])->fetch();if(!$u)return;
 sql('INSERT IGNORE INTO notifications(user_id,event_key,kind,title,body,link,email_state) VALUES(?,?,?,?,?,?,?)',[$uid,$key,$kind,mb_substr($title,0,160),mb_substr($body,0,4000),$link,$u['notify_email']&&$u['email_verified_at']?'pending':'off']);
}
function notify_finished_batches():int{
 $n=0;$batches=sql("SELECT b.* FROM batches b WHERE b.run_version>0 AND (b.upload_open_until IS NULL OR b.upload_open_until<UTC_TIMESTAMP()) AND EXISTS(SELECT 1 FROM media m JOIN jobs j ON j.media_id=m.id WHERE m.batch_id=b.id AND j.type='render') AND NOT EXISTS(SELECT 1 FROM media m WHERE m.batch_id=b.id AND m.status IN ('uploading','queued','processing')) AND NOT EXISTS(SELECT 1 FROM media m JOIN jobs j ON j.media_id=m.id WHERE m.batch_id=b.id AND j.status IN ('queued','running')) AND NOT EXISTS(SELECT 1 FROM notifications n WHERE n.user_id=b.user_id AND n.event_key=CONCAT('batch:',b.id,':',b.run_version)) ORDER BY b.id DESC LIMIT 50")->fetchAll();
 foreach($batches as $b){$counts=sql("SELECT SUM(status='done') AS done,SUM(status='failed') AS failed,SUM(status='canceled') AS canceled FROM media WHERE batch_id=?",[$b['id']])->fetch();$text=(int)$counts['done'].' files ready';if($counts['failed'])$text.=', '.(int)$counts['failed'].' failed';if($counts['canceled'])$text.=', '.(int)$counts['canceled'].' canceled';notify_user((int)$b['user_id'],'batch:'.$b['id'].':'.$b['run_version'],'batch',$counts['failed']?'Batch finished with issues':'Your batch is ready',$b['name'].': '.$text.'. Open the studio to view results.','#batch/'.$b['id']);$n++;}return $n;
}
function deliver_notifications():int{
 if(!in_array(setting('mail_mode'),['smtp','log'],true))return 0;$sent=0;
 foreach(sql("SELECT n.*,u.email,u.notify_email,u.email_verified_at,u.active FROM notifications n JOIN users u ON u.id=n.user_id WHERE n.email_state='pending' AND (n.email_next_at IS NULL OR n.email_next_at<=UTC_TIMESTAMP()) ORDER BY n.id LIMIT 5")->fetchAll()as $n){
  $claimed=sql("UPDATE notifications SET email_next_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 5 MINUTE) WHERE id=? AND email_state='pending' AND (email_next_at IS NULL OR email_next_at<=UTC_TIMESTAMP())",[$n['id']])->rowCount();
  if(!$claimed)continue;
  if(!$n['notify_email']||!$n['email_verified_at']||!$n['active']){sql("UPDATE notifications SET email_state='off' WHERE id=?",[$n['id']]);continue;}
  try{account_mail($n['email'],$n['title'],$n['body']."\n\n".rtrim((string)setting('public_url'),'/').'/app.php'.$n['link']."\n\nManage email notifications in Account.");sql("UPDATE notifications SET email_state='sent',email_attempts=email_attempts+1 WHERE id=?",[$n['id']]);$sent++;}catch(Throwable $e){$attempt=(int)$n['email_attempts']+1;sql('UPDATE notifications SET email_state=?,email_attempts=?,email_next_at=? WHERE id=?',[$attempt>=5?'failed':'pending',$attempt,gmdate('Y-m-d H:i:s',time()+min(3600,60*(2**$attempt))),$n['id']]);error_log('Notification email delivery failed for notification '.$n['id']);}
 }return $sent;
}
function notification_state(int $uid):array{return ['engines'=>runtime_health(),'unread'=>(int)sql('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[$uid])->fetchColumn(),'items'=>sql('SELECT id,kind,title,body,link,read_at,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50',[$uid])->fetchAll()];}
function queue_state(int $uid):array{
 $queue=sql("SELECT j.id,j.user_id,j.media_id,j.type,j.status,j.attempts,j.max_attempts,j.available_at,j.retry_reason,m.name,m.batch_id FROM jobs j JOIN users u ON u.id=j.user_id LEFT JOIN media m ON m.id=j.media_id WHERE j.status IN ('queued','running') AND u.active=1 ORDER BY (j.status='running') DESC,(j.available_at IS NULL OR j.available_at<=UTC_TIMESTAMP()) DESC,j.priority DESC,j.id")->fetchAll();$position=0;$mine=[];
 foreach($queue as $q){$delayed=$q['available_at']&&strtotime($q['available_at'].' UTC')>time();if($q['status']==='queued'&&!$delayed)$position++;if((int)$q['user_id']!==$uid)continue;unset($q['user_id']);$q['position']=$q['status']==='running'?0:($delayed?null:$position);$mine[]=$q;}
 $free=@disk_free_space(ROOT.'/storage');$paused=(bool)setting('queue_paused');return ['jobs'=>$mine,'waiting'=>count(array_filter($queue,fn($j)=>$j['status']==='queued')),'running'=>count(array_filter($queue,fn($j)=>$j['status']==='running')),'paused'=>$paused,'reason'=>$paused?'Processing is paused by the administrator.':($free!==false&&$free<(int)setting('minimum_free_gb',1)*1073741824?'Processing is waiting for server storage space.':''),'worker'=>worker_online()];
}
function retry_job(array $job,Throwable $e):bool{
 $attempt=(int)$job['attempts']+1;$limit=min((int)$job['max_attempts'],max(1,(int)setting('job_retry_limit',2)));
 if($attempt>=$limit||!in_array($job['type'],['render','preview','detect','track','health'],true)||($e instanceof AppError&&$e->getCode()===499))return false;
 $temporary=($e instanceof AppError&&in_array($e->getCode(),[502,503,504],true))||preg_match('/temporar|resource busy|sharing violation|permission denied|cannot allocate memory|timed out|timeout|deadlock|lock wait/i',$e->getMessage());if(!$temporary)return false;
 $delay=max(5,(int)setting('job_retry_delay',30))*(2**max(0,$attempt-1));sql("UPDATE jobs SET status='queued',available_at=?,retry_reason=?,error=NULL,progress=0 WHERE id=?",[gmdate('Y-m-d H:i:s',time()+min(3600,$delay)),'Temporary processing failure; retry '.$attempt.' scheduled.',$job['id']]);
 if($job['type']==='render')sql("UPDATE media SET status='queued',progress=0,error=NULL,processing_json=NULL WHERE id=?",[$job['media_id']]);audit('job.retry_scheduled',['job'=>$job['id'],'attempt'=>$attempt],(int)$job['user_id']);return true;
}
function bounded_delete(string $path,string $directory):bool{$base=realpath($directory);$resolved=realpath($path);if(!$base||!$resolved||is_link($path)||!str_starts_with(strtolower($resolved),strtolower($base.DIRECTORY_SEPARATOR)))return false;return is_file($resolved)&&@unlink($resolved);}
function cleanup_abandoned():array{
 $out=['uploads'=>0,'unfinished'=>0,'temporary'=>0,'backups'=>0];$hours=max(1,(int)setting('abandoned_upload_hours',72));$days=max(0,(int)setting('unfinished_media_days',14));
 $rows=sql("SELECT m.*,b.user_id FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.expired_at IS NULL AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.processing_json,'$.stage')),'')<>'waiting_allowance' AND ((m.status='uploading' AND COALESCE(m.upload_touched_at,m.updated_at)<DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? HOUR)) OR (? > 0 AND m.status IN ('ready','failed','canceled') AND m.updated_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? DAY))) ORDER BY m.id LIMIT 100",[$hours,$days,$days])->fetchAll();
 foreach($rows as $m){db()->beginTransaction();$fresh=sql('SELECT * FROM media WHERE id=? FOR UPDATE',[$m['id']])->fetch();$cutoff=time()-($fresh['status']==='uploading'?$hours*3600:$days*86400);if(!$fresh||(json_decode($fresh['processing_json']??'null',true)['stage']??'')==='waiting_allowance'||!in_array($fresh['status'],['uploading','ready','failed','canceled'],true)||strtotime(($fresh['status']==='uploading'?($fresh['upload_touched_at']??$fresh['updated_at']):$fresh['updated_at']).' UTC')>$cutoff||(int)sql("SELECT COUNT(*) FROM jobs WHERE media_id=? AND status IN ('queued','running')",[$m['id']])->fetchColumn()){db()->rollBack();continue;}$lock=fopen(media_path($m,'lock'),'c');if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);db()->rollBack();continue;}
  try{$ok=true;foreach(['source','partial','output','preview','thumb','clean_thumb','live']as $type){$path=media_path($m,$type);if(is_file($path)&&!bounded_delete($path,ROOT.'/storage'))$ok=false;}if(!$ok){db()->rollBack();continue;}sql("UPDATE media SET status='expired',source_bytes=0,output_bytes=0,expired_at=UTC_TIMESTAMP(),preview_at=NULL,clean_thumb_at=NULL,error='Removed after inactivity under the storage cleanup policy.' WHERE id=?",[$m['id']]);db()->commit();$out[$m['status']==='uploading'?'uploads':'unfinished']++;audit('storage.abandoned_removed',['media'=>$m['id']],(int)$m['user_id']);}finally{if(db()->inTransaction())db()->rollBack();flock($lock,LOCK_UN);fclose($lock);}
 }
 $active=array_flip(sql("SELECT DISTINCT m.token FROM media m LEFT JOIN jobs j ON j.media_id=m.id WHERE m.status IN ('uploading','queued','processing') OR j.status IN ('queued','running')")->fetchAll(PDO::FETCH_COLUMN));$cutoff=time()-max(1,(int)setting('temporary_file_hours',48))*3600;
 $protected=(int)sql("SELECT COUNT(*) FROM jobs WHERE status IN ('queued','running') AND type IN ('backup','restore')")->fetchColumn();
 if(!$protected)foreach(['tmp','tracking']as $dir){$seen=0;foreach(new DirectoryIterator(ROOT.'/storage/'.$dir)as $file){if($seen++>500)break;if(!$file->isFile()||$file->isLink()||$file->getMTime()>$cutoff||!preg_match('/^([a-f0-9]{32})\.(?:auto|analysis|analysis-config|analysis-progress|health|quality|render|progress|prepare|repaired|normalized|writing|live|candidate|manifest|database)[.a-z0-9-]*$/',$file->getFilename(),$match)||isset($active[$match[1]]))continue;if(bounded_delete($file->getPathname(),ROOT.'/storage/'.$dir))$out['temporary']++;}}
 if(!$protected&&!(int)sql("SELECT COUNT(*) FROM jobs WHERE status='running'")->fetchColumn()){foreach(new DirectoryIterator(ROOT.'/storage/tmp')as $f)if($f->isFile()&&!$f->isLink()&&$f->getMTime()<$cutoff&&preg_match('/^[a-f0-9]{24}\.(out|err)$/',$f->getFilename()))if(bounded_delete($f->getPathname(),ROOT.'/storage/tmp'))$out['temporary']++;}
 if(!$protected){$keep=max(1,(int)setting('backup_keep',5));$age=max(1,(int)setting('backup_days',30));$all=sql('SELECT * FROM backups ORDER BY id DESC')->fetchAll();foreach($all as $i=>$b){if($b['pinned']||$i<$keep||strtotime($b['created_at'].' UTC')>time()-$age*86400)continue;$path=ROOT.'/storage/backups/'.$b['token'].'.zip';if(!is_file($path)||bounded_delete($path,ROOT.'/storage/backups')){sql('DELETE FROM backups WHERE id=?',[$b['id']]);$out['backups']++;}}}
 if(array_sum($out))audit('storage.cleanup',$out);put_setting('last_cleanup',['at'=>gmdate('Y-m-d H:i:s'),'removed'=>$out]);return $out;
}
/** Count app files only, with missing folders represented as an actionable setup issue. */
function operations_storage(string $directory): array {
    $result = ['bytes' => 0, 'files' => 0, 'available' => is_dir($directory) && is_readable($directory)];
    if (!$result['available']) return $result;
    try {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && !$file->isLink()) {
                $result['bytes'] += $file->getSize();
                $result['files']++;
            }
        }
    } catch (UnexpectedValueException $error) { $result['available'] = false; }
    return $result;
}
function operations_snapshot():array {
    $health = runtime_health();
    $status = sql('SELECT status,COUNT(*) AS total FROM jobs GROUP BY status')->fetchAll();
    $timing = sql("SELECT COUNT(*) AS completed,AVG(TIMESTAMPDIFF(SECOND,started_at,completed_at)) AS average_seconds,MAX(TIMESTAMPDIFF(SECOND,started_at,completed_at)) AS slowest_seconds FROM jobs WHERE type='render' AND status='done' AND completed_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)")->fetch();
    $disk = [];
    foreach (['uploads','outputs','thumbs','previews','tracking','tmp','backups','logs'] as $dir) $disk[$dir] = operations_storage(ROOT.'/storage/'.$dir);
    foreach (['uploads','exports','tmp'] as $dir) $disk['brand/'.$dir] = operations_storage(ROOT.'/modules/brand/storage/'.$dir);
    $brand = $health['branding'] + [
        'queued' => (int) sql("SELECT COUNT(*) FROM brand_jobs WHERE status='queued'")->fetchColumn(),
        'processing' => (int) sql("SELECT COUNT(*) FROM brand_jobs WHERE status='processing'")->fetchColumn(),
        'completed_today' => (int) sql("SELECT COUNT(*) FROM brand_jobs WHERE status='completed' AND finished_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)")->fetchColumn(),
    ];
    $keys = ['abandoned_upload_hours','unfinished_media_days','temporary_file_hours','backup_keep','backup_days','minimum_free_gb','worker_threads','job_retry_limit','job_retry_delay','queue_paused','quality_checks','quality_retry','refund_revoke_full'];
    $diskFree = @disk_free_space(ROOT.'/storage');
    $diskTotal = @disk_total_space(ROOT.'/storage');
    return [
        'customers' => processing_customer_metrics(), 'engines' => $health, 'runtime' => runtime_requirements(),
        'brand' => $brand, 'worker' => $health['cleanup']['online'], 'queue' => queue_state(0), 'statuses' => $status, 'timing' => $timing,
        'disk' => $disk, 'disk_free' => $diskFree === false ? null : $diskFree, 'disk_total' => $diskTotal === false ? null : $diskTotal,
        'recent_failures' => sql("SELECT j.id,j.type,j.error,j.attempts,j.completed_at,u.name,m.name AS filename FROM jobs j JOIN users u ON u.id=j.user_id LEFT JOIN media m ON m.id=j.media_id WHERE j.status='failed' ORDER BY j.id DESC LIMIT 20")->fetchAll(),
        'support_open' => (int) sql("SELECT COUNT(*) FROM support_tickets WHERE status<>'closed'")->fetchColumn(),
        'email_failed' => (int) sql("SELECT COUNT(*) FROM notifications WHERE email_state='failed'")->fetchColumn(),
        'last_cleanup' => setting('last_cleanup',null), 'checked_at' => gmdate('Y-m-d H:i:s'),
        'policies' => array_combine($keys,array_map(fn($key)=>setting($key),$keys)),
    ];
}
function support_ticket(int $id,int $uid,bool $staff=false):array{$t=sql('SELECT t.*,u.name AS customer FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?'.($staff?'':' AND t.user_id=?'),$staff?[$id]:[$id,$uid])->fetch();if(!$t)fail('Support request not found.',404);$t['diagnostics']=json_decode($t['diagnostics_json']??'null',true);unset($t['diagnostics_json']);$t['messages']=sql('SELECT id,is_staff,body,created_at FROM support_messages WHERE ticket_id=? ORDER BY id',[$id])->fetchAll();return $t;}
function create_ticket(int $uid,array $d):int{
 if((int)sql('SELECT COUNT(*) FROM support_tickets WHERE user_id=? AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 HOUR)',[$uid])->fetchColumn()>=5)fail('You can create up to five support requests per hour.',429);
 $subject=clean_name((string)($d['subject']??''),160);$body=trim((string)($d['body']??''));$category=(string)($d['category']??'other');if(!$subject||mb_strlen($body)<10||mb_strlen($body)>5000||!in_array($category,['watermark','quality','processing','billing','account','other'],true))fail('Add a subject, category and a description between 10 and 5,000 characters.');$mid=(int)($d['media_id']??0);$diag=null;if($mid){$m=own_media($mid,$uid);$diag=['file'=>$m['name'],'kind'=>$m['kind'],'width'=>$m['width'],'height'=>$m['height'],'duration'=>$m['duration'],'status'=>$m['status'],'error'=>$m['error'],'quality'=>json_decode($m['quality_json']??'null',true),'automatic'=>json_decode($m['automation_json']??'null',true)];}
 db()->beginTransaction();try{sql('INSERT INTO support_tickets(user_id,media_id,subject,category,diagnostics_json) VALUES(?,?,?,?,?)',[$uid,$mid?:null,$subject,$category,$diag?json_encode($diag):null]);$id=(int)db()->lastInsertId();sql('INSERT INTO support_messages(ticket_id,author_id,body) VALUES(?,?,?)',[$id,$uid,$body]);db()->commit();audit('support.created',['ticket'=>$id],$uid);return $id;}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
