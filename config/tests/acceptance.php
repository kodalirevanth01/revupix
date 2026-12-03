<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$opts=getopt('',['root:','keep','reset-qa','existing']);
require ($opts['root']??dirname(__DIR__)).'/app/media.php';
if(isset($opts['reset-qa'])){
    $previous=sql('SELECT * FROM users')->fetchAll();
    foreach($previous as $u)if(!preg_match('/^qa-(?:other-)?[a-f0-9]{12}@example\.test$/',$u['email']))throw new RuntimeException('Refusing cleanup: this database contains a non-test account.');
    foreach($previous as $u){$rows=sql('SELECT m.* FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$u['id']])->fetchAll();foreach($rows as $m)foreach(['source','partial','thumb','output']as $type)@unlink(media_path($m,$type));sql('DELETE FROM users WHERE id=?',[$u['id']]);}
}
if(!isset($opts['existing'])&&(int)sql('SELECT COUNT(*) FROM users')->fetchColumn()!==0)throw new RuntimeException('Run first-install tests only on an empty database; use --existing to create isolated QA fixtures.');
$base='http://localhost/watermark-remover/public/';$checks=0;$ids=[];$jars=[];$artifacts=[];$passed=false;
function check(bool $condition,string $label):void{global $checks;if(!$condition)throw new RuntimeException('FAILED: '.$label);$checks++;echo "PASS $label\n";}
function client():array{global $jars;$jar=ROOT.'/storage/tmp/qa-'.bin2hex(random_bytes(8)).'.cookie';$jars[]=$jar;return ['jar'=>$jar,'csrf'=>''];}
function request(array &$client,string $action,?array $data=null,int $expected=200,string $query='',?string $raw=null,array $headers=[]):array{
    global $base;$ch=curl_init($base.'api.php?action='.$action.$query);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$client['jar'],CURLOPT_COOKIEJAR=>$client['jar'],CURLOPT_TIMEOUT=>180]);
    if($data!==null||$raw!==null){$headers[]='X-CSRF-Token: '.$client['csrf'];if($raw===null)$headers[]='Content-Type: application/json';curl_setopt($ch,CURLOPT_POST,true);curl_setopt($ch,CURLOPT_POSTFIELDS,$raw??json_encode($data));}
    curl_setopt($ch,CURLOPT_HTTPHEADER,$headers);$body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);unset($ch);
    $value=json_decode((string)$body,true);if($status!==$expected)throw new RuntimeException("$action expected $expected, received $status: ".substr((string)$body,0,500).$error);
    if(isset($value['csrf']))$client['csrf']=$value['csrf'];return $value??[];
}
function get_file(array &$client,string $path,int $expected=200,array $headers=[]):string{
    global $base;$ch=curl_init($base.$path);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$client['jar'],CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>180]);
    $result=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);check($status===$expected,'Download status '.$expected.' for '.strtok($path,'?'));return (string)$result;
}
function upload(array &$client,int $batch,string $path,string $name):int{
    $bytes=file_get_contents($path);$r=request($client,'upload.start',['batch'=>$batch,'name'=>$name,'size'=>strlen($bytes)]);$id=$r['id'];$half=(int)ceil(strlen($bytes)/2);
    request($client,'upload.chunk',null,200,'&id='.$id,substr($bytes,0,$half),['Content-Type: application/octet-stream','X-Upload-Offset: 0']);
    $resume=request($client,'upload.start',['batch'=>$batch,'name'=>$name,'size'=>strlen($bytes)]);check($resume['id']===$id && $resume['offset']===$half,'Resumable upload keeps ID and offset');
    request($client,'upload.chunk',null,409,'&id='.$id,substr($bytes,0,10),['Content-Type: application/octet-stream','X-Upload-Offset: 0']);
    request($client,'upload.chunk',null,200,'&id='.$id,substr($bytes,$half),['Content-Type: application/octet-stream','X-Upload-Offset: '.$half]);
    request($client,'upload.finish',['id'=>$id]);return $id;
}
try{
    $admin=client();$other=client();$guest=client();$initial=request($admin,'state');
    $key=bin2hex(random_bytes(6));$password='Qa!'.bin2hex(random_bytes(12));$email='qa-'.$key.'@example.test';
    if(isset($opts['existing'])){
        sql("INSERT INTO users(name,email,password,role) VALUES(?,?,?,'admin')",['QA Administrator',$email,password_hash($password,PASSWORD_DEFAULT)]);
        $ids[]=(int)db()->lastInsertId();request($admin,'login',['email'=>$email,'password'=>$password]);
    }else{check($initial['setup']===true,'Fresh localhost setup');request($admin,'setup',['name'=>'QA Administrator','email'=>$email,'password'=>$password]);}
    $state=request($admin,'state');if(!isset($opts['existing']))$ids[]=$state['user']['id'];
    check($state['user']['role']==='admin','Administrator authentication');
    request($admin,'setup',['name'=>'Blocked','email'=>'blocked@example.test','password'=>$password],409);check(true,'First-account setup closes');
    $bad=$admin;$bad['csrf']='wrong';request($bad,'batch.create',['name'=>'Blocked'],403);check(true,'CSRF rejection');
    request($admin,'user.create',['name'=>'QA Second User','email'=>'qa-other-'.$key.'@example.test','password'=>$password]);
    request($other,'state');request($other,'login',['email'=>'qa-other-'.$key.'@example.test','password'=>$password]);$otherState=request($other,'state');$ids[]=$otherState['user']['id'];
    request($other,'users',null,403);check(true,'Non-administrator access blocked');
    $bid=request($admin,'batch.create',['name'=>'Sample video and image verification'])['id'];
    request($other,'batch',null,404,'&id='.$bid);request($other,'mask',['batch'=>$bid,'mask'=>sample_mask()],404);check(true,'Cross-account batch access blocked');
    request($admin,'mask',['batch'=>$bid,'mask'=>['x'=>.95,'y'=>.95,'w'=>.2,'h'=>.2]],400);check(true,'Out-of-bounds mask rejected');
    request($admin,'mask',['batch'=>$bid,'mask'=>sample_mask()]);
    $sample='D:/Kestra/Freelancer_working_on_laptop_628754d9_1080p.mp4';
    $video=upload($admin,$bid,$sample,basename($sample));$source=own_media($video,$ids[0]);
    check(hash_file('sha256',$sample)===hash_file('sha256',media_path($source,'source')),'Original sample unchanged');
    $imagePath=ROOT.'/storage/tmp/qa-'.$key.'.png';$artifacts[]=$imagePath;
    $im=imagecreatetruecolor(640,360);$bg=imagecolorallocate($im,30,120,100);imagefill($im,0,0,$bg);$white=imagecolorallocate($im,255,255,255);imagefilledrectangle($im,560,310,605,340,$white);imagepng($im,$imagePath);imagedestroy($im);
    $image=upload($admin,$bid,$imagePath,'Synthetic watermark.png');
    request($admin,'mask',['batch'=>$bid,'id'=>$image,'mask'=>['x'=>.86,'y'=>.84,'w'=>.1,'h'=>.12]]);check(true,'Per-file mask saved');
    request($other,'upload.finish',['id'=>$video],404);get_file($other,'file.php?id='.$video.'&type=source',404);get_file($guest,'file.php?id='.$video.'&type=source',401);check(true,'Media ownership and unauthenticated access blocked');
    $wrong=request($admin,'upload.start',['batch'=>$bid,'name'=>'invalid.mp4','size'=>strlen('This is not a video!!')])['id'];
    request($admin,'upload.chunk',null,200,'&id='.$wrong,'This is not a video!!',['Content-Type: application/octet-stream','X-Upload-Offset: 0']);
    request($admin,'upload.finish',['id'=>$wrong],400);request($admin,'media.delete',['id'=>$wrong]);check(true,'Invalid media rejected and removable');
    $q=request($admin,'queue',['batch'=>$bid]);check($q['queued']===2,'Mixed image and video batch queued');
    request($admin,'mask',['batch'=>$bid,'mask'=>sample_mask()],400);check(true,'Editing queued masks blocked');
    request($admin,'cancel',['batch'=>$bid]);$r=request($admin,'batch',null,200,'&id='.$bid);check(count(array_filter($r['files'],fn($m)=>$m['status']==='canceled'))===2,'Batch cancellation');
    request($admin,'queue',['batch'=>$bid]);
    run_process([cfg('php'),ROOT.'/worker/queue.php','--batch='.$bid],180);run_process([cfg('php'),ROOT.'/worker/queue.php','--batch='.$bid],180);
    $r=request($admin,'batch',null,200,'&id='.$bid);check(count(array_filter($r['files'],fn($m)=>$m['status']==='done'))===2,'Worker completes image and video');
    $vm=own_media($video,$ids[0]);$ip=own_media($image,$ids[0]);$info=probe_media(media_path($vm,'output'));
    check($info['width']===1080&&$info['height']===1920&&abs($info['duration']-3)<.1,'Processed sample keeps dimensions and duration');
    $probe=json_decode(run_process([cfg('ffprobe'),'-v','error','-show_streams','-of','json',media_path($vm,'output')]),true);
    check(count(array_filter($probe['streams'],fn($s)=>$s['codec_type']==='audio'))===1,'Processed video retains audio');
    $clean=imagecreatefrompng(media_path($ip,'output'));$pixel=imagecolorat($clean,580,325);imagedestroy($clean);
    $r=($pixel>>16)&255;$g=($pixel>>8)&255;$b=$pixel&255;
    check(abs($r-30)<30&&abs($g-120)<30&&abs($b-100)<30,'Image watermark region reconstructed from background');
    $range=get_file($admin,'file.php?id='.$video.'&type=output',206,['Range: bytes=10-109']);check(strlen($range)===100,'Video byte ranges');
    get_file($admin,'file.php?id='.$video.'&type=output',416,['Range: bytes=999999999-']);
    $download=get_file($admin,'file.php?id='.$image.'&type=output&download=1');check(hash('sha256',$download)===hash_file('sha256',media_path($ip,'output')),'Individual download matches output');
    $zip=get_file($admin,'download.php?batch='.$bid);$zipPath=ROOT.'/storage/tmp/qa-'.$key.'.zip';$artifacts[]=$zipPath;file_put_contents($zipPath,$zip);
    $zipResult=run_process([cfg('python'),'-c','import sys,zipfile; z=zipfile.ZipFile(sys.argv[1]); assert len(z.namelist())==2; assert z.testzip() is None; print("OK")',$zipPath]);check(trim($zipResult)==='OK','ZIP archive contents and CRCs');
    request($admin,'user.toggle',['id'=>$ids[1]]);request($other,'batch.create',['name'=>'Blocked'],401);check(true,'Disabling account invalidates session');request($admin,'user.toggle',['id'=>$ids[1]]);
    $private=['../config/local.php','../storage/worker.lock','../app/bootstrap.php','../database/schema.sql','../tests/acceptance.php','../start-worker.cmd'];
    foreach($private as $path)get_file($guest,$path,403);
    check(true,'Apache blocks all private application paths');
    if(isset($opts['keep'])){
        $fixture=['ids'=>$ids,'batch'=>$bid,'video'=>$video,'image'=>$image,'email'=>$email,'password'=>$password,'jars'=>$jars,'artifacts'=>$artifacts];
        file_put_contents(ROOT.'/storage/tmp/qa-session.json',json_encode($fixture));echo "Temporary QA fixture retained for UI inspection.\n";
    }
    $passed=true;echo "ALL $checks CHECKS PASSED\n";
}finally{
    if(!isset($opts['keep'])||!$passed){
        foreach($ids as $id){$rows=sql('SELECT m.* FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$id])->fetchAll();foreach($rows as $m)foreach(['source','partial','thumb','output']as $type)@unlink(media_path($m,$type));sql("DELETE FROM users WHERE id=? AND email LIKE 'qa-%@example.test'",[$id]);}
        foreach(array_merge($jars,$artifacts)as $file)@unlink($file);
    }
}
