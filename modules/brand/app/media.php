<?php
declare(strict_types=1);
function run_process(array $args,int $timeout=90,?callable $heartbeat=null): array {
    $program=$args[0]??null;
    if(!is_string($program)||$program===''||!is_file($program)||(PHP_OS_FAMILY!=='Windows'&&!is_executable($program))){
        error_log('Brand media engine executable missing or not executable: '.(is_string($program)?$program:'(unset)'));
        fail('The branding media engine is not configured. Ask the owner to check Processing setup (FFmpeg, FFprobe and Python).',503);
    }
    foreach(['proc_open','proc_get_status','proc_terminate','proc_close'] as $fn)if(!function_exists($fn)){error_log('Brand media engine: unavailable PHP function '.$fn);fail('The server cannot launch the branding media engine. Ask the owner to check PHP process permissions.',503);}
    $base=storage('tmp/process-'.bin2hex(random_bytes(12)));$outFile=$base.'.out';$errFile=$base.'.err';$p=null;
    if(!is_dir(dirname($base))||!is_writable(dirname($base)))fail('The branding media temporary directory is not writable. Ask the owner to check storage permissions.',503);
    try{
        $p=@proc_open($args,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',$outFile,'w'],2=>['file',$errFile,'w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($p)){error_log('Brand media engine could not launch '.basename($program));fail('The server could not start the branding media engine. Ask the owner to check the executable and PHP permissions.',503);}
        $start=microtime(true);$exit=-1;$beat=0;$timedOut=false;
        do{if($heartbeat&&time()>$beat){$heartbeat();$beat=time();}$state=proc_get_status($p);if(!$state['running']){$exit=$state['exitcode'];break;}if(microtime(true)-$start>$timeout){$timedOut=true;proc_terminate($p);break;}usleep(50000);}while(true);
        $closed=proc_close($p);$p=null;if($exit<0)$exit=$closed;if($timedOut)$exit=124;
        $out=(string)@file_get_contents($outFile);$err=(string)@file_get_contents($errFile).($timedOut?' Process timed out.':'');
        // Preserve nonzero codec/encoder results for callers that probe optional hardware.
        if($exit===126||$exit===127){error_log('Brand media engine launch failed: '.basename($program).' exit='.$exit.' '.substr($err,0,2000));fail('The configured media executable could not start. Ask the owner to check its installation and required libraries.',503);}
        if($exit!==0)error_log('Brand media engine '.basename($program).' exit='.$exit.' '.substr($err,0,2000));
        return [$exit,$out,$err];
    }finally{if(is_resource($p)){proc_terminate($p);proc_close($p);}@unlink($outFile);@unlink($errFile);}
}

