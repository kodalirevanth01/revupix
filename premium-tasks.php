<?php
declare(strict_types=1);
function premium_task_process(array $task):?array {
    $id=(int)$task['id'];$uid=(int)$task['user_id'];$in=json_decode($task['input'],true);$GLOBALS['premium_task_id']=$id;
    if($task['kind']==='drive_upload'){require_once ROOT.'/app/google-drive.php';return drive_upload($task);}
    if($task['kind']==='analyze'){$a=own('assets',(int)$in['asset_id'],$uid);$r=premium_python(['action'=>'analyze','source'=>storage($a['path']),'duration'=>$a['duration']],300);query('INSERT INTO media_analysis(asset_id,result) VALUES(?,?) ON DUPLICATE KEY UPDATE result=VALUES(result),created_at=UTC_TIMESTAMP()',[$a['id'],json_encode($r)]);return ['asset_id'=>$a['id']]+$r;}
    if($task['kind']==='archive'){
        $a=one('SELECT * FROM export_archives WHERE id=? AND user_id=?',[$in['archive_id'],$uid])??fail('Archive no longer exists.');$files=[];$bytes=0;
        foreach(json_decode($a['job_ids'],true) as $jid){$j=own('jobs',(int)$jid,$uid);if($j['status']!=='completed'||!$j['output_path'])fail('Export is no longer available.');$path=storage($j['output_path']);$bytes+=filesize($path);$files[]=[$path,'export-'.$jid.'-'.pathinfo($j['name'],PATHINFO_FILENAME).'.'.pathinfo($path,PATHINFO_EXTENSION)];}
        premium_quota($uid,$bytes);$rel='tmp/archive-'.$a['id'].'-'.bin2hex(random_bytes(8)).'.zip';$r=premium_python(['action'=>'zip','files'=>$files,'output'=>storage($rel)],86400);
        query('UPDATE export_archives SET path=?,bytes=?,sha256=? WHERE id=?',[$rel,$r['bytes'],$r['sha256'],$a['id']]);premium_notify($uid,'Your ZIP64 archive #'.$a['id'].' is ready to download.');return ['archive_id'=>$a['id'],'bytes'=>$r['bytes'],'zip64'=>true];
    }
    if($task['kind']==='quality'){
        $j=own('jobs',(int)$in['job_id'],$uid);if($j['status']!=='completed')fail('Export is not ready.');$meta=json_decode($j['output_metadata'],true);$layers=json_decode($j['layers'],true);$qr=[];$checks=[];
        foreach($layers as $l){if(!$l['visible'])continue;$logo=own('assets',(int)$l['asset_id'],$uid);$generator=json_decode($logo['metadata'],true)['generator']??null;if(($generator['type']??'')==='qr')$qr[]=$generator['text'];
            $positions=($l['keyframes']??[])?:[['x'=>$l['x'],'y'=>$l['y'],'scale'=>1]];$clipped=false;foreach($positions as $p){$r=deg2rad($l['rotation']);$width=$l['width']*$p['scale'];$height=$width*$logo['height']/$logo['width'];$padding=($l['plate']==='none'?0:$l['padding'])*$width;$halfW=(abs(cos($r))*($width+2*$padding)+abs(sin($r))*($height+2*$padding))/2;$halfH=(abs(sin($r))*($width+2*$padding)+abs(cos($r))*($height+2*$padding))*$meta['width']/$meta['height']/2;if($p['x']-$halfW<0||$p['x']+$halfW>1||$p['y']-$halfH<0||$p['y']+$halfH>1)$clipped=true;}
            $checks[]=['check'=>'Bounds: '.$l['name'],'status'=>$clipped?'warning':'pass','detail'=>$clipped?'Layer can cross the frame edge. Review rotation, position and animation.':'Checked layer bounds and keyframes.'];
        }
        $r=premium_python(['action'=>'quality','source'=>storage($j['output_path']),'duration'=>$meta['duration'],'qr'=>$qr],600);$r['checks']=array_merge([['check'=>'Dimensions, duration and audio','status'=>'pass','detail'=>'Validated by the export engine before marking complete.']],$checks,$r['checks']);$meta['quality_report']=$r;query('UPDATE jobs SET output_metadata=? WHERE id=?',[json_encode($meta),$j['id']]);return ['job_id'=>$j['id']]+$r;
    }
    if($task['kind']==='duplicates'){$groups=[];foreach(query('SELECT id,path,name,bytes FROM assets WHERE user_id=? AND trashed_at IS NULL',[$uid])->fetchAll() as $a){$hash=hash_file('sha256',storage($a['path']));query('INSERT INTO asset_hashes(asset_id,sha256) VALUES(?,?) ON DUPLICATE KEY UPDATE sha256=VALUES(sha256)',[$a['id'],$hash]);unset($a['path']);$groups[$hash][]=$a;}return ['groups'=>array_values(array_filter($groups,fn($g)=>count($g)>1))];}
    if(in_array($task['kind'],['cloud_import','cloud_export','translate'],true)){require_once ROOT.'/app/premium-integrations.php';return premium_integration_task($task);}
    return null;
}
function premium_finished(array $job):void {
    $j=one('SELECT status FROM jobs WHERE id=?',[$job['id']]);if(!$j)return;$status=$j['status'];$uid=(int)$job['user_id'];premium_notify($uid,'Export #'.$job['id'].' '.$status.': '.$job['name']);
    // Every completed export receives a check, including batches larger than the interactive task limit.
    if($status==='completed')query("INSERT INTO studio_tasks(user_id,kind,input) VALUES(?,'quality',?)",[$uid,json_encode(['job_id'=>(int)$job['id']])]);
    if(!premium_preferences($uid)['external_enabled'])return;
    if($status==='completed'){require_once ROOT.'/app/google-drive.php';$drive=drive_item($uid);if(!empty($drive['definition']['connected'])&&!empty($drive['definition']['auto_upload']))try{drive_queue($uid,(int)$job['id'],true);}catch(Throwable $e){premium_notify($uid,'Google Drive auto-save could not be queued for export #'.$job['id'].'. Open Google Drive to retry.');}}
    foreach(query("SELECT id,definition FROM premium_items WHERE user_id=? AND kind='webhook'",[$uid])->fetchAll() as $r){$d=json_decode($r['definition'],true);if(empty($d['enabled']))continue;$payload=['event'=>'export.'.$status,'job_id'=>(int)$job['id'],'name'=>$job['name'],'at'=>gmdate('c')];query('INSERT IGNORE INTO webhook_deliveries(item_id,event_key,payload) VALUES(?,?,?)',[$r['id'],'job-'.$job['id'].'-'.$status.'-'.($job['attempts']??0),json_encode($payload)]);}
}
function premium_maintenance():void {
    if((int)setting('premium_maintenance_at','0')>time()-60)return;set_setting('premium_maintenance_at',(string)time());
    foreach(query('SELECT user_id FROM premium_preferences')->fetchAll() as $row){$uid=(int)$row['user_id'];$p=premium_preferences($uid);
        if($p['retention_days']>0&&(int)platform_setting('product_version',0)<8){$cut=gmdate('Y-m-d H:i:s',time()-86400*$p['retention_days']);$ids=array_column(query("SELECT id FROM jobs WHERE user_id=? AND trashed_at IS NULL AND status IN ('completed','failed','cancelled') AND finished_at<? LIMIT 100",[$uid,$cut])->fetchAll(),'id');if($ids)premium_trash('jobs',$ids,$uid);}
        if($p['trash_days']>0){$cut=gmdate('Y-m-d H:i:s',time()-86400*$p['trash_days']);foreach(query('SELECT id FROM recycle_bin WHERE user_id=? AND deleted_at<? LIMIT 100',[$uid,$cut])->fetchAll() as $r)try{premium_purge((int)$r['id'],$uid);}catch(Throwable $e){error_log('Trash purge: '.$e->getMessage());}}
    }
    foreach(query('SELECT * FROM export_archives WHERE expires_at<UTC_TIMESTAMP() AND path IS NOT NULL')->fetchAll() as $a){if(is_file(storage($a['path']))&&!unlink(storage($a['path'])))continue;query('UPDATE export_archives SET path=NULL,bytes=0 WHERE id=?',[$a['id']]);}
    require_once ROOT.'/app/premium-integrations.php';premium_watch_scan();premium_webhook_tick();
}
