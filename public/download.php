<?php
declare(strict_types=1);
require __DIR__.'/../app/product.php';
$manifest=null;$target=null;
try {
    $u=user();$b=own_batch((int)($_GET['batch']??0),(int)$u['id']);
    $rows=sql("SELECT m.*,b.options_json AS batch_options FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.batch_id=? AND m.status='done' ORDER BY m.id",[$b['id']])->fetchAll();
    if(!$rows)fail('No finished files to download.');
    $entries=[];foreach($rows as $m){$path=media_path($m,'output');if(!is_file($path)){require_once __DIR__.'/../app/cloud-storage.php';if(session_status()===PHP_SESSION_ACTIVE)session_write_close();if(function_exists('set_time_limit'))set_time_limit(0);cloud_storage_restore((int)$u['id'],'cleanup',(int)$m['id'],'output');clearstatcache(true,$path);}if(!is_file($path))fail('An output is missing. Reprocess the file.');$entries[]=['path'=>$path,'name'=>$m['id'].'_'.output_filename($m)];}
    session_write_close();if (function_exists('set_time_limit')) { set_time_limit(0); }$key=bin2hex(random_bytes(16));$manifest=ROOT.'/storage/tmp/'.$key.'.json';$target=ROOT.'/storage/tmp/'.$key.'.zip';
    file_put_contents($manifest,json_encode($entries,JSON_UNESCAPED_UNICODE));
    run_process([cfg('python'),ROOT.'/bin/media_tools.py','archive',$manifest,$target],3600);
    header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="watermark-remover-batch-'.$b['id'].'.zip"');header('Content-Length: '.filesize($target));
    $fp=fopen($target,'rb');while(!feof($fp)&&!connection_aborted())echo fread($fp,1048576);fclose($fp);
}catch(Throwable $e){http_response_code($e instanceof AppError?($e->getCode()?:400):500);header('Content-Type: text/plain');echo $e instanceof AppError?$e->getMessage():'Could not create this download. Try individual files.';error_log($e->getMessage());}
finally{if($manifest)@unlink($manifest);if($target)@unlink($target);}
