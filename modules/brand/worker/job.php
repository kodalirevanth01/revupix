<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';require ROOT.'/app/media.php';require ROOT.'/app/engine.php';require ROOT.'/app/studio-tasks.php';require ROOT.'/app/premium-tasks.php';
$type=$argv[1]??'';$id=(int)($argv[2]??0);$table=$type==='job'?'jobs':'studio_tasks';$lease=brand_job_lease($table,$id);
if(!(int)query('SELECT GET_LOCK(?,0)',[$lease])->fetchColumn())exit;
try{
$row=one("SELECT * FROM $table WHERE id=? AND status='processing'",[$id]);if(!$row)exit;
if($type==='job'){process_job($row);try{premium_finished($row);}catch(Throwable $e){error_log('Post-export tasks: '.$e->getMessage());}}
else studio_task_process($row);

}finally{query('SELECT RELEASE_LOCK(?)',[$lease]);}
