<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../app/suite.php';
if(sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')throw new RuntimeException('Use the development database.');

function verify_retention(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS $label\n";
}

$fixture=getenv('REVUPIX_TEST_VIDEO');
if (!$fixture || !is_file($fixture)) throw new RuntimeException('Set REVUPIX_TEST_VIDEO to a local MP4 test fixture.');
$nonce=bin2hex(random_bytes(8));
$email="retention-$nonce@example.test";
$password=bin2hex(random_bytes(20));
$files=[];$server=null;$brand=0;
sql("INSERT INTO users(name,email,password,email_verified_at,retained_videos_override) VALUES('Retention acceptance',?,?,UTC_TIMESTAMP(),1)",[$email,password_hash($password,PASSWORD_DEFAULT)]);
$uid=(int)db()->lastInsertId();
try{
    $brand=suite_profile($uid);
    $assets=[];
    foreach(['Old intro','New main'] as $name){
        $rel='uploads/test-'.$nonce.'-'.count($assets).'.mp4';
        $file=ROOT.'/modules/brand/storage/'.$rel;
        if(!copy($fixture,$file))throw new RuntimeException('Cannot prepare sample.');
        $files[]=$file;
        sql("INSERT INTO brand_assets(user_id,name,kind,path,mime,width,height,duration,bytes,metadata) VALUES(?,?,'video',?,'video/mp4',640,360,5,?,'{}')",[$brand,$name,$rel,filesize($file)]);
        $id=(int)db()->lastInsertId();$token=md5('brand-asset:'.$id);
        register_video_source($uid,['kind'=>'video','token'=>$token,'name'=>$name,'created_at'=>gmdate('Y-m-d H:i:s',time()-60+count($assets))],$id);
        completed_video_source($token);$assets[]=$id;
    }
    [$intro,$main]=$assets;
    sql("INSERT INTO brand_jobs(user_id,asset_id,name,layers,mode,options,status) VALUES(?,?,'Test cut','[]','quality',?,'queued')",
        [$brand,$main,json_encode(['edit'=>['intro_id'=>$intro]])]);
    $job=(int)db()->lastInsertId();
    verify_retention(retention_sweep_v8($uid)===0&&is_file($files[0])&&is_file($files[1]),'Queued export protects its intro and FIFO preserves the newer source');
    sql("UPDATE brand_jobs SET options=?,status='processing' WHERE id=?",[json_encode(['edit'=>['outro_id'=>$intro]]),$job]);
    verify_retention(retention_sweep_v8($uid)===0,'Running export protects its outro');
    sql("UPDATE brand_jobs SET options='{}',layers=? WHERE id=?",[json_encode([['asset_id'=>$intro]]),$job]);
    verify_retention(retention_sweep_v8($uid)===0,'Running export protects layer dependencies');
    $token=md5('brand-asset:'.$intro);
    $manifest=json_encode(['paths'=>[$files[0]],'assets'=>[$intro],'jobs'=>[],'archives'=>[]]);
    sql('UPDATE suite_video_lifecycle SET purge_json=? WHERE token=?',[$manifest,$token]);
    verify_retention(retention_sweep_v8($uid)===0&&is_file($files[0]),'Resumed partial purge also protects active dependencies');
    sql('UPDATE suite_video_lifecycle SET purge_json=NULL WHERE token=?',[$token]);
    sql("UPDATE brand_jobs SET status='completed' WHERE id=?",[$job]);

    $plan=(int)sql("SELECT id FROM plans WHERE kind='personal' LIMIT 1")->fetchColumn();
    sql('UPDATE users SET manual_plan_id=?,manual_granted_at=UTC_TIMESTAMP() WHERE id=?',[$plan,$uid]);
    remember_retention_coverage($uid,null);
    verify_retention(video_policy($uid)['paid_access']&&retention_sweep_v8($uid)===0,'Complimentary plan overrides the individual free saved limit');
    sql('UPDATE users SET manual_plan_until=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE id=?',[$uid]);
    verify_retention(retention_sweep_v8($uid)===0&&retention_status($uid)['grace_active']&&is_file($files[0]),'Expiry preserves both sources for the download window');
    retention_sweep_v8($uid);
    verify_retention((int)sql("SELECT COUNT(*) FROM notifications WHERE user_id=? AND event_key LIKE 'retention-grace:%'",[$uid])->fetchColumn()===1,'Repeated sweeps issue one grace notification');
    sql('UPDATE users SET manual_plan_until=NULL WHERE id=?',[$uid]);
    verify_retention(video_policy($uid)['grace_until']===null,'Renewal cancels the pending free sweep');
    sql('UPDATE users SET manual_plan_until=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE id=?',[$uid]);
    video_policy($uid);
    sql('UPDATE users SET retention_grace_until=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND),retained_videos_override=0 WHERE id=?',[$uid]);
    $p=video_policy($uid);
    verify_retention(!$p['paid_access']&&$p['keep']===null&&$p['days']===(int)setting('retention_days',0)&&retention_sweep_v8($uid)===0,'Custom free no-count cap preserves existing free age rules');
    sql('UPDATE users SET retained_videos_override=1 WHERE id=?',[$uid]);
    verify_retention(retention_sweep_v8($uid)===1&&!is_file($files[0])&&is_file($files[1])&&retention_status($uid)['saved']===1,'After grace only the oldest uploaded family is removed');
    verify_retention(retention_sweep_v8($uid)===0,'Re-running the sweep changes no more files');

    sql('INSERT INTO batches(user_id,name,mask_json) VALUES(?,?,?)',[$uid,'Delete acceptance',json_encode(sample_mask())]);
    $batch=(int)db()->lastInsertId();$media=[];
    for($i=0;$i<2;$i++){
        $token=bin2hex(random_bytes(16));
        sql("INSERT INTO media(batch_id,name,token,expected_bytes,kind,mime,width,height,status,completed_at) VALUES(?,?,?,0,'video','video/mp4',640,360,'done',UTC_TIMESTAMP())",[$batch,"Delete $i.mp4",$token]);
        $mid=(int)db()->lastInsertId();$m=load_media($mid);register_video_source($uid,$m);completed_video_source($token);
        $media[]=$m;
        foreach(['source','output'] as $kind){
            $file=media_path($m,$kind);if(!copy($fixture,$file))throw new RuntimeException('Cannot prepare temporary result.');
            $files[]=$file;
        }
    }
    $socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);
    $server=proc_open([PHP_BINARY,'-d','session.save_path='.realpath(ROOT.'/storage/tmp'),'-S',$address,'-t',realpath(ROOT.'/public')],
        [0=>['pipe','r'],1=>['file',ROOT.'/storage/tmp/retention-test-'.$nonce.'.log','a'],2=>['redirect',1]],$pipes);
    if(!is_resource($server))throw new RuntimeException('Could not start local acceptance server.');
    fclose($pipes[0]);$files[]=ROOT.'/storage/tmp/retention-test-'.$nonce.'.log';$curl=curl_init();$csrf='';
    $request=function(string $endpoint,?array $data=null) use($curl,$address,&$csrf):array{
        curl_setopt_array($curl,[CURLOPT_URL=>'http://'.$address.'/'.$endpoint,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5,CURLOPT_COOKIEFILE=>'',
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.$csrf],CURLOPT_PROXY=>'']);
        if($data===null)curl_setopt($curl,CURLOPT_HTTPGET,true);
        else{curl_setopt($curl,CURLOPT_POST,true);curl_setopt($curl,CURLOPT_POSTFIELDS,json_encode($data));}
        $body=curl_exec($curl);if($body===false||curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200)throw new RuntimeException('Local test request failed: '.$endpoint);
        return json_decode($body,true,512,JSON_THROW_ON_ERROR);
    };
    for($attempt=0;$attempt<35;$attempt++){
        try{$csrf=$request('api.php?action=state')['csrf'];break;}catch(Throwable $e){if($attempt===34)throw $e;usleep(50000);}
    }
    $csrf=$request('api.php?action=login',['email'=>$email,'password'=>$password])['csrf'];
    verify_retention($request('product-api.php?action=retention.state')['saved']===3,'Signed-in creator sees both cleaned files and the branded source');
    $request('api.php?action=media.delete',['id'=>$media[0]['id']]);
    verify_retention($request('product-api.php?action=retention.state')['saved']===2&&!is_file(media_path($media[0],'output')),'Deleting a file immediately updates the saved count and removes its local result');
    // A project deletion can remove suite_transfers before the cleaned media is deleted.
    $survivorId=(int)$media[1]['id'];
    sql("INSERT INTO brand_assets(user_id,name,kind,path,mime,width,height,duration,bytes,metadata) VALUES(?,'Retained brand copy','video',?,'video/mp4',640,360,5,1,?)",
        [$brand,'uploads/test-'.$nonce.'-survivor.mp4',json_encode(['cleaned_media_id'=>$survivorId])]);
    $survivor=(int)db()->lastInsertId();
    $request('api.php?action=batch.delete',['id'=>$batch]);
    verify_retention($request('product-api.php?action=retention.state')['saved']===2&&!is_file(media_path($media[1],'source')),'Deleting a batch preserves a customer’s existing brand copy in the saved count');
    sql('UPDATE brand_assets SET trashed_at=UTC_TIMESTAMP() WHERE id=?',[$survivor]);
    verify_retention(retention_status($uid)['saved']===1,'Trashing the final copy frees the remaining saved slot');
    sql('UPDATE brand_assets SET trashed_at=NULL WHERE id=?',[$survivor]);
    verify_retention(retention_status($uid)['saved']===2,'Restoring a brand asset restores its saved slot');
    $request('api.php?action=logout',[]);
} finally {
    if(is_resource($server)){proc_terminate($server);proc_close($server);}
    foreach($files as $file)if(is_file($file))unlink($file);
    sql('DELETE FROM users WHERE id=? AND email=?',[$uid,$email]);
    if($brand){
        sql('DELETE FROM brand_jobs WHERE user_id=?',[$brand]);
        sql('DELETE FROM brand_assets WHERE user_id=?',[$brand]);
        sql('DELETE FROM brand_users WHERE id=? AND email=?',[$brand,$email]);
    }
}
