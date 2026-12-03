<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/suite-queue.php';
require_once __DIR__.'/../app/workflows-v8.php';
if(!preg_match('/^watermark_(commerce_acceptance|finish_[a-z0-9_]+)_dev$/',(string)sql('SELECT DATABASE()')->fetchColumn()))exit("Use an isolated acceptance database.\n");
function wf_check(bool $ok,string $name):void{
    if(!$ok)throw new RuntimeException('FAIL '.$name);
    echo 'PASS '.$name."\n";
}
$name=bin2hex(random_bytes(7));
sql('INSERT INTO users(name,email,password,email_verified_at) VALUES(?,?,?,UTC_TIMESTAMP())',['Recovery test',$name.'@example.test',password_hash($name,PASSWORD_DEFAULT)]);
$uid=(int)db()->lastInsertId();
sql('INSERT INTO batches(name,user_id,mask_json) VALUES(?,?,?)',['Recovery fixture',$uid,'{}']);
$batch=(int)db()->lastInsertId();
sql("INSERT INTO media(batch_id,name,token,kind,mime,expected_bytes,status,width,height,duration,completed_at) VALUES(?,'Source.mp4',?,'video','video/mp4',1,'done',320,180,1,UTC_TIMESTAMP())",[$batch,bin2hex(random_bytes(16))]);
$media=load_media((int)db()->lastInsertId());
run_process([cfg('ffmpeg'),'-hide_banner','-loglevel','error','-y','-f','lavfi','-i','testsrc2=size=320x180:rate=12:duration=1','-c:v','libx264','-pix_fmt','yuv420p','-f','mp4',media_path($media,'source')],40);
copy(media_path($media,'source'),media_path($media,'output'));$bytes=filesize(media_path($media,'source'));
sql('UPDATE media SET source_bytes=?,output_bytes=?,expected_bytes=? WHERE id=?',[$bytes,$bytes,$bytes,$media['id']]);
db()->beginTransaction();reserve_video($media,$uid);settle_usage($media['token'],true);db()->commit();
workflow_save($uid,['name'=>'Recovery QA','formats'=>['source','landscape'],'default'=>true,'captions'=>false]);
workflow_attach($uid,(int)$media['id']);
$run=(int)sql('SELECT id FROM workflow_runs WHERE media_id=?',[$media['id']])->fetchColumn();
workflow_tick();
$enqueued=json_decode((string)sql('SELECT job_ids FROM workflow_runs WHERE id=?',[$run])->fetchColumn(),true);
wf_check(is_array($enqueued)&&count($enqueued)===2,'Normal workflow entry created two distinct export jobs');
$brand=suite_profile($uid);
$project=(int)sql('SELECT project_id FROM workflow_runs WHERE id=?',[$run])->fetchColumn();
sql("UPDATE brand_jobs SET status='failed',error='Fixture interrupted export',finished_at=UTC_TIMESTAMP() WHERE id=?",[$enqueued[1]]);
suite_queue_tick();run_process([cfg('php'),ROOT.'/modules/brand/worker/queue.php'],180);
$first=sql('SELECT status,output_path FROM brand_jobs WHERE id=?',[$enqueued[0]])->fetch();
wf_check($first['status']==='completed'&&is_file(ROOT.'/modules/brand/storage/'.$first['output_path']),'First export produced real media');
$hash=hash_file('sha256',ROOT.'/modules/brand/storage/'.$first['output_path']);
sql('UPDATE workflow_runs SET available_at=NULL WHERE id=?',[$run]);workflow_tick();
wf_check(sql('SELECT status FROM workflow_runs WHERE id=?',[$run])->fetchColumn()==='failed','Coordinator surfaced the failed export stage');
try{workflow_retry($uid+999999,$run);throw new RuntimeException('Rejected owner check missing.');}catch(AppError $e){wf_check($e->getCode()===404,'Another account cannot resume the run');}
workflow_retry($uid,$run);
wf_check(sql('SELECT status FROM brand_jobs WHERE id=?',[$enqueued[1]])->fetchColumn()==='queued','Resume requeued the interrupted export');
suite_queue_tick();run_process([cfg('php'),ROOT.'/modules/brand/worker/queue.php'],180);
sql('UPDATE workflow_runs SET available_at=NULL WHERE id=?',[$run]);suite_queue_tick();
$last=sql('SELECT * FROM workflow_runs WHERE id=?',[$run])->fetch();
wf_check($last['status']==='done'&&json_decode($last['job_ids'],true)===$enqueued&&(int)$last['project_id']===$project,'Both stages completed with the original project and job identities');
wf_check(hash_file('sha256',ROOT.'/modules/brand/storage/'.$first['output_path'])===$hash,'Completed output bytes were preserved across resume');
$second=sql('SELECT output_path FROM brand_jobs WHERE id=?',[$enqueued[1]])->fetchColumn();$info=probe_media(ROOT.'/modules/brand/storage/'.$second);
wf_check($info['width']===1920&&$info['height']===1080,'Recovered export has the requested dimensions');
wf_check((int)account_plan($uid)['used']===1,'Original and both exports consumed one video credit');
try{workflow_retry($uid,$run);throw new RuntimeException('Completed run allowed retry.');}catch(AppError $e){wf_check($e->getCode()===409,'Completed workflows cannot be duplicated by replay');}
sql("INSERT INTO brand_studio_tasks(user_id,kind,input,status,error,retry_count) VALUES(?,'transcribe','{}','failed','Interrupted',2)",[$brand]);
$task=(int)db()->lastInsertId();
sql("UPDATE workflow_runs SET status='failed',task_id=? WHERE id=?",[$task,$run]);
workflow_retry($uid,$run);
wf_check(sql('SELECT status FROM brand_studio_tasks WHERE id=?',[$task])->fetchColumn()==='queued'&&(int)sql('SELECT task_id FROM workflow_runs WHERE id=?',[$run])->fetchColumn()===$task,'A failed caption task is requeued in place with its original id');
sql("UPDATE brand_studio_tasks SET status='cancelled' WHERE id=?",[$task]);
sql("UPDATE workflow_runs SET status='cancelled' WHERE id=?",[$run]);

