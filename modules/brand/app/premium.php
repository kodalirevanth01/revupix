<?php
declare(strict_types=1);
function premium_task(int $uid,string $kind,array $input):int {
    if((int)query("SELECT COUNT(*) FROM studio_tasks WHERE user_id=? AND status IN ('queued','processing')",[$uid])->fetchColumn()>=30)fail('Wait for some background tasks to finish.',409);
    query('INSERT INTO studio_tasks(user_id,kind,input) VALUES(?,?,?)',[$uid,$kind,json_encode($input)]);return (int)db()->lastInsertId();
}
function premium_python(array $request,int $timeout=300):array {
    $tmp=storage('tmp/premium-'.bin2hex(random_bytes(16)).'.json');file_put_contents($tmp,json_encode($request,JSON_UNESCAPED_UNICODE));
    try{[$code,$out,$err]=run_process([studio_python(),ROOT.'/bin/premium-media.py',$tmp],$timeout,function(){set_setting('worker_heartbeat',(string)time());if(isset($GLOBALS['premium_task_id']))query('UPDATE studio_tasks SET heartbeat_at=UTC_TIMESTAMP() WHERE id=?',[$GLOBALS['premium_task_id']]);});if($code)throw new RuntimeException('Local media operation failed: '.mb_substr(trim($err),-600));return json_decode($out,true,512,JSON_THROW_ON_ERROR);}finally{@unlink($tmp);}
}
function premium_preferences(int $uid):array {
    return array_merge(['quota_gb'=>0,'retention_days'=>0,'trash_days'=>30,'deduplicate'=>true,'external_enabled'=>false],json_decode(one('SELECT definition FROM premium_preferences WHERE user_id=?',[$uid])['definition']??'{}',true));
}
function premium_used(int $uid):int {
    $used=(int)query('SELECT COALESCE(SUM(output_bytes),0) FROM jobs WHERE user_id=?',[$uid])->fetchColumn()+(int)query('SELECT COALESCE(SUM(bytes),0) FROM export_archives WHERE user_id=?',[$uid])->fetchColumn();
    foreach(query('SELECT path,thumb,render_path,metadata FROM assets WHERE user_id=?',[$uid])->fetchAll() as $a)foreach(array_unique(array_filter([$a['path'],$a['thumb'],$a['render_path'],json_decode($a['metadata']??'{}',true)['animated_path']??null])) as $path)if(is_file(storage($path)))$used+=filesize(storage($path));
    foreach(query("SELECT result FROM studio_tasks WHERE user_id=? AND kind='backup' AND status='completed'",[$uid])->fetchAll() as $r)$used+=(int)(json_decode($r['result'],true)['bytes']??0);
    foreach(query('SELECT definition FROM premium_items WHERE user_id=? AND kind IN (\'font\')',[$uid])->fetchAll() as $r)$used+=(int)(json_decode($r['definition'],true)['bytes']??0);
    $used+=(int)query('SELECT COALESCE(SUM(total_bytes),0) FROM upload_sessions WHERE user_id=? AND asset_id IS NULL',[$uid])->fetchColumn();
    return $used;
}
function premium_duplicate(string $path,string $kind,int $uid):?array {
    if(setting('schema_version')!=='5'||!premium_preferences($uid)['deduplicate'])return null;
    $hash=hash_file('sha256',$path);$a=one('SELECT a.* FROM assets a JOIN asset_hashes h ON h.asset_id=a.id WHERE a.user_id=? AND a.kind=? AND a.trashed_at IS NULL AND h.sha256=? LIMIT 1',[$uid,$kind,$hash]);return $a;
}
function premium_quota(int $uid,int $additional):void {
    $canonical=platform_query('SELECT s.user_id,u.storage_limit FROM suite_accounts s JOIN users u ON u.id=s.user_id WHERE s.brand_user_id=?',[$uid])->fetch();if($canonical){$gb=platform_query("SELECT value_json FROM settings WHERE name='storage_gb'")->fetchColumn();$grant=saas_user_grant((int)$canonical['user_id']);$limit=$grant?(int)$grant['storage_bytes']:($canonical['storage_limit']??((int)json_decode($gb?:'20',true)*1073741824));$clean=(int)platform_query('SELECT COALESCE(SUM(m.source_bytes+m.output_bytes),0) FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$canonical['user_id']])->fetchColumn();if($clean+premium_used($uid)+$additional>$limit)fail('Your shared workspace storage allowance is full.',409);}
    $p=premium_preferences($uid);if($p['quota_gb']>0&&premium_used($uid)+$additional>$p['quota_gb']*1073741824)fail('Storage quota reached. Empty the recycle bin or ask your administrator to increase the quota.',409);
    if(disk_free_space(ROOT.'/storage')<$additional+268435456)fail('Insufficient free disk space. Free storage before continuing.',409);
}
function premium_own(int $id,int $uid,?string $kind=null):array {
    $r=one('SELECT * FROM premium_items WHERE id=? AND user_id=?',[$id,$uid])??fail('Item not found.',404);if($kind&&$r['kind']!==$kind)fail('Item not found.',404);$r['definition']=json_decode($r['definition'],true);return $r;
}
function premium_notify(int $uid,string $message):void {query('INSERT INTO notifications(user_id,message) VALUES(?,?)',[$uid,mb_substr($message,0,255)]);}
function premium_hardware(bool $probe=false):array {
    $cached=json_decode(setting('premium_hardware','{}'),true);if(!$probe&&$cached)return $cached;
    $result=['cpu'=>['available'=>true,'detail'=>'Software H.264 / FFV1'],'checked_at'=>gmdate('c')];
    foreach(['nvenc'=>'h264_nvenc','qsv'=>'h264_qsv','amf'=>'h264_amf'] as $key=>$encoder){[$code,,$error]=run_process([cfg('ffmpeg'),'-hide_banner','-loglevel','error','-f','lavfi','-i','color=s=256x256:r=25','-frames:v','1','-c:v',$encoder,'-f','null','-'],15);$result[$key]=['available'=>$code===0,'detail'=>$code===0?'Encoding test passed':mb_substr(trim($error),0,380)];}
    set_setting('premium_hardware',json_encode($result));return $result;
}
function premium_encoder(string $requested,int $w,int $h):string {
    if($w%2||$h%2)return 'cpu';$caps=premium_hardware();if($requested==='auto'){foreach(['nvenc','qsv','amf'] as $name)if($caps[$name]['available']??false)return $name;return 'cpu';}return ($caps[$requested]['available']??false)?$requested:'cpu';
}
function premium_codec_args(string $requested,int $w,int $h,int $crf):array {
    return match(premium_encoder($requested,$w,$h)){
        'nvenc'=>['-c:v','h264_nvenc','-preset','p4','-rc','vbr','-cq',(string)$crf,'-b:v','0'],
        'qsv'=>['-c:v','h264_qsv','-global_quality',(string)$crf],
        'amf'=>['-c:v','h264_amf','-rc','cqp','-qp_i',(string)$crf,'-qp_p',(string)$crf],
        default=>['-c:v','libx264','-threads',(string)max(1,min(16,(int)platform_setting('worker_threads',4))),'-preset','medium','-crf',(string)$crf]
    };
}
function premium_trash(string $kind,array $ids,int $uid):array {
    if(!in_array($kind,['jobs','assets'],true)||!$ids||count($ids)>500)fail('Select up to 500 items.');$ids=array_unique(array_map('intval',$ids));
    db()->beginTransaction();try{foreach($ids as $id){$r=one("SELECT * FROM $kind WHERE id=? AND user_id=? FOR UPDATE",[$id,$uid])??fail('Item not found.',404);if($r['trashed_at'])continue;
        if($kind==='jobs'&&!in_array($r['status'],['completed','failed','cancelled'],true))fail('Cancel active exports and wait before removing them.',409);
        if($kind==='jobs'&&one("SELECT id FROM premium_items WHERE user_id=? AND kind='drive_transfer' AND JSON_UNQUOTE(JSON_EXTRACT(definition,'$.job_id'))=? AND JSON_UNQUOTE(JSON_EXTRACT(definition,'$.status')) IN ('queued','uploading') LIMIT 1",[$uid,$id]))fail('Finish or cancel the Google Drive upload before deleting this export.',409);
        if($kind==='assets'){studio_in_use($id,$uid);if(one('SELECT id FROM projects WHERE asset_id=? LIMIT 1',[$id])||one('SELECT id FROM jobs WHERE asset_id=? LIMIT 1',[$id]))fail('Media is still used by a project or export.',409);foreach(['projects','presets','jobs'] as $table)foreach(query("SELECT layers FROM $table WHERE user_id=?",[$uid])->fetchAll() as $row)foreach(json_decode($row['layers'],true) as $l)if((int)$l['asset_id']===$id)fail('Logo is still used by a saved item.',409);}
        query('INSERT INTO recycle_bin(user_id,kind,item_id,snapshot) VALUES(?,?,?,?)',[$uid,$kind,$id,json_encode(['name'=>$r['name'],'bytes'=>$r['output_bytes']??$r['bytes']??0])]);query("UPDATE $kind SET trashed_at=UTC_TIMESTAMP() WHERE id=?",[$id]);
    }db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}return ['deleted'=>count($ids),'freed_bytes'=>0,'message'=>'Moved to recycle bin. Empty it to reclaim disk space.'];
}
function premium_purge(int $id,int $uid,bool $restore=false):array {
    $r=one('SELECT * FROM recycle_bin WHERE id=? AND user_id=?',[$id,$uid])??fail('Recycle item not found.',404);$table=$r['kind'];if(!in_array($table,['assets','jobs'],true))fail('Invalid recycle item.');
    $a=one("SELECT * FROM $table WHERE id=? AND user_id=? AND trashed_at IS NOT NULL",[$r['item_id'],$uid]);$freed=0;
    if($restore){query("UPDATE $table SET trashed_at=NULL WHERE id=? AND user_id=?",[$r['item_id'],$uid]);}
    elseif($a){$paths=$table==='jobs'?[$a['output_path'],'logs/job-'.$a['id'].'.log']:[$a['path'],$a['thumb'],$a['render_path'],json_decode($a['metadata']??'{}',true)['animated_path']??null];foreach(array_unique(array_filter($paths)) as $path){$file=storage($path);if(is_file($file)){$bytes=filesize($file);if(!unlink($file))fail('Close any player using this file and try again.',409);$freed+=$bytes;}}query("DELETE FROM $table WHERE id=? AND user_id=?",[$a['id'],$uid]);}
    query('DELETE FROM recycle_bin WHERE id=?',[$id]);return ['freed_bytes'=>$freed,'restored'=>$restore];
}
function premium_archive(int $uid,array $ids):int {
    $ids=array_values(array_unique(array_map('intval',$ids)));if(!$ids||count($ids)>150)fail('Choose 1–150 completed exports.');$bytes=0;foreach($ids as $id){$j=own('jobs',$id,$uid);if($j['status']!=='completed'||!$j['output_path'])fail('Every selected export must be ready.');$bytes+=(int)$j['output_bytes'];}premium_quota($uid,$bytes);
    db()->beginTransaction();try{query('INSERT INTO export_archives(user_id,job_ids,expires_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 7 DAY))',[$uid,json_encode($ids)]);$id=(int)db()->lastInsertId();$task=premium_task($uid,'archive',['archive_id'=>$id]);query('UPDATE export_archives SET task_id=? WHERE id=?',[$task,$id]);db()->commit();return $id;}catch(Throwable $e){db()->rollBack();throw $e;}
}
function premium_in_use(int $id,int $uid):void {
    foreach(query('SELECT definition FROM team_publications WHERE publisher_id=?'.((int)platform_setting('workspace_schema_version',0)>=1?' AND revoked_at IS NULL':''),[$uid])->fetchAll() as $r)if(in_array($id,array_map('intval',json_decode($r['definition'],true)['asset_ids']??[]),true))fail('Media is used by a team publication.',409);
    foreach(query('SELECT definition FROM premium_items WHERE user_id=? AND kind=\'lowerthird\'',[$uid])->fetchAll() as $r)foreach(json_decode($r['definition'],true)['layers']??[] as $l)if((int)$l['asset_id']===$id)fail('Logo is used by a reusable lower third.',409);
}
