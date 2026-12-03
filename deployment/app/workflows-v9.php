<?php
declare(strict_types=1);
function workflow_retry(int $uid,int $id):array {
 $key='workflow-run:'.$id;if((int)sql('SELECT GET_LOCK(?,5)',[$key])->fetchColumn()!==1)fail('This workflow is busy. Try again shortly.',409);
 try{$r=sql('SELECT * FROM workflow_runs WHERE id=? AND user_id=?',[$id,$uid])->fetch();if(!$r)fail('Workflow not found.',404);if(!in_array($r['status'],['failed','cancelled'],true))fail('Only interrupted workflows need to be resumed.',409);
  $m=own_media((int)$r['media_id'],$uid);if($m['status']==='expired'||!is_file(media_path($m,'source')))fail('The original source is no longer available. Upload it again.',409);
  $brand=suite_profile($uid);$jobs=json_decode($r['job_ids']??'[]',true)?:[];foreach($jobs as $jid)if(!sql('SELECT id FROM brand_jobs WHERE id=? AND user_id=? AND trashed_at IS NULL',[$jid,$brand])->fetch())fail('A workflow export was deleted. Open the project to create new exports.',409);
  if(in_array($m['status'],['failed','canceled','ready'],true))queue_files($uid,(int)$m['batch_id'],[(int)$m['id']],true,true);
  db()->beginTransaction();
  if($r['task_id']&&!sql('SELECT id FROM brand_studio_tasks WHERE id=? AND user_id=?',[$r['task_id'],$brand])->fetchColumn())fail('The caption task no longer exists.',409);
  if($r['task_id'])sql("UPDATE brand_studio_tasks SET status='queued',error=NULL,result=NULL,started_at=NULL,finished_at=NULL,heartbeat_at=NULL,available_at=NULL,retry_count=0 WHERE id=? AND user_id=? AND status IN ('failed','cancelled')",[$r['task_id'],$brand]);
  foreach($jobs as $jid)sql("UPDATE brand_jobs SET status='queued',cancel_requested=0,error=NULL,progress=0,started_at=NULL,finished_at=NULL,heartbeat_at=NULL,available_at=NULL,retry_count=0,suite_ready=0,suite_settled=0,suite_notified=0 WHERE id=? AND user_id=? AND status IN ('failed','cancelled')",[$jid,$brand]);
  sql("UPDATE workflow_runs SET status='waiting',error=NULL,available_at=NULL,retry_count=0 WHERE id=? AND user_id=?",[$id,$uid]);db()->commit();audit('workflow.resumed',['workflow_run'=>$id],$uid);return ['ok'=>true];
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{sql('SELECT RELEASE_LOCK(?)',[$key]);}
}
function workflow_failure(array $run,Throwable $e):void {
 $temporary=preg_match('/temporar|busy|timeout|timed out|deadlock|lock wait|cannot allocate|connection|server has gone away/i',$e->getMessage());$count=(int)($run['retry_count']??0);
 if($temporary&&$count<2)sql("UPDATE workflow_runs SET status='retrying',retry_count=retry_count+1,available_at=?,error=? WHERE id=? AND status<>'cancelled'",[gmdate('Y-m-d H:i:s',time()+30*(2**$count)),'Temporary interruption. Retrying automatically.',$run['id']]);
 else sql("UPDATE workflow_runs SET status='failed',error=? WHERE id=? AND status<>'cancelled'",[mb_substr($e->getMessage(),0,500),$run['id']]);
}
