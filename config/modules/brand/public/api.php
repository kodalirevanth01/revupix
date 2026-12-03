<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/app/media.php';
require ROOT.'/app/export-options.php';
require ROOT.'/app/studio-export.php';require ROOT.'/app/studio-tasks.php';require ROOT.'/app/studio-api.php';
try {
    $action=$_GET['action']??'state';$method=$_SERVER['REQUEST_METHOD'];
    if($method!=='GET') {if($method!=='POST')fail('Method not allowed.',405);if(!isset($GLOBALS['api_user']))verify_csrf();}
    unified_brand_guard($action);
    studio_public_api($action,$method);
    if($action==='session') json_out(['user'=>current_user(),'csrf'=>csrf(),'needs_setup'=>(int)query('SELECT COUNT(*) FROM users')->fetchColumn()===0]);
    if(in_array($action,['setup','login'],true)) {
        if($method!=='POST')fail('Method not allowed.',405);$b=body();$email=strtolower(trim((string)($b['email']??'')));$password=(string)($b['password']??'');
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))fail('Enter a valid email address.');
        if($action==='setup') {
            if(!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true))fail('Create the first administrator from this computer using localhost.',403);
            if((int)query("SELECT GET_LOCK('watermark_studio_setup',5)")->fetchColumn()!==1)fail('Setup is already running.',409);
            try {
                if((int)query('SELECT COUNT(*) FROM users')->fetchColumn()>0)fail('Setup is already complete.',409);
                password_check($password);$name=clean_name($b['name']??'',100);
                query("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'admin')",[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
                $uid=(int)db()->lastInsertId();
            } finally { query("SELECT RELEASE_LOCK('watermark_studio_setup')"); }
            session_regenerate_id(true);$_SESSION['uid']=$uid;$_SESSION['csrf']=bin2hex(random_bytes(32));audit('account.setup');
            try {seed_demo($uid);}catch(Throwable $e){error_log('Demo seed: '.$e->getMessage());}
        } else {
            $key=hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.$email);$ipKey=hash('sha256','ip|'.($_SERVER['REMOTE_ADDR']??''));
            foreach([$key=>8,$ipKey=>40] as $k=>$max){$a=one('SELECT failures FROM login_attempts WHERE key_hash=? AND last_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)',[$k]);if(($a['failures']??0)>=$max)fail('Too many attempts. Try again in 15 minutes.',429);}
            $u=one('SELECT * FROM users WHERE email=?',[$email]);
            if(!$u||!$u['active']||!password_verify($password,$u['password_hash'])) {
                foreach([$key,$ipKey] as $k)query('INSERT INTO login_attempts(key_hash,failures,last_at) VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE failures=IF(last_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),1,failures+1),last_at=UTC_TIMESTAMP()',[$k]);
                fail('Email or password is incorrect.',401);
            }
            if(!auth_factor($u,(string)($b['code']??''))){query('INSERT INTO login_attempts(key_hash,failures,last_at) VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE failures=failures+1,last_at=UTC_TIMESTAMP()',[$key]);fail('Enter a valid authenticator or recovery code.',403);}
            query('DELETE FROM login_attempts WHERE key_hash=?',[$key]);session_regenerate_id(true);$_SESSION['uid']=$u['id'];$_SESSION['csrf']=bin2hex(random_bytes(32));session_register($u);audit('account.login');
        }
        json_out(['user'=>current_user(),'csrf'=>csrf()]);
    }
    $u=require_user();$uid=(int)$u['id'];$GLOBALS['render_uid']=$uid;
    require ROOT.'/app/premium-api.php';premium_api($action,$method,$u);
    batch_api($action,$method,$u);
    studio_api($action,$method,$u);
    if($action==='logout'&&$method==='POST'){query('DELETE FROM studio_sessions WHERE token=?',[hash('sha256',session_id())]);$_SESSION=[];session_destroy();json_out(['ok'=>true]);}
    if($action==='state'&&$method==='GET') {
        $assets=query('SELECT id,name,kind,width,height,duration,bytes,metadata,created_at FROM assets WHERE user_id=? AND trashed_at IS NULL ORDER BY id DESC',[$uid])->fetchAll();
        foreach($assets as &$a)$a['metadata']=json_decode($a['metadata']??'null',true);unset($a);
        $projects=query('SELECT p.*,a.kind,a.width,a.height,a.duration FROM projects p JOIN assets a ON a.id=p.asset_id WHERE p.user_id=? ORDER BY p.updated_at DESC',[$uid])->fetchAll();
        foreach($projects as &$p){$p['layers']=json_decode($p['layers'],true);$p['settings']=json_decode($p['settings']??'null',true);}unset($p);
        $presets=query('SELECT * FROM presets WHERE user_id=? ORDER BY id DESC',[$uid])->fetchAll();foreach($presets as &$p)$p['layers']=json_decode($p['layers'],true);unset($p);
        $jobs=query('SELECT id,project_id,asset_id,name,mode,status,progress,cancel_requested,output_bytes,error,attempts,options,output_metadata,eta_seconds,created_at,started_at,finished_at FROM jobs WHERE user_id=? AND trashed_at IS NULL ORDER BY id DESC LIMIT 200',[$uid])->fetchAll();
        foreach($jobs as &$j){$j['options']=json_decode($j['options']??'null',true);$j['output_metadata']=json_decode($j['output_metadata']??'null',true);}unset($j);
        $heartbeat=setting('worker_heartbeat');
        $brands=query('SELECT * FROM brand_kits WHERE user_id=? ORDER BY id DESC',[$uid])->fetchAll();foreach($brands as &$brand)$brand['definition']=json_decode($brand['definition'],true);unset($brand);
        $reviews=query('SELECT r.id,r.job_id,r.owner_id,r.reviewer_id,r.status,r.created_at,j.name,u.name AS reviewer_name,o.name AS owner_name FROM reviews r JOIN jobs j ON j.id=r.job_id JOIN users u ON u.id=r.reviewer_id JOIN users o ON o.id=r.owner_id WHERE r.owner_id=? OR r.reviewer_id=? ORDER BY r.id DESC',[$uid,$uid])->fetchAll();
        $tasks=query('SELECT id,kind,status,input,result,error,created_at FROM studio_tasks WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid])->fetchAll();foreach($tasks as &$task){$ti=json_decode($task['input'],true);$task['source_id']=$ti['asset_id']??null;$task['model']=$ti['model']??null;unset($task['input']);$task['result']=json_decode($task['result']??'null',true);if(is_array($task['result']))unset($task['result']['path']);}unset($task);
        json_out(['fonts'=>array_keys(studio_fonts($uid)),'user'=>$u,'assets'=>$assets,'projects'=>$projects,'presets'=>$presets,'jobs'=>$jobs,'brands'=>$brands,'reviews'=>$reviews,'tasks'=>$tasks,'transcription_ready'=>is_file(ROOT.'/tools/whisper-tiny/model.bin'),'transcription_balanced_ready'=>is_file(ROOT.'/tools/whisper-small/model.bin'),'worker_online'=>$heartbeat!==''&&time()-(int)$heartbeat<20,'engine_ready'=>is_file(cfg('ffmpeg'))&&is_file(cfg('ffprobe')),'max_upload_mb'=>upload_limit_mb(),'max_resumable_mb'=>(int)cfg('max_resumable_mb',4096)]);
    }
    if($method!=='POST')fail('Unknown endpoint.',404);
    if($action==='upload') { session_write_close();$a=accept_upload($_FILES['file']??[],($_POST['kind']??'media')==='logo'?'logo':'media',$uid);unset($a['path'],$a['thumb'],$a['render_path']);$a['metadata']=json_decode($a['metadata']??'null',true);json_out(['asset'=>$a]); }
    $b=body();
    switch($action) {
        case 'asset.inspect':
            $a=own('assets',(int)($b['id']??0),$uid);$info=probe(storage($a['path']));$info['metadata']['normalized']=!empty($a['render_path']);query('UPDATE assets SET metadata=? WHERE id=?',[json_encode($info['metadata']),$a['id']]);json_out(['metadata'=>$info['metadata'],'width'=>$info['width'],'height'=>$info['height'],'duration'=>$a['kind']==='video'?$info['duration']:0]);
        case 'project.save':
            $layers=validate_layers($b['layers']??[],$uid);$asset=own('assets',(int)($b['asset_id']??0),$uid);if($asset['kind']==='logo')fail('Choose an image or video as your source.');$name=clean_name($b['name']??'Untitled project');
            if(!empty($b['id'])) {
                $p=own('projects',(int)$b['id'],$uid);
                $s=query('UPDATE projects SET name=?,asset_id=?,layers=?,version=version+1 WHERE id=? AND user_id=? AND version=?',[$name,$asset['id'],json_encode($layers),$p['id'],$uid,(int)($b['version']??0)]);
                if($s->rowCount()===0)fail('This project changed in another tab. Reopen it before saving.',409);$id=(int)$p['id'];
            } else {query('INSERT INTO projects(user_id,asset_id,name,layers) VALUES(?,?,?,?)',[$uid,$asset['id'],$name,json_encode($layers)]);$id=(int)db()->lastInsertId();}
            $p=own('projects',$id,$uid);$p['layers']=json_decode($p['layers'],true);json_out(['project'=>$p]);
        case 'project.delete':
            own('projects',(int)$b['id'],$uid);query('DELETE FROM projects WHERE id=? AND user_id=?',[(int)$b['id'],$uid]);json_out(['ok'=>true]);
        case 'project.duplicate':
            $p=own('projects',(int)$b['id'],$uid);query('INSERT INTO projects(user_id,asset_id,name,layers) VALUES(?,?,?,?)',[$uid,$p['asset_id'],mb_substr($p['name'],0,140).' copy',$p['layers']]);json_out(['id'=>(int)db()->lastInsertId()]);
        case 'preset.save':
            $layers=validate_layers($b['layers']??[],$uid);if(!$layers)fail('Add a watermark before saving a preset.');query('INSERT INTO presets(user_id,name,layers) VALUES(?,?,?)',[$uid,clean_name($b['name']??'',100),json_encode($layers)]);json_out(['id'=>(int)db()->lastInsertId()]);
        case 'preset.delete':
            own('presets',(int)$b['id'],$uid);query('DELETE FROM presets WHERE id=? AND user_id=?',[(int)$b['id'],$uid]);json_out(['ok'=>true]);
        case 'asset.delete':
            $a=own('assets',(int)$b['id'],$uid);
            studio_in_use((int)$a['id'],$uid);
            if(one('SELECT id FROM projects WHERE asset_id=? LIMIT 1',[$a['id']])||one('SELECT id FROM jobs WHERE asset_id=? LIMIT 1',[$a['id']]))fail('This media is used by a project or export. Keep it to preserve their history.',409);
            foreach(['projects','presets','jobs'] as $table)foreach(query("SELECT layers FROM $table WHERE user_id=?",[$uid])->fetchAll() as $row)foreach(json_decode($row['layers'],true) as $l)if((int)$l['asset_id']===(int)$a['id'])fail('This logo is used by a project, preset or export.',409);
            query('DELETE FROM assets WHERE id=?',[$a['id']]);@unlink(storage($a['path']));if($a['thumb'])@unlink(storage($a['thumb']));if($a['render_path'])@unlink(storage($a['render_path']));json_out(['ok'=>true]);
        case 'export':
            $p=own('projects',(int)($b['project_id']??0),$uid);$layers=validate_layers(json_decode($p['layers'],true),$uid);
            if(!array_filter($layers,fn($l)=>$l['visible']&&$l['opacity']>0))fail('Add at least one visible watermark before exporting.');
            $mode=$b['mode']??'quality';if(!in_array($mode,['quality','lossless'],true))fail('Invalid export mode.');
            $ids=array_values(array_unique(array_map('intval',$b['asset_ids']??[$p['asset_id']])));if(count($ids)<1||count($ids)>50)fail('Choose between 1 and 50 files for a batch.');
            $assets=[];foreach($ids as $id){$a=own('assets',$id,$uid);if($a['kind']==='logo')fail('A logo cannot be the export source.');$opts=export_options($b['options']??[],$a);if($opts['preview']&&count($ids)>1)fail('Preview one video at a time.');
                if($a['kind']==='video'&&!array_filter($layers,fn($l)=>$l['visible']&&$l['opacity']>0&&$l['start']<($opts['preview']?$opts['preview_start']+$opts['preview_duration']:$a['duration'])&&($l['end']==0||$l['end']>($opts['preview']?$opts['preview_start']:0))))fail('No visible watermark overlaps the selected video time range.');
                $a['export_options']=$opts;$assets[]=$a;}
            db()->beginTransaction();$jobs=[];try{foreach($assets as $a){$opts=$a['export_options'];query('INSERT INTO jobs(user_id,project_id,asset_id,name,layers,mode,options) VALUES(?,?,?,?,?,?,?)',[$uid,$p['id'],$a['id'],pathinfo($a['name'],PATHINFO_FILENAME).($opts['preview']?' — preview':' — watermarked'),json_encode($layers),$opts['preview']?'quality':$mode,json_encode($opts)]);$jobs[]=(int)db()->lastInsertId();}db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
            audit('export.queued',count($jobs).' files');json_out(['ids'=>$jobs]);
        case 'job.cancel':
            $j=own('jobs',(int)$b['id'],$uid);query("UPDATE jobs SET cancel_requested=1,status=IF(status='queued','cancelled',status),finished_at=IF(status='queued',UTC_TIMESTAMP(),finished_at) WHERE id=? AND status IN ('queued','processing')",[$j['id']]);json_out(['ok'=>true]);
        case 'job.retry':
            $j=own('jobs',(int)$b['id'],$uid);if(!in_array($j['status'],['failed','cancelled'],true))fail('Only failed or cancelled exports can be retried.');
            query("UPDATE jobs SET status='queued',progress=0,cancel_requested=0,error=NULL,available_at=NULL,retry_count=0,started_at=NULL,finished_at=NULL,heartbeat_at=NULL,eta_seconds=NULL,output_metadata=NULL WHERE id=? AND status IN ('failed','cancelled')",[$j['id']]);json_out(['ok'=>true]);
        case 'account.password':
            $row=one('SELECT password_hash FROM users WHERE id=?',[$uid]);if(!password_verify((string)($b['current']??''),$row['password_hash']))fail('Current password is incorrect.');password_check((string)($b['password']??''));query('UPDATE users SET password_hash=? WHERE id=?',[password_hash($b['password'],PASSWORD_DEFAULT),$uid]);session_regenerate_id(true);audit('account.password_changed');json_out(['ok'=>true]);
        case 'admin.state':
            require_admin();json_out(['users'=>query('SELECT id,name,email,role,active,created_at FROM users ORDER BY id')->fetchAll(),'audit'=>query('SELECT a.*,u.name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 40')->fetchAll(),'totals'=>one('SELECT (SELECT COUNT(*) FROM users) users,(SELECT COUNT(*) FROM jobs) exports,(SELECT COALESCE(SUM(bytes),0) FROM assets) bytes')]);
        case 'admin.user':
            require_admin();$email=strtolower(trim((string)($b['email']??'')));if(!filter_var($email,FILTER_VALIDATE_EMAIL))fail('Enter a valid email.');$name=clean_name($b['name']??'',100);$role=($b['role']??'member')==='admin'?'admin':'member';password_check((string)($b['password']??''));if(one('SELECT id FROM users WHERE email=?',[$email]))fail('An account already uses this email.');query('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)',[$name,$email,password_hash($b['password'],PASSWORD_DEFAULT),$role]);audit('admin.user_created',$email);json_out(['ok'=>true]);
        case 'admin.toggle':
            require_admin();$id=(int)$b['id'];if($id===$uid)fail('You cannot disable your own account.');query('UPDATE users SET active=1-active WHERE id=?',[$id]);audit('admin.user_toggled',(string)$id);json_out(['ok'=>true]);
        case 'demo':
            if(one('SELECT id FROM projects WHERE user_id=? AND name=?',[$uid,'Alpine collection']))fail('Your sample project is already in Projects.');session_write_close();json_out(['project_id'=>seed_demo($uid)]);
        default: fail('Unknown action.',404);
    }
} catch(AppError $e){json_out(['error'=>$e->getMessage()],$e->getCode()?:400);}catch(Throwable $e){error_log((string)$e);json_out(['error'=>'Something went wrong. Check the application log or try again.'],500);}
