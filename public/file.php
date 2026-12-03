<?php
declare(strict_types=1);
require __DIR__.'/../app/product.php';
try {
    $u=user();$m=own_media((int)($_GET['id']??0),(int)$u['id']);$type=$_GET['type']??'thumb';
    if(!in_array($type,['source','output','thumb','preview','clean_thumb','live'],true))fail('File not found.',404);
    if($m['expired_at'])fail('This file was removed by the retention policy. Upload it again to process it.',410);
    if($type==='preview'&&!$m['preview_at'])fail('Generate a short preview first.',404);
    if(in_array($type,['output','clean_thumb'],true)&&$m['status']!=='done')fail('This result is not ready.',404);
    $path=media_path($m,$type);if(!is_file($path)&&in_array($type,['source','output'],true)){require_once __DIR__.'/../app/cloud-storage.php';if(session_status()===PHP_SESSION_ACTIVE)session_write_close();if(function_exists('set_time_limit'))set_time_limit(0);cloud_storage_restore((int)$u['id'],'cleanup',(int)$m['id'],$type);clearstatcache(true,$path);}if(!is_file($path))fail('File not found.',404);
    session_write_close();if (function_exists('set_time_limit')) { set_time_limit(0); }$size=filesize($path);$start=0;$end=$size-1;
    $mime=in_array($type,['thumb','clean_thumb','live'],true)?'image/jpeg':(in_array($type,['output','preview'],true)?($m['kind']==='video'?'video/mp4':'image/png'):$m['mime']);
    header('Content-Type: '.$mime);header('Accept-Ranges: bytes');
    if(isset($_GET['download'])){$ext=$type==='output'?($m['kind']==='video'?'mp4':'png'):pathinfo($m['name'],PATHINFO_EXTENSION);$name=$type==='output'?output_filename($m):$m['name'];header("Content-Disposition: attachment; filename=\"download.$ext\"; filename*=UTF-8''".rawurlencode($name));}
    if(isset($_SERVER['HTTP_RANGE'])){
        if(!preg_match('/^bytes=(\d*)-(\d*)$/',$_SERVER['HTTP_RANGE'],$parts)||($parts[1]===''&&$parts[2]==='')){header('Content-Range: bytes */'.$size);http_response_code(416);exit;}
        if($parts[1]===''){$start=max(0,$size-(int)$parts[2]);}else{$start=(int)$parts[1];if($parts[2]!=='')$end=min($end,(int)$parts[2]);}
        if($start>$end||$start>=$size){header('Content-Range: bytes */'.$size);http_response_code(416);exit;}
        http_response_code(206);header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: '.($end-$start+1));$fp=fopen($path,'rb');fseek($fp,$start);$left=$end-$start+1;
    while($left>0&&!connection_aborted()){$buffer=fread($fp,min(1048576,$left));if($buffer===false||$buffer==='')break;echo $buffer;$left-=strlen($buffer);}
    fclose($fp);
}catch(Throwable $e){http_response_code($e instanceof AppError?($e->getCode()?:400):500);header('Content-Type: text/plain');echo $e instanceof AppError?$e->getMessage():'Could not read this file.';}
