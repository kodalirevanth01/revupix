<?php
declare(strict_types=1);
require_once __DIR__.'/cloud-media.php';
function premium_file_request():?array {
    $type=$_GET['type']??'';
    if($type==='client'){
        require_once ROOT.'/app/client-review.php';$link=client_access((string)($_GET['token']??''));$jobs=client_jobs($link);$job=null;foreach($jobs as $j)if((int)$j['id']===(int)($_GET['id']??0))$job=$j;if(!$job)fail('Review media not found.',404);if(isset($_GET['download'])&&!$link['allow_download'])fail('Downloads are disabled for this review.',403);$path=storage($job['path']);brand_cloud_restore_file((int)$link['user_id'],(int)$job['id'],'output',$path);return ['path'=>$path,'name'=>$job['name'].'.mp4','mime'=>'video/mp4','download'=>isset($_GET['download'])];
    }
    if($type==='archive'){
        $u=require_user();$a=one('SELECT * FROM export_archives WHERE id=? AND user_id=? AND expires_at>UTC_TIMESTAMP() AND path IS NOT NULL',[(int)($_GET['id']??0),$u['id']])??fail('Archive is unavailable or expired.',404);return ['path'=>storage($a['path']),'name'=>'watermark-studio-archive-'.$a['id'].'.zip','mime'=>'application/zip','download'=>true,'etag'=>$a['sha256']];
    }
    if($type==='team'){
        require_once ROOT.'/app/premium-teams.php';$u=require_user();$p=premium_publication((int)($_GET['publication']??0),(int)$u['id']);$id=(int)($_GET['id']??0);if(!in_array($id,array_map('intval',$p['definition']['asset_ids']),true))fail('Shared media not found.',404);$a=own('assets',$id,(int)$p['publisher_id']);$thumb=isset($_GET['thumb'])&&$a['thumb'];$normalized=$a['kind']==='logo'&&$a['render_path'];$path=storage($thumb?$a['thumb']:($normalized?$a['render_path']:$a['path']));if(!$thumb&&!$normalized)brand_cloud_restore_file((int)$p['publisher_id'],(int)$a['id'],'source',$path);return ['path'=>$path,'name'=>$a['name'],'mime'=>$thumb?'image/jpeg':($normalized?'image/png':$a['mime']),'download'=>false];
    }
    return null;
}
