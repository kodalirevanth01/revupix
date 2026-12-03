<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/quality.php';require_once __DIR__.'/../app/experience.php';require_once __DIR__.'/../app/billing.php';
$lock=fopen(ROOT.'/storage/worker.lock','c');if(!flock($lock,LOCK_EX|LOCK_NB)){echo "Worker already running.\n";exit;}
file_put_contents(ROOT.'/storage/worker.pid',json_encode(['pid'=>getmypid(),'root'=>realpath(ROOT),'version'=>6]));
$options=getopt('',['loop','batch:']);$loop=isset($options['loop']);$batchOnly=(int)($options['batch']??0);$lastMaintenance=0;
foreach(sql("SELECT j.*,m.token FROM jobs j LEFT JOIN media m ON m.id=j.media_id WHERE j.status='running'")->fetchAll()as $job){
    $retry=$job['attempts']<$job['max_attempts']&&!$job['cancel_requested']&&in_array($job['type'],['render','preview','detect','track','health'],true);
    $previousRestored = $job['type']==='render' && restore_saved_result($job, $retry ? null : 'Refinement was interrupted. Your previous result is available.');
    sql('UPDATE jobs SET status=?,error=?,started_at=NULL WHERE id=?',[$retry?'queued':($job['cancel_requested']?'canceled':'failed'),$retry?'Recovered after interruption.':'Interrupted; retry from the studio.',$job['id']]);
    if($job['type']==='render'){if($retry || !$previousRestored)sql('UPDATE media SET status=?,progress=0 WHERE id=?',[$retry?'queued':'failed',$job['media_id']]);if(!$retry&&$job['token'])settle_usage($job['token'],false);}
}
foreach(sql("SELECT m.*,b.user_id FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.status IN ('queued','processing') AND NOT EXISTS(SELECT 1 FROM jobs j WHERE j.media_id=m.id AND j.status IN ('queued','running'))")->fetchAll()as $m){try{sql("UPDATE media SET status='ready' WHERE id=?",[$m['id']]);queue_files((int)$m['user_id'],(int)$m['batch_id'],[(int)$m['id']]);}catch(Throwable $e){sql("UPDATE media SET status='failed',error=? WHERE id=?",[mb_substr($e->getMessage(),0,500),$m['id']]);}}
echo "Watermark Remover v6 worker started.\n";
try{do{
    if(is_file(ROOT.'/storage/worker.stop')||is_file(ROOT.'/storage/suite.stop')){@unlink(ROOT.'/storage/worker.stop');break;}
    touch(ROOT.'/storage/worker-heartbeat');
    if(!$batchOnly&&time()-$lastMaintenance>30){$lastMaintenance=time();try{retention_sweep();cleanup_abandoned();notify_finished_batches();deliver_notifications();if(function_exists('billing_maintenance'))billing_maintenance();watch_scan();}catch(Throwable $e){error_log('Maintenance: '.$e->getMessage());}}
    $free=@disk_free_space(ROOT.'/storage');if(is_file(ROOT.'/storage/maintenance')||setting('queue_paused',false)||($free!==false&&$free<(int)setting('minimum_free_gb',1)*1073741824)){if($loop)sleep(2);continue;}$job=claim_cleanup_job($batchOnly);
    if(!$job){if(!$batchOnly&&time()-$lastMaintenance>30){$lastMaintenance=time();try{retention_sweep();watch_scan();}catch(Throwable $e){error_log('Maintenance: '.$e->getMessage());}}if($loop)sleep(2);continue;}
    $last=0;$m=$job['media_id']?load_media((int)$job['media_id']):null;$payload=json_decode($job['payload_json'],true)??[];
    $tick=function(?string $progress=null)use($job,$m,&$last){
        if(microtime(true)-$last<.5)return;$last=microtime(true);touch(ROOT.'/storage/worker-heartbeat');sql('UPDATE jobs SET last_heartbeat=UTC_TIMESTAMP() WHERE id=?',[$job['id']]);
        if((int)sql('SELECT cancel_requested FROM jobs WHERE id=?',[$job['id']])->fetchColumn())throw new AppError('Canceled',499);
        if(!$progress||!is_file($progress))return;
        $content=trim(file_get_contents($progress));$meta=json_decode($content,true);
        if(!is_array($meta)){$meta=['stage'=>str_contains($progress,'.prepare.')?'preparing':'cleaning'];if(preg_match_all('/^frame=(\d+)/m',$content,$frames))$meta['frame']=(int)end($frames[1]);}
        if(isset($meta['stage'])&&$m)sql('UPDATE media SET processing_json=? WHERE id=?',[json_encode($meta),$m['id']]);
        $pct=5;if($progress&&is_file($progress)){$content=trim(file_get_contents($progress));if(is_array($meta)&&isset($meta['total'])&&$meta['total']>0)$pct=min(99,(int)(($meta['frame']??0)/$meta['total']*100));elseif(ctype_digit($content))$pct=min(99,(int)$content);elseif(preg_match_all('/out_time_us=(\d+)/',$content,$matches))$pct=min(99,max(1,(int)((float)end($matches[1])/1000000/max(.1,(float)($m['duration']??1))*100)));}
        sql('UPDATE jobs SET progress=? WHERE id=?',[$pct,$job['id']]);if($job['type']==='render')sql('UPDATE media SET progress=? WHERE id=?',[$pct,$job['media_id']]);
    };
    try{
        $result=[];
        if($job['type']==='render'){if (isset($payload['previous_result'])) protect_saved_result($m,$job);sql("UPDATE media SET status='processing',progress=1 WHERE id=?",[$m['id']]);if(!empty($payload['automatic']))automatic_render($m,$tick);else render_v2($m,$tick);$result=visual_quality($m,!empty($payload['automatic']),$tick);verify_result($m,$tick);$tick();$out=media_path($m,'output');clearstatcache(true,$out);settle_usage($m['token'],true);completed_video_source($m['token']);sql("UPDATE media SET status='done',progress=100,output_bytes=?,completed_at=UTC_TIMESTAMP(),expired_at=NULL,error=NULL,automation_json=IF(?,JSON_SET(COALESCE(automation_json,JSON_OBJECT()),'$.finish_revision',CAST(? AS UNSIGNED)),NULL) WHERE id=?",[filesize($out),!empty($payload['automatic'])?1:0,AUTO_FINISH_REVISION,$m['id']]);}
        elseif($job['type']==='preview'){render_v2($m,$tick,true,$payload);sql('UPDATE media SET preview_at=UTC_TIMESTAMP() WHERE id=?',[$m['id']]);$result=['start'=>$payload['start']??0,'duration'=>$payload['duration']??3];}
        elseif($job['type']==='health'){$result=inspect_video($m,$tick);sql('UPDATE media SET health_json=? WHERE id=?',[json_encode($result),$m['id']]);}
        elseif(in_array($job['type'],['detect','track'],true)){$result=analyze_media($m,$job['type'],$tick);if($job['type']==='detect'&&$m['kind']==='video'){try{$health=inspect_video($m,$tick);sql('UPDATE media SET health_json=? WHERE id=?',[json_encode($health),$m['id']]);}catch(Throwable $healthError){if($healthError instanceof AppError&&$healthError->getCode()===499)throw $healthError;sql('UPDATE media SET health_json=? WHERE id=?',[json_encode(['findings'=>['The quick video check could not finish. Run Check video again.'],'scan_seconds'=>0,'incomplete'=>true]),$m['id']]);}}sql('UPDATE media SET '.($job['type']==='detect'?'detection_json':'track_json').'=? WHERE id=?',[json_encode($result),$m['id']]);if($job['type']==='track')$result=['minimum_confidence'=>$result['minimum_confidence'],'samples'=>count($result['points'])];}
        elseif($job['type']==='backup')$result=create_backup((int)$job['user_id'],(bool)($payload['with_media']??false),$tick);
        elseif($job['type']==='restore')$result=restore_backup((int)$job['user_id'],(int)$payload['backup']);
        sql("UPDATE jobs SET status='done',progress=100,result_json=?,completed_at=UTC_TIMESTAMP() WHERE id=?",[json_encode($result),$job['id']]);
        if ($job['type']==='render') {
            if (isset($payload['previous_result'])) discard_saved_result($m,$job);
            @unlink(media_path($m,'live'));
        }
        try {
            if ($job['type']==='render') retention_sweep((int)$job['user_id']);
            audit('job.completed',['job'=>$job['id'],'type'=>$job['type']],(int)$job['user_id']);
        } catch(Throwable $maintenanceError) {
            error_log('Post-render maintenance deferred: '.$maintenanceError->getMessage());
        }
        echo 'Finished '.$job['type'].' job '.$job['id']."\n";
    }catch(Throwable $e){
        // Restore the verified result before scheduling another attempt or reporting failure.
        $previousRestored = $job['type']==='render' && restore_saved_result($job, 'Refinement did not finish. Your previous result is available.');
        if (retry_job($job,$e)) {
            if ($m) {
                if (!$previousRestored && in_array($job['type'],['render','preview'],true))
                    @unlink(media_path($m,$job['type']==='render'?'output':'preview'));
                @unlink(media_path($m,'live'));
            }
            error_log('Job '.$job['id'].' scheduled for retry.');
            close_processing_attempts();
            continue;
        }
        $canceled=$e instanceof AppError && $e->getCode()===499;
        $errorText=mb_substr($e->getMessage(),0,500);
        if ($job['type']==='render' && $m) {
            @unlink(media_path($m,'live'));
            settle_usage($m['token'],false);
            if (!$previousRestored) {
                @unlink(media_path($m,'output'));
                sql('UPDATE media SET status=?,progress=0,output_bytes=0,error=? WHERE id=?',
                    [$canceled?'canceled':'failed',$canceled?null:$errorText,$m['id']]);
            }
        }
        sql('UPDATE jobs SET status=?,progress=0,error=?,completed_at=UTC_TIMESTAMP() WHERE id=?',
            [$canceled?'canceled':'failed',$errorText,$job['id']]);
        error_log('Job '.$job['id'].': '.$errorText);
    }
    close_processing_attempts();
    try{notify_finished_batches();deliver_notifications();}catch(Throwable $noticeError){error_log('Completion notification deferred: '.$noticeError->getMessage());}
}while($loop);}finally{@unlink(ROOT.'/storage/worker-heartbeat');@unlink(ROOT.'/storage/worker.pid');flock($lock,LOCK_UN);fclose($lock);}