function probe(string $path): array {
    [$code,$out]=run_process([cfg('ffprobe'),'-v','error','-show_streams','-show_format','-of','json',$path],30);
    if($code!==0) fail('This media file could not be read. Try PNG, JPEG, WebP, MP4, MOV, WebM or MKV.');
    $data=json_decode($out,true); $video=null;
    foreach($data['streams']??[] as $s) if(($s['codec_type']??'')==='video'&&empty($s['disposition']['attached_pic'])) {$video=$s;break;}
    if(!$video) fail('The uploaded file does not contain an image or video stream.');
    $w=(int)$video['width'];$h=(int)$video['height'];
    $rotation=(int)($video['tags']['rotate']??0); foreach($video['side_data_list']??[] as $side) $rotation=(int)($side['rotation']??$rotation);
    if(abs($rotation)%180===90) [$w,$h]=[$h,$w];
    if($w<1||$h<1||$w*$h>50000000) fail('Media must be at most 50 megapixels.');
    $rate=explode('/',$video['avg_frame_rate']??$video['r_frame_rate']??'0/1');$fps=(float)($rate[1]??1)>0?(float)$rate[0]/(float)($rate[1]??1):0;
    $audio=[];foreach($data['streams']??[] as $s)if(($s['codec_type']??'')==='audio')$audio[]=['codec'=>$s['codec_name']??'unknown','channels'=>(int)($s['channels']??0),'sample_rate'=>(int)($s['sample_rate']??0),'bit_rate'=>(int)($s['bit_rate']??0)];
    return ['width'=>$w,'height'=>$h,'duration'=>(float)($data['format']['duration']??$video['duration']??0),'metadata'=>['codec'=>$video['codec_name']??'unknown','fps'=>round($fps,5),'pixel_format'=>$video['pix_fmt']??'unknown','bit_rate'=>(int)($data['format']['bit_rate']??0),'audio'=>$audio,'has_alpha'=>str_contains($video['pix_fmt']??'','a'),'rotation'=>$rotation]];
}
function register_asset(string $path,string $name,string $kind,int $uid,string $mime): array {
    $prepared=null;$created=[];$ownTransaction=!db()->inTransaction();if($ownTransaction)db()->beginTransaction();$commitAttempted=false;try{if($kind==='logo'&&in_array($mime,['image/gif','image/webp'],true)){$rel='uploads/'.bin2hex(random_bytes(16)).'.png';$created[]=$rel;$r=premium_python(['action'=>'animation','source'=>storage($path),'output'=>storage($rel)]);if($r['animated'])$prepared=$rel;else @unlink(storage($rel));}
    $info=probe(storage($prepared??$path));$animated=$kind==='logo'&&($prepared||str_starts_with($mime,'video/'));if($animated){if($info['duration']>60){if($prepared)@unlink(storage($prepared));fail('Animated logos must be 60 seconds or less.');}$info['metadata']['animated']=true;$info['metadata']['animation_duration']=$prepared?($r['duration']??$info['duration']):$info['duration'];if($prepared){$animationPath='uploads/'.bin2hex(random_bytes(16)).'.mkv';$created[]=$animationPath;[$animationCode]=run_process([cfg('ffmpeg'),'-v','error','-y','-i',storage($prepared),'-t',(string)$r['duration'],'-c:v','ffv1','-pix_fmt','bgra',storage($animationPath)],60);if($animationCode){@unlink(storage($prepared));@unlink(storage($animationPath));fail('Could not prepare animated logo.');}$info['metadata']['animated_path']=$animationPath;}}
    if($kind!=='video') $info['duration']=0;
    if($info['duration']>21600) fail('Videos must be six hours or shorter.');
    $thumb='uploads/'.bin2hex(random_bytes(16)).'.jpg';$created[]=$thumb;
    [$exit]=run_process([cfg('ffmpeg'),'-hide_banner','-loglevel','error','-y','-i',storage($prepared??$path),'-frames:v','1','-vf','scale=640:640:force_original_aspect_ratio=decrease','-q:v','3',storage($thumb)],60);
    if($exit!==0||!is_file(storage($thumb))||filesize(storage($thumb))<1){fail('Could not generate a media thumbnail. Check the video format or ask the owner to inspect FFmpeg and storage.',422);}
    $renderPath=$prepared;
    if($kind==='logo'&&!$prepared){
        $renderPath='uploads/'.bin2hex(random_bytes(16)).'.png';$created[]=$renderPath;
        [$normalized,,$normalizeError]=run_process([cfg('ffmpeg'),'-hide_banner','-loglevel','error','-y','-i',storage($path),'-frames:v','1','-map_metadata','-1','-pix_fmt','rgba',storage($renderPath)],60);
        if($normalized!==0||!is_file(storage($renderPath))||filesize(storage($renderPath))<1){if($thumb)@unlink(storage($thumb));@unlink(storage($renderPath));fail('This logo could not be prepared for rendering.');}
        $info['metadata']['normalized']=true;
    }
    query('INSERT INTO assets(user_id,name,kind,path,thumb,mime,width,height,duration,bytes,metadata,render_path) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$uid,mb_substr($name,0,255),$kind,$path,$thumb,$mime,$info['width'],$info['height'],$info['duration'],filesize(storage($path)),json_encode($info['metadata']),$renderPath]);
    $assetId=(int)db()->lastInsertId();if(setting('schema_version')==='5')query('INSERT INTO asset_hashes(asset_id,sha256) VALUES(?,?)',[$assetId,hash_file('sha256',storage($path))]);
    $asset=own('assets',$assetId,$uid);if($ownTransaction){$commitAttempted=true;db()->commit();}return $asset;
    }catch(Throwable $error){$rolledBack=false;if($ownTransaction){try{if(db()->inTransaction())$rolledBack=db()->rollBack();}catch(Throwable $ignored){error_log('Brand asset rollback could not be confirmed.');}}if(!$commitAttempted||$rolledBack)foreach(array_unique($created) as $derived)@unlink(storage($derived));throw $error;}
}
function accept_upload(array $file,string $kind,int $uid): array {
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) fail('Upload failed. Choose a file within the '.upload_limit_mb().' MB limit.');
    if($file['size']>cfg('max_upload_mb',512)*1024*1024) fail('File exceeds the upload size limit.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif','video/mp4'=>'mp4','video/quicktime'=>'mov','video/webm'=>'webm','video/x-matroska'=>'mkv','video/x-msvideo'=>'avi'];
    if(!isset($types[$mime])) fail('Unsupported file. Use PNG, JPEG, WebP, MP4, MOV, WebM, MKV or AVI.');
    $image=str_starts_with($mime,'image/');
    
    $kind=$kind==='logo'?'logo':($image?'image':'video');
    $duplicate=premium_duplicate($file['tmp_name'],$kind,$uid);if($duplicate)return $duplicate;premium_quota($uid,(int)$file['size']);
    $relative='uploads/'.bin2hex(random_bytes(20)).'.'.$types[$mime];
    if(!move_uploaded_file($file['tmp_name'],storage($relative))) fail('Could not store the upload.',500);
    try{return register_asset($relative,basename($file['name']),$kind,$uid,$mime);}catch(Throwable $e){@unlink(storage($relative));throw $e;}
}
function seed_demo(int $uid): ?int {
    $assets=[];
    foreach(['alpine-dusk.png'=>['image','Alpine dusk.png'],'studio-mark.png'=>['logo','Studio mark.png'],'signature.png'=>['logo','Signature.png'],'alpine-motion.mp4'=>['video','Alpine motion.mp4']] as $f=>[$kind,$name]) {
        if(!is_file(ROOT.'/samples/'.$f))continue;
        $path='uploads/'.bin2hex(random_bytes(16)).'.'.pathinfo($f,PATHINFO_EXTENSION);copy(ROOT.'/samples/'.$f,storage($path));
        $assets[$f]=register_asset($path,$name,$kind,$uid,$kind==='video'?'video/mp4':'image/png');
    }
    if(!isset($assets['alpine-dusk.png'],$assets['studio-mark.png'],$assets['signature.png']))return null;
    $layers=validate_layers([
        ['asset_id'=>$assets['studio-mark.png']['id'],'name'=>'Studio mark','x'=>.82,'y'=>.86,'width'=>.23,'opacity'=>.9],
        ['asset_id'=>$assets['signature.png']['id'],'name'=>'Signature','x'=>.14,'y'=>.12,'width'=>.19,'opacity'=>.8],
    ],$uid);
    query('INSERT INTO projects(user_id,asset_id,name,layers) VALUES(?,?,?,?)',[$uid,$assets['alpine-dusk.png']['id'],'Alpine collection',json_encode($layers)]);
    $id=(int)db()->lastInsertId();
    query('INSERT INTO presets(user_id,name,layers) VALUES(?,?,?)',[$uid,'Studio essentials',json_encode($layers)]);
    return $id;
}
