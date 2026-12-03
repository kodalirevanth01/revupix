<?php
declare(strict_types=1);
require __DIR__.'/../app/automatic.php';
require_once __DIR__.'/../app/upload-finalize.php';
if (function_exists('set_time_limit')) { set_time_limit(180); }
try {
    require_once __DIR__.'/../app/security.php';
    require_once __DIR__.'/../app/initial-owner.php';
    $action=$_GET['action']??'state'; $post=$_SERVER['REQUEST_METHOD']==='POST';
    if ($post) check_csrf();
    elseif (!in_array($action,['state','batch','users','upload.offset'],true)) fail('POST required.',405);
    if ($action==='state') {
        $u=user(false); $data=['mfa_required'=>!$u&&!empty($_SESSION['mfa_challenge'])&&$_SESSION['mfa_challenge']['until']>time(),'user'=>$u,'csrf'=>csrf()] + initial_owner_state();
        if ($u && !empty($u['password_change_required'])) json_response($data+['password_change_required'=>true]);
        if ($u) {
            $data['batches']=sql("SELECT b.*,COUNT(m.id) AS total,SUM(m.status='done') AS completed,SUM(m.status IN ('queued','processing')) AS pending FROM batches b LEFT JOIN media m ON m.batch_id=b.id WHERE b.user_id=? GROUP BY b.id ORDER BY b.id DESC",[$u['id']])->fetchAll();
            foreach($data['batches'] as &$b){$b['mask']=json_decode($b['mask_json'],true);unset($b['mask_json']);} unset($b);
            $data['worker']=worker_online();
            $data['limits']=['file'=>cfg('max_file_bytes'),'batch'=>cfg('max_batch_files'),'storage'=>cfg('max_user_bytes')];
            $data['storage']=(int)sql('SELECT COALESCE(SUM(m.expected_bytes+m.output_bytes),0) FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$u['id']])->fetchColumn();
        }
        json_response($data);
    }
    if ($action==='setup') {
        $id=create_initial_owner(input());
        login_as(sql('SELECT * FROM users WHERE id=?',[$id])->fetch());
        json_response(['ok'=>true,'csrf'=>csrf()]);
    }
    if($action==='login.mfa')json_response(finish_sign_in(input()));
    if($action==='login.cancel'){unset($_SESSION['mfa_challenge']);json_response(['ok'=>true]);}
    if ($action==='login') {
        $d=input();$fingerprint=hash('sha256',$_SERVER['REMOTE_ADDR']??'local');
        sql('DELETE FROM login_attempts WHERE expires_at<NOW()');
        $failures=(int)sql('SELECT failures FROM login_attempts WHERE fingerprint=?',[$fingerprint])->fetchColumn();
        if ($failures>=10) fail('Too many sign-in attempts. Try again in 10 minutes.',429);
        $u=sql('SELECT * FROM users WHERE email=?',[strtolower(trim((string)($d['email']??'')))])->fetch();
        $hash=$u['password']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!password_verify((string)($d['password']??''),$hash)||!$u||!$u['active']) {
            sql('INSERT INTO login_attempts(fingerprint,failures,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 10 MINUTE)) ON DUPLICATE KEY UPDATE failures=failures+1',[$fingerprint]);
            fail('Email or password is incorrect, or the account is disabled.',401);
        }
        sql('DELETE FROM login_attempts WHERE fingerprint=?',[$fingerprint]); json_response(begin_sign_in($u));
    }
    $u=user();$uid=(int)$u['id'];if($post){request_customer_lock($uid);user();}
    if ($action==='logout') {$_SESSION=[];session_regenerate_id(true);json_response(['ok'=>true,'csrf'=>csrf()]);}
    if ($action==='users') {admin();json_response(['users'=>sql('SELECT id,name,email,role,active,created_at FROM users ORDER BY id')->fetchAll()]);}
    if ($action==='user.create') {
        owner_only();$d=input();require_password($d);if(!saas_schema_ready())fail('Apply the SaaS database update first.',409);$fields=user_fields($d);$fields[]=($d['role']??'user')==='admin'?'admin':'user';
        sql('INSERT INTO users(name,email,password,role,force_password_change,provisioned_by) VALUES(?,?,?,?,1,?)',[...$fields,$uid]);json_response(['ok'=>true]);
    }
    if ($action==='user.toggle') {
        owner_only();$d=input();require_password($d);$id=(int)($d['id']??0);
        if ($id===$uid) fail('You cannot disable your own account.');
        sql('UPDATE users SET active=1-active,session_version=session_version+1 WHERE id=?',[$id]);json_response(['ok'=>true]);
    }
    if ($action==='password') {
        $d=input();
        if(saas_password_change_required($uid)){
            require_password($d+['confirm_password'=>(string)($d['current']??'')]);
            $result=saas_forced_password_change($uid,$d+['current_password'=>(string)($d['current']??'')]);
            $_SESSION=[];session_regenerate_id(true);json_response($result+['csrf'=>csrf()]);
        }
$stored=sql('SELECT password FROM users WHERE id=?',[$uid])->fetchColumn();
        if (!password_verify((string)($d['current']??''),$stored)) fail('Current password is incorrect.');
        mfa_stepup($d,$uid);$pass=(string)($d['password']??'');if(strlen($pass)<12||strlen($pass)>72)fail('Use a password between 12 and 72 characters.');
        sql('UPDATE users SET password=?,session_version=session_version+1 WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),$uid]);
        sql("DELETE FROM account_tokens WHERE user_id=? AND purpose='reset'",[$uid]);
        sql('UPDATE brand_users b JOIN suite_accounts a ON a.brand_user_id=b.id JOIN users u ON u.id=a.user_id SET b.password_hash=u.password,b.auth_version=b.auth_version+1 WHERE u.id=?',[$uid]);
        sql('DELETE t FROM brand_api_tokens t JOIN suite_accounts a ON a.brand_user_id=t.user_id WHERE a.user_id=?',[$uid]);
        sql('DELETE t FROM brand_studio_sessions t JOIN suite_accounts a ON a.brand_user_id=t.user_id WHERE a.user_id=?',[$uid]);
        login_as(sql('SELECT * FROM users WHERE id=?',[$uid])->fetch());json_response(['ok'=>true,'csrf'=>csrf()]);
    }
    if ($action==='batch.create') {
        $d=input();$name=clean_name((string)($d['name']??''),150);if($name==='')$name='Batch '.date('d M, H:i');
        sql('INSERT INTO batches(user_id,name,mask_json) VALUES(?,?,?)',[$uid,$name,json_encode(sample_mask())]);json_response(['id'=>(int)db()->lastInsertId()]);
    }
    if ($action==='batch') {
        $b=own_batch((int)($_GET['id']??0),$uid);$b['mask']=json_decode($b['mask_json'],true);unset($b['mask_json']);
        $rows=sql('SELECT * FROM media WHERE batch_id=? ORDER BY id',[$b['id']])->fetchAll();
        json_response(['batch'=>$b,'files'=>array_map('public_media',$rows),'worker'=>worker_online()]);
    }
    if ($action==='upload.start') {
        $d=input();$bid=(int)($d['batch']??0);$name=clean_name((string)($d['name']??''));$bytes=(int)($d['size']??0);$identity=(string)($d['identity']??'');if($identity!==''&&!preg_match('/^[a-f0-9]{64}$/D',$identity))fail('Invalid file identity.');
        if($bytes<1||$bytes>cfg('max_file_bytes'))fail('Each file must be between 1 byte and 2 GB.');
        if(!preg_match('/\.(?:png|jpe?g|webp|mp4|mov|webm|mkv|avi)$/i',$name))fail('Unsupported filename extension.');
        db()->beginTransaction();
        // Serialize quota reservations across all of this user's batches.
        sql('SELECT id FROM users WHERE id=? FOR UPDATE',[$uid]);own_batch($bid,$uid);
        $existing=$identity&&empty($d['restart'])?sql("SELECT * FROM media WHERE batch_id=? AND name=? AND expected_bytes=? AND content_identity=? AND status='uploading' ORDER BY id DESC LIMIT 1",[$bid,$name,$bytes,$identity])->fetch():false;
        if($existing){
            sql('UPDATE media SET upload_touched_at=UTC_TIMESTAMP() WHERE id=?',[$existing['id']]);db()->commit();
            $lock=@fopen(media_path($existing,'lock'),'c');
            if(!is_resource($lock))fail('The server cannot lock this upload. Ask the product owner to check upload storage permissions and free disk space.',503);
            $pieces=[];$offset=0;
            try{
                if(!flock($lock,LOCK_EX|LOCK_NB))fail('This upload is busy. Try again shortly.',409);
                $fresh=own_media((int)$existing['id'],$uid);if($fresh['status']!=='uploading')fail('This upload has already changed. Refresh the batch.',409);
                $path=recover_partial_upload($fresh);
                if(is_file($path)){
                    $fp=@fopen($path,'rb');if(!is_resource($fp))fail('The server cannot read your saved upload. Ask the product owner to check upload storage permissions.',503);
                    try{while(!feof($fp)){$chunk=fread($fp,4194304);if($chunk===false)fail('Could not verify saved upload.',503);if($chunk==='')break;$pieces[]=['bytes'=>strlen($chunk),'sha256'=>hash('sha256',$chunk)];$offset+=strlen($chunk);}}
                    finally{fclose($fp);}
                }
            }finally{flock($lock,LOCK_UN);fclose($lock);}
            json_response(['id'=>(int)$existing['id'],'offset'=>$offset,'pieces'=>$pieces]);
        }
        $count=(int)sql('SELECT COUNT(*) FROM media WHERE batch_id=?',[$bid])->fetchColumn();
        if($count>=cfg('max_batch_files'))fail('This batch already contains 100 files.');
        $used=(int)sql('SELECT COALESCE(SUM(m.expected_bytes+m.output_bytes),0) FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$uid])->fetchColumn();
        $storageUsed=(int)sql('SELECT COALESCE(SUM(m.source_bytes+m.output_bytes+IF(m.status="uploading",m.expected_bytes,0)),0) FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$uid])->fetchColumn();
        if($storageUsed+branding_storage_bytes($uid)+$bytes>account_plan($uid)['storage_limit'])fail('Your storage allowance is full. Delete older files to make room.');
        sql('INSERT INTO media(batch_id,name,token,expected_bytes,content_identity) VALUES(?,?,?,?,?)',[$bid,$name,bin2hex(random_bytes(16)),$bytes,$identity?:null]);
        $id=(int)db()->lastInsertId();db()->commit();json_response(['id'=>$id,'offset'=>0]);
    }
    if ($action==='upload.offset') {
        $m=own_media((int)($_GET['id']??0),$uid);$path=media_path($m,'partial');$offset=is_file($path)?filesize($path):0;
        // A previous finalization may have promoted bytes before its database commit was confirmed.
        $source=media_path($m,'source');
        if(!$offset&&$m['status']==='uploading'&&!is_file($path)&&is_file($source)&&(int)filesize($source)===(int)$m['expected_bytes'])$offset=(int)$m['expected_bytes'];
        json_response(['offset'=>$offset,'status'=>$m['status']]);
    }
    if ($action==='upload.chunk') {
        $m=own_media((int)($_GET['id']??0),$uid);if($m['status']!=='uploading')fail('This upload is no longer open.',409);
        $length=(int)($_SERVER['CONTENT_LENGTH']??0);$offset=(int)($_SERVER['HTTP_X_UPLOAD_OFFSET']??-1);
        if($length<1||$length>8388608||$offset<0||$offset+$length>$m['expected_bytes'])fail('Invalid upload chunk.');
        session_write_close();$lock=@fopen(media_path($m,'lock'),'c');$fp=null;
        if(!is_resource($lock))fail('The server cannot lock this upload. Ask the product owner to check upload storage permissions and free disk space.',503);
        try {
            if(!flock($lock,LOCK_EX|LOCK_NB))fail('This file is already being uploaded.',409);
            $fresh=sql('SELECT status FROM media WHERE id=?',[$m['id']])->fetchColumn();if($fresh!=='uploading')fail('Upload is closed.',409);
            $path=recover_partial_upload($m);$fp=@fopen($path,'c+b');
            if(!is_resource($fp))fail('The server cannot save this upload. Ask the product owner to check upload storage permissions and free disk space.',503);
            $size=fstat($fp)['size'];if($size!==$offset)fail('Upload position changed. Retry this file to resume.',409);
            fseek($fp,0,SEEK_END);$src=fopen('php://input','rb');if(!is_resource($src))fail('The server could not read this upload request. Select the file again to resume.',503);
            try{$copied=stream_copy_to_stream($src,$fp,$length);}finally{fclose($src);}
            $flushed=fflush($fp);
            if($copied!==$length||!$flushed){ftruncate($fp,$offset);fail('The upload could not be written completely. Select the file again to resume; if it repeats, ask the product owner to check free disk space.',503);}
            sql('UPDATE media SET progress=?,upload_touched_at=UTC_TIMESTAMP() WHERE id=?',[(int)floor(100*($offset+$length)/$m['expected_bytes']),$m['id']]);
        }finally{if($fp)fclose($fp);flock($lock,LOCK_UN);fclose($lock);}
        sql('UPDATE batches SET upload_open_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 HOUR) WHERE id=? AND upload_open_until IS NOT NULL',[$m['batch_id']]);json_response(['offset'=>$offset+$length]);
    }
    if ($action==='upload.finish') {
        $d=input();$m=own_media((int)($d['id']??0),$uid);if(in_array($m['status'],['ready','queued','processing','done'],true))json_response(['ok'=>true]+(($d['automatic']??true)?automatic_upload($uid,(int)$m['id']):[]));
        if($m['status']!=='uploading')fail('This upload is no longer open.',409);
        session_write_close();$lock=@fopen(media_path($m,'lock'),'c');
        if(!is_resource($lock))fail('The server cannot lock this upload. Ask the product owner to check upload storage permissions and free disk space.',503);
        try {
            if(!flock($lock,LOCK_EX|LOCK_NB))fail('Upload is busy.',409);
            $m=own_media((int)$m['id'],$uid);if($m['status']!=='uploading')fail('Upload is closed.',409);
            $m=finalize_uploaded_media($m,static function(array $ready):void{
                db()->beginTransaction();
                try{
                    $current=sql('SELECT status FROM media WHERE id=? FOR UPDATE',[$ready['id']])->fetchColumn();
                    if($current!=='uploading')fail('This upload changed before it could be finalized. Refresh the batch.',409);
                    sql("UPDATE media SET kind=?,mime=?,width=?,height=?,duration=?,status='ready',progress=0,error=NULL,source_bytes=expected_bytes,upload_touched_at=UTC_TIMESTAMP() WHERE id=? AND status='uploading'",[$ready['kind'],$ready['mime'],$ready['width'],$ready['height'],$ready['duration'],$ready['id']]);
                    db()->commit();
                }catch(Throwable $error){
                    // A disconnected commit can be ambiguous. Retain the original exception and files.
                    try{if(db()->inTransaction())db()->rollBack();}catch(Throwable $rollbackError){error_log('Upload metadata rollback failed for media '.(int)$ready['id']);}
                    throw $error;
                }
            });
        }finally{flock($lock,LOCK_UN);fclose($lock);}
        try{require_once __DIR__.'/../app/cloud-storage.php';cloud_storage_enqueue_source($uid,'cleanup',(int)$m['id'],'source');}catch(Throwable $cloudError){error_log('Cloud discovery deferred for uploaded media '.(int)$m['id']);}
        json_response(['ok'=>true]+(($d['automatic']??true)?automatic_upload($uid,(int)$m['id']):[]));
    }
    if ($action==='mask') {
        $d=input();$mask=json_encode(valid_mask($d['mask']??null));$bid=(int)($d['batch']??0);
        db()->beginTransaction();$b=own_batch($bid,$uid);sql('SELECT id FROM batches WHERE id=? FOR UPDATE',[$bid]);
        $rows=sql('SELECT id,status FROM media WHERE batch_id=? FOR UPDATE',[$bid])->fetchAll();
        if((int)sql("SELECT COUNT(*) FROM jobs j JOIN media m ON m.id=j.media_id WHERE m.batch_id=? AND j.status IN ('queued','running')",[$bid])->fetchColumn())fail('Wait for active jobs to finish.');
        foreach($rows as $row)if(in_array($row['status'],['queued','processing'],true))fail('Wait for processing to finish before changing this batch.');
        $id=(int)($d['id']??0);
        $areas=json_encode([json_decode($mask,true)+['start'=>0,'end'=>0]]);
        if($id){$m=own_media($id,$uid);if((int)$m['batch_id']!==$bid)fail('File not found.',404);sql('UPDATE media SET mask_json=?,areas_json=?,track_json=NULL,preview_at=NULL WHERE id=?',[$mask,$areas,$id]);}
        else {sql('UPDATE batches SET mask_json=?,areas_json=? WHERE id=?',[$mask,$areas,$bid]);sql('UPDATE media SET mask_json=NULL,areas_json=NULL,track_json=NULL,preview_at=NULL WHERE batch_id=?',[$bid]);}
        db()->commit();json_response(['ok'=>true]);
    }
    if ($action==='queue') {
        $d=input();$bid=(int)($d['batch']??0);$count=queue_files($uid,$bid);
        json_response(['ok'=>true,'queued'=>$count,'worker'=>worker_online()]);
    }
    if ($action==='cancel') {
        $d=input();$bid=(int)($d['batch']??0);own_batch($bid,$uid);
        cancel_jobs($uid,$bid);json_response(['ok'=>true]);
    }
    if ($action==='media.reset') {
        $d=input();$m=own_media((int)($d['id']??0),$uid);
        if((int)sql("SELECT COUNT(*) FROM jobs WHERE media_id=? AND status IN ('queued','running')",[$m['id']])->fetchColumn())fail('Wait for active jobs to finish.');
        if(!in_array($m['status'],['done','failed','canceled'],true)||!$m['kind'])fail('This file cannot be reset yet.');
        sql("UPDATE media SET status='ready',progress=0,error=NULL WHERE id=? AND status IN ('done','failed','canceled')",[$m['id']]);json_response(['ok'=>true]);
    }
    if (in_array($action,['batch.delete','media.delete'],true)) {
        $d=input();db()->beginTransaction();
        if($action==='batch.delete'){$bid=(int)($d['id']??0);own_batch($bid,$uid);sql('SELECT id FROM batches WHERE id=? FOR UPDATE',[$bid]);$rows=sql('SELECT * FROM media WHERE batch_id=? FOR UPDATE',[$bid])->fetchAll();}
        else{$m=own_media((int)($d['id']??0),$uid);$rows=sql('SELECT * FROM media WHERE id=? FOR UPDATE',[$m['id']])->fetchAll();}
        $locks=[];
        try {
            foreach($rows as $row){
                if((int)sql("SELECT COUNT(*) FROM jobs WHERE media_id=? AND status IN ('queued','running')",[$row['id']])->fetchColumn())fail('Wait for this file’s active jobs to finish.');
                if(in_array($row['status'],['queued','processing'],true))fail('Cancel processing and wait before deleting.');
                if($row['status']==='uploading'){$fp=@fopen(media_path($row,'lock'),'c');if(!is_resource($fp))fail('The server cannot lock this upload for removal. Ask the product owner to check upload storage permissions.',503);if(!flock($fp,LOCK_EX|LOCK_NB)){fclose($fp);fail('Wait for the upload to stop before deleting.');}$locks[]=$fp;}
            }
            if($action==='batch.delete')sql('DELETE FROM batches WHERE id=?',[$bid]);else sql('DELETE FROM media WHERE id=?',[$m['id']]);
            db()->commit();
        }finally{foreach($locks as $fp){flock($fp,LOCK_UN);fclose($fp);}}
        foreach($rows as $row){settle_usage($row['token'],false);foreach(['source','partial','thumb','output','preview','clean_thumb','live','lock'] as $type)@unlink(media_path($row,$type));}
        json_response(['ok'=>true]);
    }
    fail('Unknown action.',404);
} catch(Throwable $e) {
    try{if(db()->inTransaction())db()->rollBack();}catch(Throwable){}
    if($e instanceof AppError)json_response(['error'=>$e->getMessage()],$e->getCode()?:400);
    if($e instanceof PDOException && $e->getCode()==='23000')json_response(['error'=>'That email address is already in use.'],409);
    error_log((string)$e);json_response(['error'=>'The request could not be completed. Check the server log or try again.'],500);
}
