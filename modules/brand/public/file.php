<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require_once ROOT.'/app/cloud-media.php';
try {
    require ROOT.'/app/premium-files.php';$special=premium_file_request();$type=$_GET['type']??'asset';$temp=null;
    if($special){extract($special,EXTR_SKIP);}else{$u=require_user();$uid=(int)$u['id'];}
    if($special){}elseif($type==='backup') {
        $task=one("SELECT result FROM studio_tasks WHERE id=? AND user_id=? AND kind='backup' AND status='completed'",[(int)($_GET['id']??0),$uid])??fail('Backup not found.',404);$result=json_decode($task['result'],true);$path=storage($result['path']);$mime='application/zip';$name='watermark-studio-backup-'.(int)$_GET['id'].'.zip';$download=true;
    }elseif($type==='review'){
        $r=studio_review((int)($_GET['id']??0),$uid);if($r['job_status']!=='completed'||!$r['output_path'])fail('Review output not found.',404);$path=storage($r['output_path']);brand_cloud_restore_file((int)$r['owner_id'],(int)$r['job_id'],'output',$path);$ext=pathinfo($path,PATHINFO_EXTENSION);$mime=['png'=>'image/png','mp4'=>'video/mp4','mkv'=>'video/x-matroska'][$ext]??'application/octet-stream';$name=$r['name'].'.'.$ext;$download=isset($_GET['download']);
    }elseif($type==='zip'||$type==='batch') {
        require ROOT.'/app/zip.php';
        $ids=array_values(array_unique(array_filter(array_map('intval',explode(',',$_GET['ids']??'')))));if($type==='zip'&&(count($ids)<1||count($ids)>50))fail('Select up to 50 exports.');
        if($type==='batch'){$run=batch_run_state((int)($_GET['id']??0),$uid);if(!$run['download_ready'])fail('All batch exports must finish successfully before downloading together.',409);$ids=array_column($run['jobs'],'id');}
        $files=[];$bytes=0;foreach($ids as $id){$j=own('jobs',$id,$uid);if($j['status']!=='completed'||!$j['output_path'])fail('An export is not ready.');$path=storage($j['output_path']);brand_cloud_restore_file((int)$j['user_id'],(int)$j['id'],'output',$path);if(!is_file($path))fail('Export file is missing.',404);$bytes+=filesize($path);$files[]=[$path,'export-'.$id.'-'.pathinfo($j['name'],PATHINFO_FILENAME).'.'.pathinfo($path,PATHINFO_EXTENSION)];}
        if($bytes>3800000000)fail('Select fewer files to keep the ZIP under 3.8 GB.');
        session_write_close();if (function_exists('set_time_limit')) { set_time_limit(300); }$temp=storage('tmp/'.bin2hex(random_bytes(16)).'.zip');register_shutdown_function(static function()use($temp){if(is_file($temp))@unlink($temp);});make_zip($files,$temp);$path=$temp;$mime='application/zip';$name=$type==='batch'?'watermark-studio-batch-'.$run['id'].'.zip':'watermark-studio-exports.zip';$download=true;
    }elseif($type==='export') {
        $j=own('jobs',(int)($_GET['id']??0),$uid);if($j['status']!=='completed'||!$j['output_path'])fail('Export is not ready.',404);$path=storage($j['output_path']);brand_cloud_restore_file((int)$j['user_id'],(int)$j['id'],'output',$path);$ext=pathinfo($path,PATHINFO_EXTENSION);$mime=['png'=>'image/png','mp4'=>'video/mp4','mkv'=>'video/x-matroska'][$ext]??'application/octet-stream';$name=$j['name'].'.'.$ext;$download=isset($_GET['download']);
    }else {
        $a=own('assets',(int)($_GET['id']??0),$uid);$download=isset($_GET['download']);$thumb=isset($_GET['thumb'])&&$a['thumb'];$normalized=!$download&&!$thumb&&$a['kind']==='logo'&&!empty($a['render_path']);$path=storage($thumb?$a['thumb']:($normalized?$a['render_path']:$a['path']));$mime=$thumb?'image/jpeg':($normalized?'image/png':$a['mime']);$name=$a['name'];if(!$thumb&&!$normalized)brand_cloud_restore_file((int)$a['user_id'],(int)$a['id'],'source',$path);
    }
    if(!is_file($path))fail('File not found.',404);if(session_status()===PHP_SESSION_ACTIVE)session_write_close();if (function_exists('set_time_limit')) { set_time_limit(0); }
    header('Content-Type: '.$mime);header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.preg_replace('/[^a-zA-Z0-9_. -]/','_',$name).'"; filename*=UTF-8\'\''.rawurlencode($name));header('Accept-Ranges: bytes');
    $etag=$etag??hash('sha256',$path.'|'.filesize($path).'|'.filemtime($path));header('ETag: "'.$etag.'"');
    if(isset($_SERVER['HTTP_IF_RANGE'])&&$_SERVER['HTTP_IF_RANGE']!=='"'.$etag.'"')unset($_SERVER['HTTP_RANGE']);
    $size=filesize($path);$start=0;$end=$size-1;
    if(isset($_SERVER['HTTP_RANGE'])) {
        if(!preg_match('/^bytes=(\d*)-(\d*)$/D',$_SERVER['HTTP_RANGE'],$m)||($m[1]===''&&$m[2]==='')){header('Content-Range: bytes */'.$size);http_response_code(416);exit;}
        if($m[1]==='')$start=max(0,$size-(int)$m[2]);else{$start=(int)$m[1];if($m[2]!=='')$end=min($end,(int)$m[2]);}
        if($start>$end||$start>=$size){header('Content-Range: bytes */'.$size);http_response_code(416);exit;}
        http_response_code(206);header("Content-Range: bytes $start-$end/$size");
    }
    $length=(string)($end-$start+1);
    header('Content-Length: '.$length);if($_SERVER['REQUEST_METHOD']==='HEAD')exit;
    $fp=fopen($path,'rb');fseek($fp,$start);$remain=$end-$start+1;while($remain>0&&!connection_aborted()){$chunk=fread($fp,min(1024*1024,$remain));if($chunk===false||$chunk==='')break;echo $chunk;$remain-=strlen($chunk);flush();}fclose($fp);if($temp)@unlink($temp);
}catch(AppError $e){http_response_code($e->getCode()?:400);header('Content-Type: text/plain');echo $e->getMessage();}catch(Throwable $e){error_log((string)$e);http_response_code(500);echo 'Download failed.';}
