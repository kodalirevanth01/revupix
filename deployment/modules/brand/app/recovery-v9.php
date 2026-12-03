<?php
declare(strict_types=1);
function brand_retry_interruption(string $table,int $id,string $message,bool $crash=false):bool {
 if(!in_array($table,['jobs','studio_tasks'],true))return false;
 $row=one("SELECT * FROM $table WHERE id=?",[$id]);if(!$row||$row['status']!=='processing'||!empty($row['cancel_requested']))return false;
 if($table==='studio_tasks'&&!in_array($row['kind'],['analyze','quality','transcribe','archive','duplicates'],true))return false;
 if(!$crash&&!preg_match('/temporar|busy|timeout|timed out|deadlock|lock wait|cannot allocate|sharing violation|connection/i',$message))return false;
 $count=(int)$row['retry_count'];if($count>=max(1,min(5,(int)platform_setting('job_retry_limit',2))))return false;
 $extra=$table==='jobs'?',suite_ready=0,suite_settled=0,suite_notified=0,progress=0':'';
 query("UPDATE $table SET status='queued',retry_count=retry_count+1,available_at=?,error=?,started_at=NULL,finished_at=NULL,heartbeat_at=NULL$extra WHERE id=? AND status='processing'",[gmdate('Y-m-d H:i:s',time()+30*(2**$count)),'Temporary interruption; automatic retry scheduled.',$id]);return true;
}

function brand_job_lease(string $table,int $id):string {
    $database=query('SELECT DATABASE()')->fetchColumn();
    return 'brand-run:'.substr(hash('sha256',$database.'/'.$table.'/'.$id),0,48);
}
function recover_brand_heartbeat(string $table,int $id):void {
    $lease=brand_job_lease($table,$id);
    if(!(int)query('SELECT GET_LOCK(?,0)',[$lease])->fetchColumn())return;
    try{
        $row=one("SELECT id FROM $table WHERE id=? AND status='processing' AND COALESCE(heartbeat_at,created_at)<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)",[$id]);
        if(!$row)return;
        if(!brand_retry_interruption($table,$id,'Processing heartbeat expired.',true)){
            query("UPDATE $table SET status='failed',error='Processing heartbeat expired. Retry the item.',finished_at=UTC_TIMESTAMP() WHERE id=? AND status='processing'",[$id]);
        }
    }finally{query('SELECT RELEASE_LOCK(?)',[$lease]);}
}
