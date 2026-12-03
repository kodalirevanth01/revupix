<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../modules/brand/app/bootstrap.php';
require_once ROOT.'/app/unified.php';
require_once ROOT.'/app/recovery-v9.php';
if(!preg_match('/^watermark_(commerce_acceptance|finish_[a-z0-9_]+)_dev$/',(string)query('SELECT DATABASE()')->fetchColumn()))exit("Use an isolated acceptance database.\n");
$tag=bin2hex(random_bytes(8));
query("INSERT INTO users(name,email,password_hash,role) VALUES('Lease test',?,?,'member')",[$tag.'@example.test',password_hash($tag,PASSWORD_DEFAULT)]);
$uid=(int)db()->lastInsertId();
query("INSERT INTO studio_tasks(user_id,kind,input,status,heartbeat_at) VALUES(?,'transcribe','{}','processing',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 11 MINUTE))",[$uid]);
$id=(int)db()->lastInsertId();$lease=brand_job_lease('studio_tasks',$id);
$other=new PDO(cfg('dsn'),cfg('db_user'),cfg('db_password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$lock=$other->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$lease]);
if(!$lock->fetchColumn())throw new RuntimeException('Cannot hold simulated worker lease');
recover_brand_heartbeat('studio_tasks',$id);
if(one('SELECT status FROM studio_tasks WHERE id=?',[$id])['status']!=='processing')throw new RuntimeException('Healthy worker was requeued');
echo "PASS Long-running caption worker is protected from duplicate execution.\n";
$lock=null;$other=null;
recover_brand_heartbeat('studio_tasks',$id);
$task=one('SELECT * FROM studio_tasks WHERE id=?',[$id]);
if($task['status']!=='queued'||(int)$task['retry_count']!==1||!$task['available_at'])throw new RuntimeException('Interrupted task was not delayed and retried.');
echo "PASS Lost worker lease requeues the interrupted task with backoff.\n";
query("UPDATE studio_tasks SET status='processing',retry_count=5,heartbeat_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 11 MINUTE) WHERE id=?",[$id]);
recover_brand_heartbeat('studio_tasks',$id);
if(one('SELECT status FROM studio_tasks WHERE id=?',[$id])['status']!=='failed')throw new RuntimeException('Retry budget was exceeded.');
echo "PASS Exhausted retry budget records a recoverable failure.\n";

