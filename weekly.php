<?php
declare(strict_types=1);
require __DIR__.'/../app/product.php';
if(PHP_SAPI!=='cli'||sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')throw new RuntimeException('Development database required.');
$checks=0;function ok(bool $v,string $label):void{global $checks;if(!$v)throw new RuntimeException($label);echo 'PASS '.$label."\n";$checks++;}
function reserve(array $m,int $id):void{db()->beginTransaction();try{reserve_video($m,$id);db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}}
function clip():array{return ['kind'=>'video','token'=>bin2hex(random_bytes(16))];}
if(($argv[1]??'')==='--race'){
    try{db()->beginTransaction();$m=clip();reserve_video($m,(int)$argv[2]);usleep(250000);settle_usage($m['token'],true);db()->commit();echo 'ADMITTED';}catch(AppError $e){db()->rollBack();echo $e->getCode()===402?'BLOCKED':'ERROR';}exit;
}
$settings=[];foreach(['free_videos','ip_free_videos','enforce_ip']as $k)$settings[$k]=setting($k);
put_setting('free_videos',200);put_setting('ip_free_videos',200);put_setting('enforce_ip',true);
$email='weekly-'.bin2hex(random_bytes(5)).'@example.test';$ip=identity_hash('192.0.2.'.random_int(1,250).'-'.bin2hex(random_bytes(5)));
sql("INSERT INTO users(name,email,password,role,email_verified_at,created_ip) VALUES(?,?,?,'user',UTC_TIMESTAMP(),?)",['Weekly test',$email,password_hash('WeeklyFixture!2026',PASSWORD_DEFAULT),$ip]);$id=(int)db()->lastInsertId();
try{
 $before=free_week(new DateTimeImmutable('2026-11-22T18:29:59Z'));$after=free_week(new DateTimeImmutable('2026-11-22T18:30:00Z'));
 ok($before['key']==='week:2026-11-16'&&$after['key']==='week:2026-11-23','Weekly boundary is Monday 00:00 India time');
 ok($before['end']===$after['start'],'Consecutive weeks have no overlap or gap');
 $a=account_plan($id);ok($a['limit']===200&&$a['remaining']===200&&$a['period']==='week','New account receives 200 weekly videos');
 $m=clip();reserve($m,$id);$a=account_plan($id);ok($a['used']===0&&$a['reserved']===1&&$a['remaining']===199,'Queue reserves one credit');
 settle_usage($m['token'],true);$a=account_plan($id);ok($a['used']===1&&$a['reserved']===0&&$a['remaining']===199,'Successful video counted once');
 settle_usage($m['token'],true);reserve($m,$id);ok(account_plan($id)['used']===1&&account_plan($id)['reserved']===0,'Duplicate completion and reprocessing cannot double-charge');
 $failed=clip();reserve($failed,$id);settle_usage($failed['token'],false);ok(account_plan($id)['remaining']===199,'Failed or cancelled work returns its credit');
 reserve(['kind'=>'image','token'=>bin2hex(random_bytes(16))],$id);ok(account_plan($id)['remaining']===199,'Images do not consume video credits');
 for($i=1;$i<200;$i++){$c=clip();reserve($c,$id);settle_usage($c['token'],true);}
 ok(account_plan($id)['used']===200&&account_plan($id)['remaining']===0,'All 200 completed videos are persisted and counted');
 $denied=false;try{reserve(clip(),$id);}catch(AppError $e){$denied=$e->getCode()===402;}ok($denied,'Video 201 is blocked on the server');
 $future=(new DateTimeImmutable(free_week()['end'].' UTC'))->modify('+1 second');$next=account_plan($id,$future);ok($next['used']===0&&$next['reserved']===0&&$next['remaining']===200,'Next week automatically receives 200 without a reset job');
 reserve($m,$id);ok(account_plan($id)['used']===200,'Reprocessing remains allowed when credits are exhausted');
 put_setting('free_videos',250);put_setting('ip_free_videos',250);ok(account_plan($id)['remaining']===50&&account_plan($id)['used']===200,'Admin limit increase preserves existing usage');
 put_setting('free_videos',100);ok(account_plan($id)['remaining']===0,'Lowering a limit cannot create a negative balance');
 $oldKey='email:'.identity_hash($email).':week:2000-01-03';sql('INSERT INTO usage_counters(scope_key,reserved) VALUES(?,1)',[$oldKey]);$late=clip();sql("INSERT INTO usage_reservations(media_token,user_id,keys_json,state,period_start,period_end) VALUES(?,?,?,'reserved','2000-01-02 18:30:00','2000-01-09 18:30:00')",[$late['token'],$id,json_encode([$oldKey])]);settle_usage($late['token'],true);ok((int)sql('SELECT used FROM usage_counters WHERE scope_key=?',[$oldKey])->fetchColumn()===1&&account_plan($id)['used']===200,'Work completed after rollover settles its original reservation period');
 $safe=public_account($id);ok(!isset($safe['keys'])&&isset($safe['reset_at'],$safe['reset_timezone']),'Public counter exposes reset details without identity hashes');
 $json=json_encode($safe);ok(!str_contains($json,$ip),'Shared IP hash is not exposed');
 put_setting('free_videos',201);put_setting('ip_free_videos',201);$children=[];
 for($i=0;$i<2;$i++){$p=proc_open([cfg('php'),__FILE__,'--race',(string)$id],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$children[]=[$p,$pipes];}
 $results=[];foreach($children as [$p,$pipes]){$results[]=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException($error);}sort($results);
 ok($results===['ADMITTED','BLOCKED']&&account_plan($id)['used']===201,'Concurrent requests cannot spend the last credit twice');
 echo 'ALL '.$checks." WEEKLY QUOTA CHECKS PASSED\n";
}finally{foreach($settings as $k=>$v)put_setting($k,$v);}
