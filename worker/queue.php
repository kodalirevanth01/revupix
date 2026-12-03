<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/quality.php';
require_once __DIR__.'/../app/experience.php';
require_once __DIR__.'/../app/billing.php';

/** A live child holds its per-job lock even if its coordinator is restarted. */
function recover_cleanup_child(int $id): void {
    $key='cleanup-job:'.substr(hash('sha256',(string)sql('SELECT DATABASE()')->fetchColumn()),0,24).':'.$id;
    if((int)sql('SELECT GET_LOCK(?,0)',[$key])->fetchColumn()!==1)return;
    try {
        $job=sql("SELECT j.*,m.token FROM jobs j LEFT JOIN media m ON m.id=j.media_id WHERE j.id=? AND j.status='running'",[$id])->fetch();
        if(!$job)return;
        $retry=(int)$job['attempts']<min((int)$job['max_attempts'],max(1,(int)setting('job_retry_limit',2)))
            &&!$job['cancel_requested']&&in_array($job['type'],['render','preview','detect','track','health'],true);
        $restored=$job['type']==='render'&&restore_saved_result($job,$retry?null:'Processing was interrupted. Your previous result is available.');
        sql('UPDATE jobs SET status=?,error=?,started_at=NULL,completed_at=IF(?,NULL,UTC_TIMESTAMP()) WHERE id=? AND status=\'running\'',
            [$retry?'queued':($job['cancel_requested']?'canceled':'failed'),$retry?'Recovered after interruption.':'Interrupted; retry from the studio.',$retry?1:0,$id]);
        if($job['type']==='render'){
            if($retry||!$restored)sql('UPDATE media SET status=?,progress=0 WHERE id=?',[$retry?'queued':($job['cancel_requested']?'canceled':'failed'),$job['media_id']]);
            if(!$retry&&$job['token'])settle_usage($job['token'],false);
        }
        close_processing_attempts();
    } finally { sql('SELECT RELEASE_LOCK(?)',[$key]); }
}

$lock=fopen(ROOT.'/storage/worker.lock','c');
if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit("Cleanup coordinator already running.\n");
file_put_contents(ROOT.'/storage/worker.pid',json_encode(['pid'=>getmypid(),'root'=>realpath(ROOT),'version'=>6]));
$options=getopt('',['loop','batch:']);$loop=isset($options['loop']);$batchOnly=(int)($options['batch']??0);
$children=[];$stopping=false;$lastMaintenance=0;
echo "Revupix cleanup pool ready.\n";
try {
    do {
        if(is_file(ROOT.'/storage/worker.stop')||is_file(ROOT.'/storage/suite.stop'))$stopping=true;
        touch(ROOT.'/storage/worker-heartbeat');
        foreach($children as $id=>$process){
            if(!proc_get_status($process)['running']){proc_close($process);unset($children[$id]);recover_cleanup_child((int)$id);}
        }
        if($stopping){if(!$children)break;usleep(500000);continue;}
        if(time()-$lastMaintenance>=30){
            $lastMaintenance=time();
            foreach(sql("SELECT id FROM jobs WHERE status='running' AND COALESCE(last_heartbeat,started_at,created_at)<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)")->fetchAll(PDO::FETCH_COLUMN) as $id)recover_cleanup_child((int)$id);
            if(!$batchOnly){
                $mediaLock=(string)sql("SELECT CONCAT(DATABASE(),'_suite_media')")->fetchColumn();
                if((int)sql('SELECT GET_LOCK(?,0)',[$mediaLock])->fetchColumn()===1)try{
                    if(!is_file(ROOT.'/storage/maintenance')&&!(int)sql("SELECT COUNT(*) FROM jobs WHERE status='running' AND type IN ('backup','restore')")->fetchColumn()){cleanup_abandoned();watch_scan();}
                }catch(Throwable $error){error_log('Cleanup maintenance: '.$error->getMessage());}
                finally{sql('SELECT RELEASE_LOCK(?)',[$mediaLock]);}
            }
        }
        $free=@disk_free_space(ROOT.'/storage');$launched=false;
        if(!is_file(ROOT.'/storage/maintenance')&&!setting('queue_paused',false)&&($free===false||$free>=(int)setting('minimum_free_gb',1)*1073741824)){
            $limit=max(1,min(8,(int)setting('cleanup_workers',2)));
            while((int)sql("SELECT COUNT(*) FROM jobs WHERE status='running'")->fetchColumn()<$limit){
                $job=claim_cleanup_job($batchOnly);if(!$job)break;
                $log=ROOT.'/storage/logs/cleanup-jobs.log';
                $process=proc_open([PHP_BINARY,ROOT.'/worker/cleanup-job.php',(string)$job['id']],
                    [0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,ROOT,null,
                    ['bypass_shell'=>true,'create_new_console'=>false]);
                if(!is_resource($process)){recover_cleanup_child((int)$job['id']);break;}
                $children[(int)$job['id']]=$process;$launched=true;
            }
        }
        if($loop||$children)usleep(500000);
    }while($loop||$children||$launched);
}finally{
    @unlink(ROOT.'/storage/worker.stop');@unlink(ROOT.'/storage/worker-heartbeat');@unlink(ROOT.'/storage/worker.pid');
    flock($lock,LOCK_UN);fclose($lock);
}
