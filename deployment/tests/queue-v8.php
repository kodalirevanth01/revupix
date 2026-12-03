<?php
declare(strict_types=1);require __DIR__.'/../app/suite-queue.php';
if(PHP_SAPI!=='cli'||sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')exit(1);
if((int)sql("SELECT COUNT(*) FROM jobs WHERE status IN ('queued','running')")->fetchColumn())throw new RuntimeException('Finish development queue before fairness test.');
$users=[];$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label."\n";$n++;}
try{
 for($i=0;$i<2;$i++){sql("INSERT INTO users(name,email,password,email_verified_at) VALUES('Queue fixture',?,'unusable',UTC_TIMESTAMP())",[bin2hex(random_bytes(8)).'@example.test']);$users[]=(int)db()->lastInsertId();}
 for($i=0;$i<120;$i++)sql("INSERT INTO jobs(user_id,type,payload_json) VALUES(?,'health','{}')",[$users[0]]);sql("INSERT INTO jobs(user_id,type,payload_json) VALUES(?,'health','{}')",[$users[1]]);
 $first=claim_cleanup_job();check((int)$first['user_id']===$users[0],'First eligible customer starts');$second=claim_cleanup_job();check((int)$second['user_id']===$users[1],'A second customer is served despite a 120-job backlog and first customer cap');check(claim_cleanup_job()===null,'Both free customers stop dispatching at their concurrency cap');
 sql("UPDATE jobs SET status='done',completed_at=UTC_TIMESTAMP() WHERE id IN (?,?)",[$first['id'],$second['id']]);close_processing_attempts();$third=claim_cleanup_job();check((int)$third['user_id']===$users[0],'Next waiting source runs after a slot is released');check((int)sql('SELECT COUNT(*) FROM processing_attempts WHERE user_id IN (?,?)', $users)->fetchColumn()===3,'Each dispatch records an operational attempt');
 echo "ALL $n FAIR QUEUE CHECKS PASSED\n";
}finally{foreach($users as $id)sql('DELETE FROM users WHERE id=?',[$id]);}
