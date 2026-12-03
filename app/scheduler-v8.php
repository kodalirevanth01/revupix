<?php
declare(strict_types=1);
function claim_cleanup_job(int $batchOnly=0):?array {
    $mediaLock=(string)sql("SELECT CONCAT(DATABASE(),'_suite_media')")->fetchColumn();
    if((int)sql('SELECT GET_LOCK(?,0)',[$mediaLock])->fetchColumn()!==1)return null;
    $dispatchLock=(string)sql("SELECT CONCAT(DATABASE(),'_suite_dispatch')")->fetchColumn();$dispatchHeld=false;
    try {
        if(is_file(ROOT.'/storage/maintenance')||(int)sql("SELECT COUNT(*) FROM jobs WHERE status='running' AND type IN ('backup','restore')")->fetchColumn())return null;
        $dispatchHeld=(int)sql('SELECT GET_LOCK(?,0)',[$dispatchLock])->fetchColumn()===1;
        if(!$dispatchHeld)return null;
        $candidates=sql("SELECT id,user_id,type FROM (
            SELECT j.id,j.user_id,j.type,u.last_dispatch_at,j.priority,
                ROW_NUMBER() OVER(PARTITION BY j.user_id ORDER BY j.priority DESC,j.id) AS queue_rank
            FROM jobs j JOIN users u ON u.id=j.user_id LEFT JOIN media m ON m.id=j.media_id
            WHERE j.status='queued' AND u.active=1 AND (j.available_at IS NULL OR j.available_at<=UTC_TIMESTAMP())
                AND (?=0 OR m.batch_id=?)
                AND (j.media_id IS NULL OR NOT EXISTS(SELECT 1 FROM jobs active_job WHERE active_job.media_id=j.media_id AND active_job.status='running'))
        ) candidates WHERE queue_rank=1 ORDER BY last_dispatch_at,priority DESC,id LIMIT 100",[$batchOnly,$batchOnly])->fetchAll();
        foreach($candidates as $candidate){
            if(!dispatch_allowed((int)$candidate['user_id']))continue;
            if(in_array($candidate['type'],['backup','restore'],true)
                &&(int)sql("SELECT (SELECT COUNT(*) FROM jobs WHERE status='running')+(SELECT COUNT(*) FROM brand_jobs WHERE status='processing')+(SELECT COUNT(*) FROM brand_studio_tasks WHERE status='processing')")->fetchColumn())continue;
            db()->beginTransaction();
            try {
                $job=sql("SELECT * FROM jobs WHERE id=? AND status='queued' FOR UPDATE",[$candidate['id']])->fetch();
                if(!$job){db()->commit();continue;}
                sql("UPDATE jobs SET status='running',started_at=UTC_TIMESTAMP(),attempts=attempts+1,last_heartbeat=UTC_TIMESTAMP(),error=NULL WHERE id=?",[$job['id']]);
                sql('UPDATE users SET last_dispatch_at=UTC_TIMESTAMP(6) WHERE id=?',[$job['user_id']]);
                sql("INSERT INTO processing_attempts(user_id,engine,job_id,started_at) VALUES(?,'clean',?,UTC_TIMESTAMP(6))",[$job['user_id'],$job['id']]);
                db()->commit();return $job;
            }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
        }
        return null;
    } finally {
        if($dispatchHeld)sql('SELECT RELEASE_LOCK(?)',[$dispatchLock]);
        sql('SELECT RELEASE_LOCK(?)',[$mediaLock]);
    }
}
function close_processing_attempts():void{
 foreach(['clean'=>['jobs','completed_at','done','running'],'brand'=>['brand_jobs','finished_at','completed','processing'],'task'=>['brand_studio_tasks','finished_at','completed','processing']]as $engine=>[$table,$end,$success,$running])sql("UPDATE processing_attempts p JOIN $table j ON j.id=p.job_id SET p.finished_at=COALESCE(j.$end,UTC_TIMESTAMP(6)),p.status=IF(j.status=?, 'completed',IF(j.status='queued','retry',j.status)) WHERE p.engine=? AND p.finished_at IS NULL AND j.status<>?",[$success,$engine,$running]);
}
function processing_customer_metrics():array{close_processing_attempts();return sql("SELECT u.id,u.name,COUNT(p.id) AS attempts,SUM(p.status='completed') AS completed,SUM(p.status='failed') AS failed,COALESCE(SUM(TIMESTAMPDIFF(MICROSECOND,p.started_at,COALESCE(p.finished_at,UTC_TIMESTAMP(6)))/1000000),0) AS processing_seconds FROM users u LEFT JOIN processing_attempts p ON p.user_id=u.id AND p.started_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY) GROUP BY u.id ORDER BY processing_seconds DESC LIMIT 100")->fetchAll();}
