<?php
declare(strict_types=1);

function batch_format(array $a):string {
    return $a['width']==$a['height']?'square':($a['height']>$a['width']?'portrait':'landscape');
}
function batch_own(string $table,int $id,int $uid):array {
    if(!in_array($table,['batch_workspaces','batch_runs'],true))throw new LogicException('Invalid batch table.');
    return one("SELECT * FROM $table WHERE id=? AND user_id=?",[$id,$uid])??fail('Batch not found.',404);
}
function batch_definition(mixed $input,int $uid):array {
    if(!is_array($input)||!is_array($input['layouts']??[]))fail('Invalid batch layout.');
    $ids=$input['asset_ids']??[];
    if(!is_array($ids)||count($ids)>50)fail('Choose up to 50 videos.');
    $ids=array_values(array_unique(array_map('intval',$ids)));
    foreach($ids as $id)if(own('assets',$id,$uid)['kind']!=='video')fail('Batch studio accepts video sources.');
    $result=['asset_ids'=>$ids,'layouts'=>[],'options'=>export_options($input['options']??[])];
    $result['options']['preview']=false;$result['options']['preview_start']=0;$result['options']['preview_duration']=0;
    foreach(['portrait','landscape','square'] as $format){
        $layers=validate_layers($input['layouts'][$format]??[],$uid);
        foreach($layers as &$l){$l['locked']=false;}
        unset($l);$result['layouts'][$format]=$layers;
    }
    $result['advanced']=premium_batch_options($input['advanced']??[],$uid,$ids);
    return $result;
}
// The same geometry is used in batch-studio.js. Fit the rotated logo/plate inside
// a 3% edge margin, retaining its aspect ratio for each actual source size.
function batch_fit(array $l,array $logo,array $source):array {
    $aspect=$logo['height']/$logo['width'];$pad=$l['plate']==='none'?0:$l['padding'];
    $r=deg2rad($l['rotation']);$c=abs(cos($r));$s=abs(sin($r));
    $kx=$c*(1+2*$pad)+$s*($aspect+2*$pad);
    $ky=($s*(1+2*$pad)+$c*($aspect+2*$pad))*$source['width']/$source['height'];
    $l['width']=min($l['width'],.94/$kx,.94/$ky);
    $hx=$l['width']*$kx/2;$hy=$l['width']*$ky/2;
    $l['x']=max(.03+$hx,min(.97-$hx,$l['x']));$l['y']=max(.03+$hy,min(.97-$hy,$l['y']));
    return $l;
}
function batch_prepare(array $definition,int $uid):array {
    return premium_batch_prepare($definition,$uid);
}
function batch_prepare_legacy(array $definition,int $uid):array {
    if(!$definition['asset_ids'])fail('Add at least one video.');$prepared=[];
    foreach($definition['asset_ids'] as $id){
        $a=own('assets',$id,$uid);$format=batch_format($a);$layers=[];
        foreach($definition['layouts'][$format] as $l)$layers[]=batch_fit($l,own('assets',$l['asset_id'],$uid),$a);
        if(!array_filter($layers,fn($l)=>$l['visible']&&$l['opacity']>0))fail('Add a visible watermark to the '.$format.' layout before applying.');
        $options=export_options($definition['options'],$a);$options['edit']=studio_settings([],$a,$uid);
        $prepared[]=['asset'=>$a,'format'=>$format,'layers'=>$layers,'options'=>$options];
    }
    return $prepared;
}
function batch_run_state(int $id,int $uid):array {
    $r=batch_own('batch_runs',$id,$uid);unset($r['request_key']);
    $r['jobs']=query('SELECT j.id,j.name,j.asset_id,j.status,j.progress,j.error,j.output_bytes,i.format FROM batch_items i JOIN jobs j ON j.id=i.job_id WHERE i.run_id=? AND j.user_id=? AND j.trashed_at IS NULL ORDER BY j.id',[$id,$uid])->fetchAll();
    $r['completed']=count(array_filter($r['jobs'],fn($j)=>$j['status']==='completed'));
    $r['deleted']=$r['total']-count($r['jobs']);$r['bytes']=array_sum(array_column($r['jobs'],'output_bytes'));
    $r['active']=count(array_filter($r['jobs'],fn($j)=>in_array($j['status'],['queued','processing'],true)));
    $r['failed']=count(array_filter($r['jobs'],fn($j)=>in_array($j['status'],['failed','cancelled'],true)));
    $r['download_ready']=$r['completed']>0&&$r['active']===0&&$r['failed']===0&&$r['deleted']===0;
    return $r;
}
function batch_in_use(int $id,int $uid):void {
    foreach(query('SELECT definition FROM batch_workspaces WHERE user_id=?',[$uid])->fetchAll() as $row){
        $d=json_decode($row['definition'],true);if(in_array($id,$d['asset_ids'],true))fail('This video is selected in a saved batch. Remove it from that batch first.',409);
        foreach($d['advanced']['clips']??[] as $clips)if(in_array($id,array_map('intval',array_values($clips)),true))fail('This video is a saved batch intro or outro.',409);
        foreach($d['layouts'] as $layers)foreach($layers as $l)if((int)$l['asset_id']===$id)fail('This logo is used by a saved batch layout.',409);
    }
}
function batch_api(string $action,string $method,array $user):void {
    if(!str_starts_with($action,'batch.'))return;if($action==='batch.csv')return;
    if($method!=='POST')fail('Method not allowed.',405);$b=body();$uid=(int)$user['id'];
    switch($action){
        case 'batch.state':
            $rows=query('SELECT * FROM batch_workspaces WHERE user_id=? ORDER BY updated_at DESC',[$uid])->fetchAll();
            foreach($rows as &$r)$r['definition']=json_decode($r['definition'],true);unset($r);
            $runs=query('SELECT id FROM batch_runs WHERE user_id=? ORDER BY id DESC LIMIT 50',[$uid])->fetchAll();
            json_out(['workspaces'=>$rows,'runs'=>array_map(fn($r)=>batch_run_state((int)$r['id'],$uid),$runs)]);
        case 'batch.save':
            $d=batch_definition($b['definition']??null,$uid);$name=clean_name($b['name']??'Untitled batch');
            if(!empty($b['id'])){$w=batch_own('batch_workspaces',(int)$b['id'],$uid);$s=query('UPDATE batch_workspaces SET name=?,definition=?,version=version+1 WHERE id=? AND version=?',[$name,json_encode($d),$w['id'],(int)($b['version']??0)]);if(!$s->rowCount())fail('This batch changed in another tab. Reopen it before saving.',409);$id=(int)$w['id'];}
            else{query('INSERT INTO batch_workspaces(user_id,name,definition) VALUES(?,?,?)',[$uid,$name,json_encode($d)]);$id=(int)db()->lastInsertId();}
            $w=batch_own('batch_workspaces',$id,$uid);$w['definition']=json_decode($w['definition'],true);json_out(['workspace'=>$w]);
        case 'batch.delete':
            $w=batch_own('batch_workspaces',(int)($b['id']??0),$uid);foreach(query("SELECT definition FROM premium_items WHERE user_id=? AND kind='watch'",[$uid])->fetchAll() as $watch)if((int)(json_decode($watch['definition'],true)['workspace_id']??0)===(int)$w['id'])fail('Remove its watch-folder configuration before deleting this batch.',409);query('DELETE FROM batch_workspaces WHERE id=?',[$w['id']]);json_out(['ok'=>true]);
        case 'batch.apply':
            $key=(string)($b['request_key']??'');if(!preg_match('/^[a-f0-9-]{36}$/D',$key))fail('Invalid request identifier.');
            // Lock the workspace so simultaneous clicks with the same key cannot queue duplicates.
            db()->beginTransaction();try{
                $w=one('SELECT * FROM batch_workspaces WHERE id=? AND user_id=? FOR UPDATE',[(int)($b['id']??0),$uid])??fail('Batch not found.',404);
                $existing=one('SELECT id,workspace_id FROM batch_runs WHERE user_id=? AND request_key=?',[$uid,$key]);
                if($existing){if((int)$existing['workspace_id']!==(int)$w['id'])fail('Request identifier is already used.',409);$runId=(int)$existing['id'];}
                else{
                    if((int)$w['version']!==(int)($b['version']??0))fail('The saved batch changed. Reopen it before applying.',409);
                    $prepared=batch_prepare(batch_definition(json_decode($w['definition'],true),$uid),$uid);
                    query('INSERT INTO batch_runs(user_id,workspace_id,name,request_key,total) VALUES(?,?,?,?,?)',[$uid,$w['id'],$w['name'],$key,count($prepared)]);$runId=(int)db()->lastInsertId();
                    foreach($prepared as $item){$a=$item['asset'];query('INSERT INTO jobs(user_id,asset_id,name,layers,mode,options) VALUES(?,?,?,?,?,?)',[$uid,$a['id'],mb_substr(pathinfo($a['name'],PATHINFO_FILENAME),0,170).' — watermarked',json_encode($item['layers']),'quality',json_encode($item['options'])]);$jobId=(int)db()->lastInsertId();query('INSERT INTO batch_items(run_id,job_id,format) VALUES(?,?,?)',[$runId,$jobId,$item['format']]);}
                }
                db()->commit();
            }catch(Throwable $e){db()->rollBack();throw $e;}
            json_out(['run'=>batch_run_state($runId,$uid)]);
        case 'batch.run':json_out(['run'=>batch_run_state((int)($b['id']??0),$uid)]);
        case 'batch.retry':
        case 'batch.cancel':
            $run=batch_own('batch_runs',(int)($b['id']??0),$uid);
            if($action==='batch.retry')query("UPDATE jobs j JOIN batch_items i ON i.job_id=j.id SET j.status='queued',j.progress=0,j.cancel_requested=0,j.error=NULL,j.started_at=NULL,j.finished_at=NULL,j.heartbeat_at=NULL,j.eta_seconds=NULL,j.output_metadata=NULL WHERE i.run_id=? AND j.user_id=? AND j.status IN ('failed','cancelled')",[$run['id'],$uid]);
            else query("UPDATE jobs j JOIN batch_items i ON i.job_id=j.id SET j.cancel_requested=1,j.finished_at=IF(j.status='queued',UTC_TIMESTAMP(),j.finished_at),j.status=IF(j.status='queued','cancelled',j.status) WHERE i.run_id=? AND j.user_id=? AND j.status IN ('queued','processing')",[$run['id'],$uid]);
            json_out(['run'=>batch_run_state((int)$run['id'],$uid)]);
        default:fail('Unknown batch action.',404);
    }
}
