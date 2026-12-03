<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../app/product.php';
if (sql('SELECT DATABASE()')->fetchColumn() !== 'watermark_remover_v2_dev') throw new RuntimeException('Use the development database.');
$tag=bin2hex(random_bytes(5));
$ownedFiles=[];
$password=bin2hex(random_bytes(16));
$testUsers=[];
function check_finish(bool $ok,string $meaning): void {
    if (!$ok) throw new RuntimeException($meaning);
    echo "PASS $meaning\n";
}
function test_creator(string $suffix): int {
    global $tag,$testUsers,$password;
    sql("INSERT INTO users(name,email,password,video_limit,email_verified_at,created_ip) VALUES(?,?,?,1,UTC_TIMESTAMP(),?)",
        ['Batch test',"finish-$tag-$suffix@example.test",password_hash($password,PASSWORD_DEFAULT),identity_hash("test-$tag")]);
    return $testUsers[]=(int)db()->lastInsertId();
}
function test_media(int $bid,?string $kind,string $status,bool $source=true,?array $automatic=null,?array $quality=null): array {
    global $ownedFiles;
    $token=bin2hex(random_bytes(16));
    sql('INSERT INTO media(batch_id,name,token,expected_bytes,kind,status,automation_json,quality_json)
        VALUES(?,?,?,?,?,?,?,?)',[$bid,'Batch test '.$token,$token,64,$kind,$status,$automatic?json_encode($automatic):null,$quality?json_encode($quality):null]);
    $media=load_media((int)db()->lastInsertId());
    if($source) file_put_contents(media_path($media,'source'),'invalid media to exercise safe failure');
    if($status==='done') {
        file_put_contents(media_path($media,'output'),'previous result '.$token);
        file_put_contents(media_path($media,'clean_thumb'),'previous thumbnail '.$token);
        sql('UPDATE media SET completed_at=UTC_TIMESTAMP(),output_bytes=? WHERE id=?',[filesize(media_path($media,'output')),$media['id']]);
    }
    $ownedFiles[]=$media;
    return load_media((int)$media['id']);
}
try {
    $uid=test_creator('owner'); $other=test_creator('other');
    sql('INSERT INTO batches(user_id,name,mask_json) VALUES(?,?,?)',[$uid,'Batch actions',json_encode(sample_mask())]);
    $bid=(int)db()->lastInsertId();
    $wait=test_media($bid,'video','ready');
    $prior=test_media($bid,'video','done',true,['automatic'=>true,'watermark'=>'not_detected']);
    $manual=test_media($bid,'image','done');
    $clean=test_media($bid,'image','done',true,['automatic'=>true,'watermark'=>'detected'],['status'=>'clear']);
    $final=test_media($bid,'image','done',true,['automatic'=>true,'watermark'=>'not_detected','finish_revision'=>AUTO_FINISH_REVISION]);
    $broken=test_media($bid,'image','failed',false);
    $partial=test_media($bid,null,'uploading',false);
    db()->beginTransaction();reserve_video($prior,$uid);settle_usage($prior['token'],true);db()->commit();
    check_finish(account_plan($uid)['remaining']===0,'Test account starts at daily limit');
    try {batch_autofinish($other,$bid);throw new RuntimeException('Ownership check missing');}
    catch (AppError $error) {check_finish($error->getCode()===404,'Other accounts cannot process this batch');}
    $snapshot=hash_file('sha256',media_path($prior,'output'));
    $result=batch_autofinish($uid,$bid);
    check_finish($result['queued']===2 && $result['waiting']===1 && $result['already_done']===2
        && $result['skipped']===1 && $result['blocked']===[['id'=>(int)$broken['id'],'reason'=>'The uploaded source is missing. Upload this file again.']],
        'One call queues manual and charged unresolved results, defers a new video, reports missing source, skips completed and incomplete files');
    $repeat=batch_autofinish($uid,$bid);
    check_finish($repeat['queued']===0 && $repeat['already_active']===2 && $repeat['waiting']===1,
        'Repeated clicks do not duplicate active jobs or consume more credits');
    check_finish(count(sql("SELECT id FROM jobs WHERE user_id=? AND JSON_EXTRACT(payload_json,'$.automatic')=true",[$uid])->fetchAll())===2,'Both queued files use automatic mode');
    cancel_jobs($uid,$bid,[(int)$manual['id']]);
    check_finish(load_media((int)$manual['id'])['status']==='done' && is_file(media_path($manual,'output')),'Cancel before render retains previous downloadable output');
    run_process([PHP_BINARY,ROOT.'/worker/queue.php','--batch='.$bid],120);
    $m=load_media((int)$prior['id']);
    $j=sql("SELECT status,error FROM jobs WHERE media_id=? ORDER BY id DESC LIMIT 1",[$prior['id']])->fetch();
    check_finish($j['status']==='failed' && $m['status']==='done' && hash_file('sha256',media_path($prior,'output'))===$snapshot,
        'A real failed refinement preserves the previous finished output and restores its metadata');
    check_finish(account_plan($uid)['used']===1 && account_plan($uid)['reserved']===0,'Charged retry and waiting video leave usage unchanged');
    check_finish(!public_batch_media($final)['auto_finish_eligible'] && public_batch_media($m)['auto_finish_eligible'],'Read response exposes authoritative automatic eligibility');

    sql('UPDATE users SET video_limit=2 WHERE id=?',[$other]);
    sql('INSERT INTO batches(user_id,name,mask_json) VALUES(?,?,?)',[$other,'One click for both videos',json_encode(sample_mask())]);
    $successfulBatch=(int)db()->lastInsertId();
    $videos=[test_media($successfulBatch,'video','ready'),test_media($successfulBatch,'video','ready')];
    $sample=media_path($videos[0],'source');
    run_process([cfg('ffmpeg'),'-v','error','-y','-f','lavfi','-i','testsrc2=size=160x90:rate=12:duration=1',
        '-c:v','libx264','-threads','2','-f','mp4',$sample],40);
    copy($sample,media_path($videos[1],'source'));
    foreach($videos as $v) sql("UPDATE media SET width=160,height=90,duration=1,mime='video/mp4',source_bytes=? WHERE id=?",[filesize($sample),$v['id']]);
    $socket=stream_socket_server('tcp://127.0.0.1:0');
    if(!$socket) throw new RuntimeException('Could not reserve development HTTP port');
    $address=stream_socket_get_name($socket,false);fclose($socket);
    $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $server=proc_open([PHP_BINARY,'-S',$address,'-t',ROOT.'/public'],[0=>['file',$null,'r'],1=>['file',$null,'w'],2=>['file',$null,'w']],$pipes,ROOT,null,['bypass_shell'=>true,'create_new_console'=>false]);
    $curl=curl_init();
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_TIMEOUT=>15,CURLOPT_NOPROXY=>'*']);
    $csrf='';
    $request=static function(string $uri,?array $body=null,int $expected=200) use ($address,$curl,&$csrf):array {
        curl_setopt_array($curl,[CURLOPT_URL=>'http://'.$address.'/'.$uri,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.$csrf]]);
        if($body===null)curl_setopt($curl,CURLOPT_HTTPGET,true);else curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body)]);
        $raw=curl_exec($curl);
        $status=curl_getinfo($curl,CURLINFO_HTTP_CODE);
        if($status!==$expected)throw new RuntimeException($uri.' '.$status.': '.substr((string)$raw,0,200));
        $data=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);
        $csrf=$data['csrf']??$csrf;
        return $data;
    };
    try{
        for($i=0;$i<100;$i++){if($ping=@stream_socket_client('tcp://'.$address,$errno,$message,.25)){fclose($ping);break;}usleep(50000);}
        $route='product-api.php?action=batch.autofinish';$args=['batch'=>$successfulBatch];
        $request('api.php?action=state');$request($route,$args,401);
        $request('api.php?action=login',['email'=>"finish-$tag-other@example.test",'password'=>$password]);
        $request($route,null,405);
        $token=$csrf;$csrf='invalid';$request($route,$args,403);$csrf=$token;
        $request($route,['batch'=>$bid],404);
        check_finish($request($route,$args)['queued']===2,'One authenticated HTTP POST queues two whole videos; anonymous, foreign batch, GET and invalid CSRF requests rejected');
        check_finish($request($route,$args)['already_active']===2,'Second HTTP POST leaves just two scheduled renders');
        foreach($videos as $v) run_process([PHP_BINARY,ROOT.'/worker/queue.php','--batch='.$successfulBatch],150);
        $read=$request('product-api.php?action=batch&id='.$successfulBatch);
        foreach($read['files'] as $file) {
            check_finish($file['status']==='done' && !$file['auto_finish_eligible'] && $file['automation']['automatic']
                && (int)$file['automation']['finish_revision']===AUTO_FINISH_REVISION && $file['output_bytes']>0,
                'Automatic render and credit-safe final state for video '.$file['id']);
        }
        $done=$request($route,$args);
        check_finish($done['already_done']===2 && $done['queued']===0 && (int)account_plan($other)['used']===2,'Click after both renders finish schedules no extra work or credits');
    } finally {
        if(is_resource($server)) {proc_terminate($server);proc_close($server);}
    }
} finally {
    if(db()->inTransaction()) db()->rollBack();
    foreach($ownedFiles as $media) {
        foreach(['source','output','thumb','clean_thumb','partial','preview','lock','live'] as $type) {
            $file=media_path($media,$type); if(is_file($file)) unlink($file);
        }
        sql('DELETE FROM usage_reservations WHERE media_token=?',[$media['token']]);
    }
    foreach($testUsers as $u) {
        $account=account_plan($u);
        foreach(array_keys($account['keys']) as $key) if(str_starts_with($key,'email:')||$key==='ip:'.identity_hash("test-$tag").':'.free_day()['key']) sql('DELETE FROM usage_counters WHERE scope_key=?',[$key]);
        sql('DELETE FROM users WHERE id=?',[$u]);
    }
}
