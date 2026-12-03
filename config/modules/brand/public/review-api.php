<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';require ROOT.'/app/client-review.php';
try{
    $token=(string)($_GET['token']??'');$action=$_GET['action']??'session';$link=client_link($token);
    if($action==='session')json_out(['name'=>$link['name'],'needs_password'=>(bool)$link['password_hash']&&!isset($_SESSION['client_grants'][$link['id']]),'csrf'=>csrf()]);
    if($_SERVER['REQUEST_METHOD']!=='POST')fail('Method not allowed.',405);verify_csrf();$b=body();
    if($action==='unlock'){$key=hash('sha256','review|'.$link['id'].'|'.($_SERVER['REMOTE_ADDR']??''));$attempt=one('SELECT failures FROM login_attempts WHERE key_hash=? AND last_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)',[$key]);if(($attempt['failures']??0)>=8)fail('Too many attempts. Try again in 15 minutes.',429);if($link['password_hash']&&!password_verify((string)($b['password']??''),$link['password_hash'])){query('INSERT INTO login_attempts(key_hash,failures,last_at) VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE failures=IF(last_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),1,failures+1),last_at=UTC_TIMESTAMP()',[$key]);fail('Incorrect review password.',401);}$_SESSION['client_grants'][$link['id']]=true;query('DELETE FROM login_attempts WHERE key_hash=?',[$key]);json_out(['ok'=>true]);}
    $link=client_access($token);$jobs=client_jobs($link);
    if($action==='state'){foreach($jobs as &$j)unset($j['path']);unset($j);$comments=query('SELECT name,at_seconds,body,drawing,created_at FROM client_comments WHERE link_id=? ORDER BY id',[$link['id']])->fetchAll();foreach($comments as &$c)$c['drawing']=json_decode($c['drawing']??'null',true);json_out(['name'=>$link['name'],'status'=>$link['status'],'jobs'=>$jobs,'allow_download'=>(bool)$link['allow_download'],'comments'=>$comments,'expires_at'=>$link['expires_at']]);}
    if($action==='comment'){
        if((int)query('SELECT COUNT(*) FROM client_comments WHERE link_id=?',[$link['id']])->fetchColumn()>=1000)fail('This review has reached its comment limit.');
        $name=clean_name($b['name']??'Guest',100);$body=clean_name($b['body']??'',3000);$time=numeric_value($b['at_seconds']??0,0,86400,'review time');$drawing=$b['drawing']??[];if(!is_array($drawing)||count($drawing)>400)fail('Drawing is too large.');$points=[];foreach($drawing as $p)$points[]=['x'=>numeric_value($p['x']??-1,0,1,'drawing x'),'y'=>numeric_value($p['y']??-1,0,1,'drawing y'),'new'=>(bool)($p['new']??false)];query('INSERT INTO client_comments(link_id,name,at_seconds,body,drawing) VALUES(?,?,?,?,?)',[$link['id'],$name,$time,$body,json_encode($points)]);premium_notify((int)$link['user_id'],'New client feedback on '.$link['name']);json_out(['ok'=>true]);
    }
    if($action==='decision'){$status=$b['status']??'';if(!in_array($status,['approved','changes_requested'],true))fail('Invalid review decision.');query('UPDATE client_links SET status=? WHERE id=?',[$status,$link['id']]);premium_notify((int)$link['user_id'],'Client review '.$status.': '.$link['name']);json_out(['ok'=>true]);}
    fail('Unknown review action.',404);
}catch(AppError $e){json_out(['error'=>$e->getMessage()],$e->getCode()?:400);}catch(Throwable $e){error_log((string)$e);json_out(['error'=>'Review request failed.'],500);}
