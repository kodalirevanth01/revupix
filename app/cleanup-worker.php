<?php
declare(strict_types=1);

/** Executed only by a claimed job child; the coordinator maintains its own heartbeat. */
function cleanup_execute_job(array $job): void {
    $last=0;$m=$job['media_id']?load_media((int)$job['media_id']):null;$payload=json_decode($job['payload_json'],true)??[];
    $tick=function(?string $progress=null)use($job,$m,&$last){
        if(microtime(true)-$last<.5)return;$last=microtime(true);sql('UPDATE jobs SET last_heartbeat=UTC_TIMESTAMP() WHERE id=?',[$job['id']]);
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
        if($m&&!is_file(media_path($m,'source'))){require_once __DIR__.'/cloud-storage.php';cloud_storage_restore((int)$job['user_id'],'cleanup',(int)$m['id'],'source');}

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
            if ($job['type']==='render') {
                require_once __DIR__.'/cloud-storage.php';
                if (cloud_storage_ready()) cloud_storage_enqueue_source((int)$job['user_id'],'cleanup',(int)$m['id'],'output');
                // Retention runs in the supervisor under the backup/media lock.
            }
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
            return;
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

}
