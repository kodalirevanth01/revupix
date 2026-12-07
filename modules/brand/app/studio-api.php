<?php
declare(strict_types=1);
require_once __DIR__.'/r01-upload.php';
function studio_public_api(string $action,string $method):void {
    if($action!=='account.recover')return;if($method!=='POST')fail('Method not allowed.',405);$b=body();rate_check('recovery');$u=one('SELECT * FROM users WHERE email=? AND active=1',[strtolower(trim($b['email']??''))]);password_check((string)($b['new_password']??''));
    if(!$u||!recovery_consume((int)$u['id'],(string)($b['code']??'')))fail('Email or recovery code is incorrect.',403);
    query('UPDATE users SET password_hash=?,auth_version=auth_version+1,totp_secret=NULL,totp_last=-1 WHERE id=?',[password_hash($b['new_password'],PASSWORD_DEFAULT),$u['id']]);query('DELETE FROM studio_sessions WHERE user_id=?',[$u['id']]);audit('account.recovered','',(int)$u['id']);json_out(['ok'=>true]);
}
function studio_api(string $action,string $method,array $u):void {
    $uid=(int)$u['id'];
    $actions=['project.save','project.duplicate','project.revisions','project.restore','generator.create','export','batch.csv','caption.import','caption.transcribe','caption.apply','brand.save','brand.delete','job.delete','storage.state','storage.cleanup','upload.begin','upload.chunk','upload.finish','upload.status','upload.abort','review.invite','review.state','review.comment','review.decision','security.state','security.recovery','security.setup','security.enable','security.disable','security.revoke','security.admin-recovery','backup.create','backup.restore','task.delete'];
    if($action==='account.password'){
        if($method!=='POST')fail('Method not allowed.',405);$b=body();$a=require_password($uid,['password'=>$b['current']??'']);password_check((string)($b['password']??''));query('UPDATE users SET password_hash=?,auth_version=auth_version+1 WHERE id=?',[password_hash($b['password'],PASSWORD_DEFAULT),$uid]);query('DELETE FROM studio_sessions WHERE user_id=?',[$uid]);session_regenerate_id(true);session_register(one('SELECT id,auth_version FROM users WHERE id=?',[$uid]));audit('account.password_changed');json_out(['ok'=>true]);
    }
    if(!in_array($action,$actions,true))return;if($method!=='POST')fail('Method not allowed.',405);
    if($action==='upload.chunk'){if(session_status()===PHP_SESSION_ACTIVE)session_write_close();$bytes=file_get_contents('php://input',false,null,0,4194305);if($bytes===false)fail('Could not read upload chunk.',503);json_out(r01_upload_chunk(r01_upload_id($_GET['id']??null),$uid,(int)($_GET['offset']??-1),$bytes));}
    if($action==='backup.restore'){studio_restore_upload($uid);return;}
    $b=body();
    switch($action){
        case 'project.save':
            $a=own('assets',(int)($b['asset_id']??0),$uid);if($a['kind']==='logo')fail('Choose source media.');$layers=validate_layers($b['layers']??[],$uid);$p=!empty($b['id'])?own('projects',(int)$b['id'],$uid):null;
            $settings=studio_settings($b['settings']??($p?json_decode($p['settings']??'null',true):null),$a,$uid);$name=clean_name($b['name']??'Untitled project');
            db()->beginTransaction();try{if($p){$p=one('SELECT * FROM projects WHERE id=? AND user_id=? FOR UPDATE',[$p['id'],$uid]);if((int)$p['version']!==(int)($b['version']??0))fail('This project changed in another tab. Reopen it before saving.',409);studio_revision($p);query('UPDATE projects SET name=?,asset_id=?,layers=?,settings=?,version=version+1 WHERE id=?',[$name,$a['id'],json_encode($layers),json_encode($settings),$p['id']]);$id=(int)$p['id'];}else{query('INSERT INTO projects(user_id,asset_id,name,layers,settings) VALUES(?,?,?,?,?)',[$uid,$a['id'],$name,json_encode($layers),json_encode($settings)]);$id=(int)db()->lastInsertId();}db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
            $p=own('projects',$id,$uid);$p['layers']=json_decode($p['layers'],true);$p['settings']=json_decode($p['settings'],true);json_out(['project'=>$p]);
        case 'project.duplicate':
            $p=own('projects',(int)$b['id'],$uid);query('INSERT INTO projects(user_id,asset_id,name,layers,settings) VALUES(?,?,?,?,?)',[$uid,$p['asset_id'],mb_substr($p['name'],0,140).' copy',$p['layers'],$p['settings']]);json_out(['id'=>(int)db()->lastInsertId()]);
        case 'project.revisions':
            own('projects',(int)$b['id'],$uid);$rows=query('SELECT id,version,created_at FROM project_revisions WHERE project_id=? ORDER BY id DESC',[(int)$b['id']])->fetchAll();json_out(['revisions'=>$rows]);
        case 'project.restore':
            db()->beginTransaction();try{$p=one('SELECT * FROM projects WHERE id=? AND user_id=? FOR UPDATE',[(int)$b['id'],$uid])??fail('Project not found.',404);if((int)$p['version']!==(int)($b['version']??0))fail('Project changed; reopen it.',409);$r=one('SELECT snapshot FROM project_revisions WHERE id=? AND project_id=?',[(int)$b['revision_id'],$p['id']])??fail('Revision not found.',404);$s=json_decode($r['snapshot'],true);$a=own('assets',(int)$s['asset_id'],$uid);$layers=validate_layers($s['layers'],$uid);$settings=studio_settings($s['settings']??null,$a,$uid);studio_revision($p);query('UPDATE projects SET name=?,asset_id=?,layers=?,settings=?,version=version+1 WHERE id=?',[$s['name'],$a['id'],json_encode($layers),json_encode($settings),$p['id']]);db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}json_out(['ok'=>true]);
        case 'generator.create':json_out(['asset'=>generated_asset($b,$uid)]);
        case 'export':case 'batch.csv':json_out(studio_queue_export($b,$uid,$action==='batch.csv'));
        case 'caption.import':$a=own('assets',(int)$b['asset_id'],$uid);if($a['kind']!=='video')fail('Choose a video.');json_out(['cues'=>parse_srt((string)($b['srt']??''),(float)$a['duration'])]);
        case 'caption.transcribe':
            $a=own('assets',(int)$b['asset_id'],$uid);if($a['kind']!=='video'||!count((json_decode($a['metadata']??'{}',true)['audio']??[])))fail('Choose a video containing audio.');$lang=$b['language']??'';if(!preg_match('/^[a-z]{0,3}$/D',$lang))fail('Invalid language.');
            $model=$b['model']??'tiny';if(!in_array($model,['tiny','small'],true))fail('Choose a valid transcription quality.');if(!is_file(ROOT.'/tools/whisper-'.$model.'/model.bin'))fail('This local transcription model is not installed. Run bin/setup-transcription.ps1.',503);
            query("INSERT INTO studio_tasks(user_id,kind,input) VALUES(?,'transcribe',?)",[$uid,json_encode(['asset_id'=>$a['id'],'language'=>$lang,'model'=>$model])]);json_out(['id'=>(int)db()->lastInsertId()]);
        case 'caption.apply':
            $t=one("SELECT * FROM studio_tasks WHERE id=? AND user_id=? AND kind='transcribe' AND status='completed'",[(int)$b['task_id'],$uid])??fail('Completed transcription not found.',404);$input=json_decode($t['input'],true);$p=own('projects',(int)$b['project_id'],$uid);if((int)$p['asset_id']!==(int)$input['asset_id'])fail('This transcript belongs to another source.');json_out(json_decode($t['result'],true));
        case 'brand.save':
            $d=$b['definition']??[];$ids=array_values(array_unique(array_map('intval',$d['logo_ids']??[])));if(count($ids)>20)fail('Use up to 20 logos.');foreach($ids as $id)if(own('assets',$id,$uid)['kind']!=='logo')fail('Choose logo assets.');$font=$d['font']??'Segoe UI';if(!isset(studio_fonts()[$font]))fail('Invalid font.');
            $def=['logo_ids'=>$ids,'font'=>$font,'color'=>studio_color($d['color']??'#ffffff'),'layers'=>validate_layers($d['layers']??[],$uid)];foreach(['intro_id','outro_id'] as $k){$def[$k]=(int)($d[$k]??0);if($def[$k]){$a=own('assets',$def[$k],$uid);if($a['kind']!=='video'||$a['duration']>60)fail('Brand clips must be videos up to 60 seconds.');}}
            $name=clean_name($b['name']??'',100);if(!empty($b['id'])){query('UPDATE brand_kits SET name=?,definition=? WHERE id=? AND user_id=?',[$name,json_encode($def),(int)$b['id'],$uid]);}else query('INSERT INTO brand_kits(user_id,name,definition) VALUES(?,?,?)',[$uid,$name,json_encode($def)]);json_out(['ok'=>true]);
        case 'brand.delete':query('DELETE FROM brand_kits WHERE id=? AND user_id=?',[(int)$b['id'],$uid]);json_out(['ok'=>true]);
        case 'job.delete':json_out(premium_trash('jobs',$b['ids']??[],$uid));
        case 'storage.state':json_out(studio_storage_state($uid));
        case 'storage.cleanup':
            $rows=query('SELECT * FROM upload_sessions WHERE user_id=? AND asset_id IS NULL AND updated_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)',[$uid])->fetchAll();$bytes=0;
            foreach($rows as $r){$lock=hash('sha256','upload'.$r['id']);if((int)query('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)continue;try{$fresh=one('SELECT * FROM upload_sessions WHERE id=? AND updated_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)',[$r['id']]);if(!$fresh)continue;$path=storage('tmp/upload-'.$r['id'].'.part');if(is_file($path)){$size=filesize($path);if(!unlink($path))throw new RuntimeException('Could not delete partial upload.');$bytes+=$size;}query('DELETE FROM upload_sessions WHERE id=?',[$r['id']]);}finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}}
            audit('storage.cleaned',(string)$bytes);json_out(['freed_bytes'=>$bytes]);
        case 'upload.begin':if(session_status()===PHP_SESSION_ACTIVE)session_write_close();json_out(r01_upload_begin($b,$uid));
        case 'upload.status':if(session_status()===PHP_SESSION_ACTIVE)session_write_close();json_out(r01_upload_status(r01_upload_id($b['id']??null),$uid));
        case 'upload.finish':if(session_status()===PHP_SESSION_ACTIVE)session_write_close();json_out(['asset'=>r01_upload_finish(r01_upload_id($b['id']??null),$uid)]);
        case 'upload.abort':
            $r=r01_upload_row(r01_upload_id($b['id']??null),$uid);if($r['asset_id'])fail('This upload has already been saved. Delete the media from the library instead.',409);$lock=hash('sha256','upload'.$r['id']);if((int)query('SELECT GET_LOCK(?,2)',[$lock])->fetchColumn()!==1)fail('Upload is busy.',409);try{$r=r01_upload_row($r['id'],$uid);if($r['asset_id'])fail('This upload has already been saved.',409);$path=storage('tmp/upload-'.$r['id'].'.part');if(is_file($path)&&!unlink($path))fail('Could not remove upload.',500);query('DELETE FROM upload_sessions WHERE id=?',[$r['id']]);}finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}json_out(['ok'=>true]);
        case 'review.invite':
            $j=own('jobs',(int)$b['job_id'],$uid);if($j['status']!=='completed')fail('Choose a completed export.');$r=unified_brand_member((string)($b['email']??''))??fail('Ask the reviewer to create an account in Watermark Studio first.');if((int)$r['id']===$uid)fail('Choose another studio account.');query('INSERT INTO reviews(job_id,owner_id,reviewer_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE status=\'pending\'',[$j['id'],$uid,$r['id']]);audit('review.assigned',(string)$j['id']);json_out(['ok'=>true]);
        case 'review.state':
            $r=studio_review((int)$b['id'],$uid);unset($r['output_path']);$r['comments']=query('SELECT c.*,u.name FROM review_comments c JOIN users u ON u.id=c.user_id WHERE c.review_id=? ORDER BY c.id',[$r['id']])->fetchAll();json_out(['review'=>$r]);
        case 'review.comment':
            $r=studio_review((int)$b['id'],$uid);$meta=json_decode($r['output_metadata']??'null',true);$at=numeric_value($b['at_seconds']??0,0,max(0,(float)($meta['duration']??0)),'comment timestamp');query('INSERT INTO review_comments(review_id,user_id,at_seconds,body) VALUES(?,?,?,?)',[$r['id'],$uid,$at,clean_name($b['text']??'',2000)]);json_out(['ok'=>true]);
        case 'review.decision':
            $r=studio_review((int)$b['id'],$uid);if((int)$r['reviewer_id']!==$uid)fail('Only the assigned reviewer can decide.',403);$status=$b['status']??'';if(!in_array($status,['approved','changes_requested'],true))fail('Choose a review decision.');query('UPDATE reviews SET status=? WHERE id=?',[$status,$r['id']]);audit('review.'.$status,(string)$r['id']);json_out(['ok'=>true]);
        case 'security.state':
            $a=one('SELECT totp_secret,recovery_codes FROM users WHERE id=?',[$uid]);$sessions=query('SELECT token,label,ip,created_at,last_at FROM studio_sessions WHERE user_id=? ORDER BY last_at DESC',[$uid])->fetchAll();foreach($sessions as &$s)$s['current']=hash_equals($s['token'],hash('sha256',session_id()));json_out(['enabled'=>!empty($a['totp_secret']),'recovery_remaining'=>count(json_decode($a['recovery_codes']??'[]',true)),'sessions'=>$sessions]);
        case 'security.recovery':
            $a=require_password($uid,$b);if(!auth_factor($a,(string)($b['code']??'')))fail('Enter an authenticator or recovery code.',403);$codes=[];for($i=0;$i<10;$i++)$codes[]=strtoupper(bin2hex(random_bytes(8)));query('UPDATE users SET recovery_codes=? WHERE id=?',[json_encode(array_map(fn($c)=>hash('sha256',$c),$codes)),$uid]);json_out(['codes'=>$codes]);
        case 'security.setup':
            $a=require_password($uid,$b);if($a['totp_secret'])fail('Two-factor authentication is already enabled.');$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$secret='';for($i=0;$i<32;$i++)$secret.=$alphabet[random_int(0,31)];$_SESSION['totp_pending']=['secret'=>$secret,'expires'=>time()+600];json_out(['secret'=>$secret,'uri'=>'otpauth://totp/WatermarkStudio:'.rawurlencode($u['email']).'?secret='.$secret.'&issuer=WatermarkStudio&digits=6&period=30']);
        case 'security.enable':
            $p=$_SESSION['totp_pending']??null;if(!$p||$p['expires']<time())fail('Start authenticator setup again.');$step=(int)floor(time()/30);$match=false;for($i=$step-1;$i<=$step+1;$i++)if(hash_equals(totp_code($p['secret'],$i),(string)($b['code']??'')))$match=$i;if($match===false)fail('Authenticator code is incorrect.');query('UPDATE users SET totp_secret=?,totp_last=? WHERE id=?',[secret_encrypt($p['secret']),$match,$uid]);unset($_SESSION['totp_pending']);audit('account.2fa_enabled');json_out(['ok'=>true]);
        case 'security.disable':
            $a=require_password($uid,$b);if(!auth_factor($a,(string)($b['code']??'')))fail('Enter an authenticator or recovery code.',403);query('UPDATE users SET totp_secret=NULL,totp_last=-1 WHERE id=?',[$uid]);json_out(['ok'=>true]);
        case 'security.revoke':
            query('DELETE FROM studio_sessions WHERE token=? AND user_id=?',[(string)($b['token']??''),$uid]);json_out(['ok'=>true]);
        case 'security.admin-recovery':
            require_admin();$a=require_password($uid,$b);if(!auth_factor($a,(string)($b['code']??'')))fail('Enter an authenticator or recovery code.',403);$target=one('SELECT id FROM users WHERE id=? AND active=1',[(int)($b['user_id']??0)])??fail('Account not found.',404);$code=strtoupper(bin2hex(random_bytes(16)));query('UPDATE users SET recovery_codes=? WHERE id=?',[json_encode([hash('sha256',$code)]),$target['id']]);audit('admin.recovery_issued',(string)$target['id']);json_out(['code'=>$code]);
        case 'backup.create':query("INSERT INTO studio_tasks(user_id,kind,input) VALUES(?,'backup',?)",[$uid,json_encode(['include_media'=>(bool)($b['include_media']??true),'restore_limit_bytes'=>min(512,upload_limit_mb())*1048576])]);json_out(['id'=>(int)db()->lastInsertId()]);
        case 'task.delete':
            $t=one('SELECT * FROM studio_tasks WHERE id=? AND user_id=?',[(int)$b['id'],$uid])??fail('Task not found.',404);if(in_array($t['status'],['processing','queued'],true))fail('Wait for this task to finish.',409);$r=json_decode($t['result']??'null',true);if(!empty($r['path'])){$p=storage($r['path']);if(is_file($p)&&!unlink($p))fail('Could not delete backup.',500);}query('DELETE FROM studio_tasks WHERE id=?',[$t['id']]);json_out(['ok'=>true]);
    }
}
function studio_delete_jobs(mixed $ids,int $uid):array {
    if(!is_array($ids)||count($ids)<1||count($ids)>500)fail('Select 1–500 finished exports.');$ids=array_values(array_unique(array_map('intval',$ids)));$freed=0;
    db()->beginTransaction();try{$rows=[];foreach($ids as $id){$r=one('SELECT * FROM jobs WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid])??fail('Export not found.',404);if(!in_array($r['status'],['completed','failed','cancelled'],true))fail('Active exports cannot be deleted. Cancel them and wait first.',409);$rows[]=$r;}
    foreach($rows as $r){foreach(array_filter([$r['output_path'],'logs/job-'.$r['id'].'.log']) as $relative){$p=storage($relative);if(is_file($p)){$bytes=filesize($p);if(!unlink($p))throw new RuntimeException('Could not delete a file. Close any player using it and retry.');$freed+=$bytes;}}query('DELETE FROM jobs WHERE id=?',[$r['id']]);}db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}audit('exports.deleted',count($ids).' files, '.$freed.' bytes');return ['deleted'=>count($ids),'freed_bytes'=>$freed];
}
function studio_storage_state(int $uid):array {
    $assets=query('SELECT id,name,kind,path,thumb,render_path,bytes FROM assets WHERE user_id=? AND trashed_at IS NULL',[$uid])->fetchAll();$assetBytes=0;foreach($assets as &$a){$a['disk_bytes']=0;foreach(array_unique(array_filter([$a['path'],$a['thumb'],$a['render_path']])) as $p)if(is_file(storage($p)))$a['disk_bytes']+=filesize(storage($p));$assetBytes+=$a['disk_bytes'];unset($a['path'],$a['thumb'],$a['render_path']);}unset($a);
    $jobs=query('SELECT id,name,status,output_bytes,created_at FROM jobs WHERE user_id=? AND trashed_at IS NULL ORDER BY id DESC',[$uid])->fetchAll();$partial=query('SELECT id,name,received,total_bytes,updated_at FROM upload_sessions WHERE user_id=? AND asset_id IS NULL',[$uid])->fetchAll();$backups=query("SELECT id,result,created_at FROM studio_tasks WHERE user_id=? AND kind='backup' AND status='completed'",[$uid])->fetchAll();$backupBytes=0;foreach($backups as &$t){$r=json_decode($t['result'],true);$t['bytes']=$r['bytes']??0;$backupBytes+=$t['bytes'];unset($t['result']);}unset($t);
    return ['assets'=>$assets,'jobs'=>$jobs,'uploads'=>$partial,'backups'=>$backups,'asset_bytes'=>$assetBytes,'export_bytes'=>array_sum(array_column($jobs,'output_bytes')),'partial_bytes'=>array_sum(array_column($partial,'received')),'backup_bytes'=>$backupBytes,'disk_free'=>disk_free_space(ROOT.'/storage'),'max_resumable_mb'=>(int)cfg('max_resumable_mb',4096)];
}

