<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';require ROOT.'/app/media.php';require ROOT.'/app/engine.php';require ROOT.'/app/studio-tasks.php';require ROOT.'/app/premium-tasks.php';
if((int)query("SELECT GET_LOCK(CONCAT(DATABASE(),'_brand_worker'),0)")->fetchColumn()!==1){echo "A worker is already running.\n";exit;}
register_shutdown_function(static function(){try{query("SELECT RELEASE_LOCK(CONCAT(DATABASE(),'_brand_worker'))");}catch(Throwable $e){}});
$loop=in_array('--loop',$argv,true);$generation=setting('worker_generation','1');set_setting('worker_pid',(string)getmypid());$children=[];$stopping=false;
echo "Watermark Studio v5 worker ready.\n";
do {
    if(is_file(dirname(ROOT,2).'/storage/suite.stop')||setting('worker_generation','1')!==$generation)$stopping=true;
    set_setting('worker_heartbeat',(string)time());
    foreach($children as $key=>$child){$state=proc_get_status($child['process']);if(!$state['running']){proc_close($child['process']);if(!brand_retry_interruption($child['table'],(int)$child['id'],'Processing child stopped unexpectedly.',true))query("UPDATE {$child['table']} SET status='failed',error='Processing child stopped unexpectedly. Retry the item.',finished_at=UTC_TIMESTAMP() WHERE id=? AND status='processing'",[$child['id']]);unset($children[$key]);}}
    foreach(['jobs','studio_tasks'] as $table)foreach(query("SELECT id FROM $table WHERE status='processing' AND COALESCE(heartbeat_at,created_at)<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)")->fetchAll() as $stale)recover_brand_heartbeat($table,(int)$stale['id']);
    $launched=false;
    if(!$stopping&&unified_processing_allowed()&&(int)query("SELECT GET_LOCK(CONCAT(DATABASE(),'_suite_media'),0)")->fetchColumn()===1){
        $limit=max(1,min(8,(int)platform_setting('brand_workers',2)));
        foreach(['job'=>'jobs','task'=>'studio_tasks'] as $kind=>$table){$active=(int)query("SELECT COUNT(*) FROM $table WHERE status='processing'")->fetchColumn();$slots=$kind==='job'?$limit:1;
            while($active<$slots){$row=unified_claim_work($kind);if(!$row)break;
                $p=proc_open([PHP_BINARY,ROOT.'/worker/job.php',$kind,(string)$row['id']],[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',storage('logs/worker-children.log'),'a'],2=>['file',storage('logs/worker-children.log'),'a']],$pipes,ROOT,null,['bypass_shell'=>true,'create_new_console'=>false]);
                if(!is_resource($p)){if(!brand_retry_interruption($table,(int)$row['id'],'Could not start processing child.',true))query("UPDATE $table SET status='failed',error='Could not start processing child.',finished_at=UTC_TIMESTAMP() WHERE id=?",[$row['id']]);break;}
                $children[$kind.$row['id']]=['process'=>$p,'table'=>$table,'id'=>$row['id']];$active++;$launched=true;
            }
        }
        try{premium_maintenance();}catch(Throwable $e){error_log('Maintenance: '.$e->getMessage());}finally{query("SELECT RELEASE_LOCK(CONCAT(DATABASE(),'_suite_media'))");}
    }
    if($stopping&&!$children)break;
    if($loop||$children)usleep(500000);
}while($loop||$children||$launched);
