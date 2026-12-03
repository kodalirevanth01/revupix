<?php
declare(strict_types=1);if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';require ROOT.'/app/media.php';require ROOT.'/app/engine.php';require ROOT.'/app/studio-tasks.php';require ROOT.'/app/premium-tasks.php';
$id=(int)($argv[1]??0);$key='workflow-run:'.$id;if((int)query('SELECT GET_LOCK(?,0)',[$key])->fetchColumn()!==1)exit;
try{
 $r=query('SELECT r.*,s.brand_user_id FROM workflow_runs r JOIN suite_accounts s ON s.user_id=r.user_id WHERE r.id=?',[$id])->fetch();if(!$r||in_array($r['status'],['done','failed','cancelled'],true))exit;$uid=(int)$r['brand_user_id'];$p=own('projects',(int)$r['project_id'],$uid);$a=own('assets',(int)$p['asset_id'],$uid);$d=json_decode($r['definition'],true);$layers=validate_layers($d['layers'],$uid);$settings=$d['settings'];
 db()->beginTransaction();$fresh=query('SELECT status FROM workflow_runs WHERE id=? FOR UPDATE',[$id])->fetchColumn();if(in_array($fresh,['done','failed','cancelled'],true)){db()->commit();exit;}
 if($d['captions']){
  if(!$r['task_id']){$task=premium_task($uid,'transcribe',['asset_id'=>(int)$a['id'],'model'=>'tiny','language'=>'','task'=>'transcribe']);$tid=is_array($task)?($task['id']??$task['task_id']??0):$task;if(!$tid)throw new RuntimeException('Caption task could not be created.');query("UPDATE workflow_runs SET task_id=?,status='captions' WHERE id=?",[$tid,$id]);db()->commit();exit;}
  $task=query('SELECT * FROM studio_tasks WHERE id=? AND user_id=?',[$r['task_id'],$uid])->fetch();if(!$task)throw new RuntimeException('Caption task unavailable.');if(in_array($task['status'],['queued','processing'],true)){db()->commit();exit;}if($task['status']!=='completed')throw new RuntimeException($task['error']?:'Caption generation failed.');$result=json_decode($task['result'],true);$settings['captions']=$result['cues']??[];
 }
 if(!$r['job_ids']){
  $jobs=[];foreach($d['formats']as $format){$s=$settings;if($format!=='source'){[$s['output_width'],$s['output_height']]=match($format){'portrait'=>[1080,1920],'square'=>[1080,1080],default=>[1920,1080]};}
   $opts=export_options(['quality'=>'high'],$a);$opts['edit']=studio_settings($s,$a,$uid);query('INSERT INTO jobs(user_id,project_id,asset_id,name,layers,mode,options) VALUES(?,?,?,?,?,?,?)',[$uid,$p['id'],$a['id'],mb_substr($a['name'].' · '.$format,0,200),json_encode($layers),'quality',json_encode($opts)]);$jobs[]=(int)db()->lastInsertId();
  }query('UPDATE projects SET layers=?,settings=? WHERE id=? AND user_id=?',[json_encode($layers),json_encode(studio_settings($settings,$a,$uid)),$p['id'],$uid]);query("UPDATE workflow_runs SET status='exporting',job_ids=?,error=NULL WHERE id=?",[json_encode($jobs),$id]);
 }else{$ids=json_decode($r['job_ids'],true);$rows=query('SELECT status,error FROM jobs WHERE user_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')',[$uid,...$ids])->fetchAll();if(count($rows)!==count($ids))throw new RuntimeException('An export was removed.');if(array_filter($rows,fn($j)=>in_array($j['status'],['failed','cancelled'],true)))throw new RuntimeException('An export failed. Open branded exports to inspect it.');if(!array_filter($rows,fn($j)=>$j['status']!=='completed'))query("UPDATE workflow_runs SET status='done',error=NULL WHERE id=?",[$id]);}
 db()->commit();echo json_encode(['ok'=>true]);
}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}finally{query('SELECT RELEASE_LOCK(?)',[$key]);}
