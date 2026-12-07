<?php
declare(strict_types=1);
require_once __DIR__.'/export-options.php';
require_once __DIR__.'/studio-export.php';
require_once __DIR__.'/recovery-v9.php';
function export_command(array $job,array $source,string $target):array { return studio_export_command($job,$source,$target); }
function process_job(array $job): void {
    $id=(int)$job['id'];$target=null;$process=null;$pipes=[];$progressPath=storage('logs/progress-'.$id.'.txt');$usedHardware=false;
    try {
        $source=own('assets',(int)$job['asset_id'],(int)$job['user_id']);premium_quota((int)$job['user_id'],1048576);if(!empty($job['output_path'])&&is_file(storage($job['output_path'])))@unlink(storage($job['output_path']));$duration=job_duration($job,$source);$ext=$source['kind']==='video'?($job['mode']==='lossless'?'mkv':'mp4'):'png';
        $relative='exports/'.bin2hex(random_bytes(20)).'.'.$ext;$target=storage($relative);$log=storage('logs/job-'.$id.'.log');if($source['kind']==='video'&&!isset($job['_r02_care'])){
            $heartbeat=static function()use($id):void{
                $row=one('SELECT cancel_requested FROM jobs WHERE id=?',[$id]);if(!$row||$row['cancel_requested'])throw new AppError('Cancelled during video health scan.',499);
                query('UPDATE jobs SET heartbeat_at=UTC_TIMESTAMP() WHERE id=?',[$id]);set_setting('worker_heartbeat',(string)time());
            };
            $heartbeat();$job['_r02_care']=r02_brand_job_care($job,$source,$heartbeat);$heartbeat();
        }
        $args=export_command($job,$source,$target);$progressIndex=array_search('-progress',$args,true);$args[$progressIndex+1]=$progressPath;$usedHardware=(bool)array_intersect(['h264_nvenc','h264_qsv','h264_amf'],$args);
        query('UPDATE jobs SET output_path=?,output_bytes=0 WHERE id=?',[$relative,$id]);
        $process=proc_open($args,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',storage('logs/job-stdout-'.$id.'.log'),'w'],2=>['file',$log,'w']],$pipes,ROOT,null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Could not start FFmpeg.');
        $buffer='';$lastBeat=0;$exit=-1;$cancelled=false;$start=time();
        while(true){
            $buffer=(string)@file_get_contents($progressPath);
            if(time()-$lastBeat>=1){$lastBeat=time();$row=one('SELECT cancel_requested FROM jobs WHERE id=?',[$id]);
                if(!$row||$row['cancel_requested']){$cancelled=true;proc_terminate($process);break;}
                $progress=1;$eta=null;if(preg_match_all('/out_time_us=(\d+)/',$buffer,$matches)&&$duration>0){$rendered=max(0,(float)end($matches[1])/1000000);$progress=min(99,(int)($rendered/$duration*100));if($rendered>0.1&&time()-$start>2)$eta=max(0,(int)round(($duration-$rendered)*(time()-$start)/$rendered));}
                clearstatcache(true,$target);$bytes=is_file($target)?filesize($target):0;query('UPDATE jobs SET progress=GREATEST(progress,?),eta_seconds=?,output_bytes=?,heartbeat_at=UTC_TIMESTAMP() WHERE id=?',[$progress,$eta,$bytes,$id]);premium_quota((int)$job['user_id'],0);set_setting('worker_heartbeat',(string)time());if(strlen($buffer)>100000)$buffer=substr($buffer,-50000);
            }
            $status=proc_get_status($process);if(!$status['running']){$exit=$status['exitcode'];break;}
            if($usedHardware&&time()-$start>120&&!preg_match('/out_time_us=[1-9]/',$buffer)){proc_terminate($process);throw new RuntimeException('Hardware encoder did not make progress.');}
            if(time()-$start>86400){proc_terminate($process);throw new RuntimeException('Export exceeded the 24-hour processing limit.');}usleep(150000);
        }
        $closed=proc_close($process);$process=null;if($exit<0)$exit=$closed;
        $cancelled=$cancelled||(bool)(one('SELECT cancel_requested FROM jobs WHERE id=?',[$id])['cancel_requested']??true);
        if($cancelled){@unlink($target);query("UPDATE jobs SET status='cancelled',output_path=NULL,output_bytes=NULL,finished_at=UTC_TIMESTAMP() WHERE id=?",[$id]);return;}
        if($exit!==0||!is_file($target)||filesize($target)===0)throw new RuntimeException('FFmpeg could not finish this export. '.mb_substr(trim(@file_get_contents($log)?:''),-1500));
        $edit=studio_settings((json_decode($job['options']??'null',true)['edit']??null),$source,(int)$job['user_id']);[$expectedW,$expectedH]=studio_dimensions($edit,$source);$verified=probe($target);if($verified['width']!==$expectedW||$verified['height']!==$expectedH)throw new RuntimeException('Output dimensions did not match the requested size.');
        if($source['kind']==='video'&&abs($verified['duration']-$duration)>.3)throw new RuntimeException('Output duration did not match the requested duration.');
        if($source['kind']==='video'){$options=export_options(json_decode($job['options']??'null',true),$source);$inputMeta=json_decode($source['metadata']??'null',true)?:probe(storage($source['path']))['metadata'];$concat=!$options['preview']&&($edit['intro_id']||$edit['outro_id']);$expectedAudio=$options['audio']==='mute'?0:($concat?1:count($inputMeta['audio']));if(count($verified['metadata']['audio'])!==$expectedAudio)throw new RuntimeException('Output audio streams did not match the requested audio mode.');}
        $verified['encoder']=$usedHardware?'hardware':'cpu';$verified['fallback_reason']=$job['premium_fallback']??null;$verified['render_seconds']=time()-$start;$verified['verified']=true;if($source['kind']==='video')$verified['video_care']=['timing_normalized'=>true,'audio_timing_repaired'=>$expectedAudio>0,'health_scans'=>$job['_r02_care']??[]];
        $updated=query("UPDATE jobs SET status='completed',progress=100,eta_seconds=0,output_path=?,output_bytes=?,output_metadata=?,finished_at=UTC_TIMESTAMP(),error=NULL WHERE id=? AND cancel_requested=0",[$relative,filesize($target),json_encode($verified),$id]);
        if(!$updated->rowCount()){@unlink($target);query("UPDATE jobs SET status='cancelled',output_path=NULL,output_bytes=NULL,finished_at=UTC_TIMESTAMP() WHERE id=?",[$id]);}
    }catch(Throwable $e){if(is_resource($process)){proc_terminate($process);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($process);}if($target&&is_file($target))@unlink($target);if($e instanceof AppError&&$e->getCode()===499){query("UPDATE jobs SET status='cancelled',output_path=NULL,output_bytes=NULL,error=NULL,finished_at=UTC_TIMESTAMP() WHERE id=?",[$id]);return;}if($usedHardware&&(str_contains($e->getMessage(),'FFmpeg')||str_contains($e->getMessage(),'Hardware'))&&empty($job['premium_fallback'])&&!(one('SELECT cancel_requested FROM jobs WHERE id=?',[$id])['cancel_requested']??true)){$opts=json_decode($job['options']??'{}',true);$opts['encoder']='cpu';$job['options']=json_encode($opts);$job['premium_fallback']='Hardware encoding failed; rendered with CPU.';process_job($job);return;}if(brand_retry_interruption('jobs',$id,$e->getMessage()))return;error_log('Job '.$id.': '.$e->getMessage());query("UPDATE jobs SET status='failed',output_path=NULL,output_bytes=NULL,error=?,finished_at=UTC_TIMESTAMP() WHERE id=?",[mb_substr($e->getMessage(),0,2000),$id]);}finally{ @unlink($progressPath);$ass=storage('tmp/captions-'.$id.'.ass');if(is_file($ass))@unlink($ass); }
}
