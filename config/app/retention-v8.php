<?php
declare(strict_types=1);
function customer_lock(int $uid,int $wait=5):string{$key='suite-customer:'.$uid;if((int)sql('SELECT GET_LOCK(?,?)',[$key,$wait])->fetchColumn()!==1)fail('Your workspace is busy. Please retry shortly.',409);return $key;}
function customer_unlock(string $key):void{sql('SELECT RELEASE_LOCK(?)',[$key]);}
function request_customer_lock(int $uid):void{$key=customer_lock($uid);register_shutdown_function(static function()use($key){try{customer_unlock($key);}catch(Throwable){}});}
function retention_candidates(int $uid):array{
 // The project associated with a transfer can be deleted while its original branded asset survives.
 // Inspect the retained media, including the original cleanup ID stored in asset metadata.
 return sql("SELECT l.* FROM suite_video_lifecycle l WHERE l.user_id=? AND l.completed_at IS NOT NULL AND l.expired_at IS NULL
   AND (l.purge_json IS NOT NULL OR EXISTS (SELECT 1 FROM media m JOIN batches b ON b.id=m.batch_id
        WHERE m.id=l.clean_id AND b.user_id=l.user_id AND m.expired_at IS NULL)
     OR EXISTS (SELECT 1 FROM suite_accounts s JOIN brand_assets a ON a.user_id=s.brand_user_id
        WHERE s.user_id=l.user_id AND (a.id=l.brand_id OR JSON_EXTRACT(a.metadata,'$.cleaned_media_id')=l.clean_id
          OR EXISTS (SELECT 1 FROM suite_transfers t WHERE t.user_id=l.user_id AND t.source_token=l.token AND t.asset_id=a.id))
        AND (a.trashed_at IS NULL OR EXISTS (SELECT 1 FROM brand_jobs j WHERE j.user_id=a.user_id AND j.asset_id=a.id
             AND j.trashed_at IS NULL AND (j.output_path IS NOT NULL OR j.status IN ('queued','processing'))))))
   ORDER BY l.inserted_at,l.sequence",[$uid])->fetchAll();
}
function retention_inventory(int $uid):array{
 $publicFields=array_flip(['token','name','clean_id','brand_id','inserted_at','completed_at','expired_at','reason']);
 return array_map(static fn(array $row):array=>array_intersect_key($row,$publicFields),retention_candidates($uid));
}
function retention_status(int $uid):array{
 $p=video_policy($uid);$rows=retention_inventory($uid);$warn=$p['keep']!==null&&!$p['grace_active'];
 return $p+['saved'=>count($rows),'next'=>$warn?($rows[0]??null):null,'warning'=>$warn&&count($rows)>=max(1,$p['keep']-1)];
}
function family_brand_assets(array $source):array{
 $ids=sql('SELECT asset_id FROM suite_transfers WHERE user_id=? AND source_token=?',[$source['user_id'],$source['token']])->fetchAll(PDO::FETCH_COLUMN);
 if($source['clean_id']){
    $extras=sql("SELECT a.id FROM brand_assets a JOIN suite_accounts s ON s.brand_user_id=a.user_id
       WHERE s.user_id=? AND JSON_EXTRACT(a.metadata,'$.cleaned_media_id')=CAST(? AS UNSIGNED)",[$source['user_id'],$source['clean_id']])->fetchAll(PDO::FETCH_COLUMN);
    $ids=array_merge($ids,$extras);
 }
 if($source['brand_id'])$ids[]=$source['brand_id'];
 return array_values(array_unique(array_map('intval',$ids)));
}
function active_export_uses_asset(int $brand,array $assets):bool{
 if(!$assets)return false;
 foreach(sql("SELECT asset_id,options,layers FROM brand_jobs WHERE user_id=? AND status IN ('queued','processing')",[$brand])->fetchAll() as $job){
    $edit=json_decode($job['options']??'{}',true)['edit']??[];
    $used=[(int)$job['asset_id'],(int)($edit['intro_id']??0),(int)($edit['outro_id']??0)];
    foreach(json_decode($job['layers']??'[]',true)??[] as $layer)$used[]=(int)($layer['asset_id']??0);
    if(array_intersect($assets,$used))return true;
 }
 return false;
}
function expire_video_family(array $source):bool{
 $uid=(int)$source['user_id'];$policy=video_policy($uid);if($policy['paid_access']||$policy['grace_active'])return false;
 $manifest=json_decode($source['purge_json']??'null',true);
 $assets=array_values(array_unique(array_merge(family_brand_assets($source),$manifest['assets']??[])));
 $brand=(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$uid])->fetchColumn();$jobs=[];$media=null;$paths=[];
 if(active_export_uses_asset($brand,$assets))return false;
 if($source['clean_id']){$media=sql('SELECT m.*,b.user_id FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.id=? AND b.user_id=?',[$source['clean_id'],$uid])->fetch();if((int)sql("SELECT COUNT(*) FROM jobs WHERE media_id=? AND status IN ('queued','running')",[$source['clean_id']])->fetchColumn())return false;if((int)sql("SELECT COUNT(*) FROM workflow_runs WHERE media_id=? AND status NOT IN ('done','failed','cancelled')",[$source['clean_id']])->fetchColumn())return false;}
 foreach($assets as $aid)foreach(sql('SELECT * FROM brand_jobs WHERE asset_id=? AND user_id=?',[$aid,$brand])->fetchAll()as $j){if(in_array($j['status'],['queued','processing'],true))return false;$jobs[]=$j;}
 $jobIds=array_column($jobs,'id');$archives=[];foreach(sql('SELECT * FROM brand_export_archives WHERE user_id=?',[$brand])->fetchAll()as $a)if(array_intersect($jobIds,json_decode($a['job_ids'],true)??[]))$archives[]=$a;
 foreach(sql("SELECT * FROM brand_studio_tasks WHERE user_id=? AND status IN ('queued','processing')",[$brand])->fetchAll()as $t){$in=json_decode($t['input'],true)??[];if(in_array($t['kind'],['backup','restore','duplicates'],true)||in_array($in['asset_id']??0,$assets)||in_array($in['job_id']??0,$jobIds)||in_array($in['archive_id']??0,array_column($archives,'id')))return false;if($t['kind']==='drive_upload'){ $item=sql('SELECT definition FROM brand_premium_items WHERE id=? AND user_id=?',[$in['transfer_id']??0,$brand])->fetchColumn();if(in_array(json_decode($item?:'{}',true)['job_id']??0,$jobIds))return false;}}
 if(!$manifest){
  if($media)foreach(['source','partial','thumb','clean_thumb','output','preview','live']as $type)$paths[]=media_path($media,$type);
  foreach($assets as $aid){$a=sql('SELECT * FROM brand_assets WHERE id=? AND user_id=?',[$aid,$brand])->fetch();if(!$a)continue;foreach(array_filter([$a['path'],$a['thumb'],$a['render_path'],json_decode($a['metadata']??'{}',true)['animated_path']??null])as $rel)$paths[]=ROOT.'/modules/brand/storage/'.$rel;}
  foreach($jobs as $j)if($j['output_path'])$paths[]=ROOT.'/modules/brand/storage/'.$j['output_path'];foreach($archives as $a)if($a['path'])$paths[]=ROOT.'/modules/brand/storage/'.$a['path'];
  $manifest=['paths'=>array_values(array_unique($paths)),'assets'=>$assets,'jobs'=>$jobIds,'archives'=>array_column($archives,'id')];
  db()->beginTransaction();try{
   sql("UPDATE suite_video_lifecycle SET reason='Removing oldest uploaded video under the free retention policy',purge_json=? WHERE token=?",[json_encode($manifest),$source['token']]);
   foreach($assets as $aid)sql('UPDATE brand_assets SET trashed_at=COALESCE(trashed_at,UTC_TIMESTAMP()) WHERE id=? AND user_id=?',[$aid,$brand]);foreach($jobIds as $jid){sql('UPDATE brand_jobs SET trashed_at=COALESCE(trashed_at,UTC_TIMESTAMP()) WHERE id=? AND user_id=?',[$jid,$brand]);sql('DELETE FROM brand_reviews WHERE job_id=?',[$jid]);}
   foreach(sql('SELECT id,job_ids FROM brand_client_links WHERE user_id=? AND revoked=0',[$brand])->fetchAll()as $l)if(array_intersect($jobIds,json_decode($l['job_ids'],true)??[]))sql('UPDATE brand_client_links SET revoked=1 WHERE id=?',[$l['id']]);
   foreach($archives as $a)sql('UPDATE brand_export_archives SET expires_at=UTC_TIMESTAMP() WHERE id=?',[$a['id']]);
   if($media)sql("UPDATE media SET status='expired',expired_at=UTC_TIMESTAMP(),error='Removed: oldest uploaded video under the free retention policy.' WHERE id=?",[$media['id']]);db()->commit();
  }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
 }
 foreach($manifest['paths']as $path){$base=str_replace('\\','/',realpath(ROOT));$resolved=str_replace('\\','/',$path);$parent=realpath(dirname($path));if(!$parent||(!str_starts_with(str_replace('\\','/',$parent),$base.'/storage/')&&!str_starts_with(str_replace('\\','/',$parent),$base.'/modules/brand/storage/')))throw new RuntimeException('Unsafe retention path.');if(is_file($path)&&!@unlink($path))return false;}
 foreach($assets as $aid)sql('UPDATE brand_assets SET bytes=0 WHERE id=? AND user_id=?',[$aid,$brand]);foreach($jobIds as $jid)sql('UPDATE brand_jobs SET output_bytes=0,output_path=NULL,error=? WHERE id=?',['Expired under video retention',$jid]);foreach($archives as $a)sql('UPDATE brand_export_archives SET bytes=0,path=NULL WHERE id=?',[$a['id']]);if($media)sql('UPDATE media SET source_bytes=0,output_bytes=0,preview_at=NULL,clean_thumb_at=NULL WHERE id=?',[$media['id']]);
 sql('UPDATE suite_video_lifecycle SET expired_at=UTC_TIMESTAMP(),purge_json=NULL WHERE token=?',[$source['token']]);audit('video.expired',['token'=>$source['token'],'order'=>'first_uploaded'],$uid);return true;
}
function retention_sweep_v8(?int $uid=null):int{
 $count=0;foreach($uid?[['id'=>$uid]]:sql('SELECT id FROM users')->fetchAll()as $u){$id=(int)$u['id'];try{$key=customer_lock($id,0);}catch(AppError){continue;}
  try{$p=video_policy($id);retention_access_notice($id,$p);if($p['paid_access']||$p['grace_active'])continue;$rows=retention_candidates($id);
   $over=$p['keep']===null?0:max(0,count($rows)-$p['keep']);foreach($rows as $row){$aged=$p['days']&&strtotime($row['completed_at'].' UTC')<time()-$p['days']*86400;if($over<=0&&!$aged&&!$row['purge_json'])continue;if(!expire_video_family($row)){if($over>0)break;continue;}$over--;$count++;}
   $status=retention_status($id);if($status['warning']){require_once __DIR__.'/experience.php';notify_user($id,'retention:'.$status['next']['token'],'storage','Download older videos before your next results','Your free workspace keeps '.$p['keep'].' videos. The oldest uploaded video, '.$status['next']['name'].', is next for removal. Its source, branded versions and review links will also be removed. Paid or complimentary company access removes this count limit.','#downloads');}
  }finally{customer_unlock($key);}
 }return $count;
}
