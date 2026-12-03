<?php
declare(strict_types=1);
// No provider traffic. Requires a separately installed disposable application.
if (PHP_SAPI!=='cli' || getenv('CLOUD_STORAGE_TEST_ALLOW')!=='1') exit("Set CLOUD_STORAGE_TEST_ALLOW=1 and use an isolated revupix_cloud_test_<8 hex> database.\n");
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/suite.php';
require_once __DIR__.'/../app/cloud-storage.php';
$database=(string)sql('SELECT DATABASE()')->fetchColumn();
if (!preg_match('/^revupix_cloud_test_[0-9a-f]{8}$/D',$database)) throw new RuntimeException('Refusing to mutate a non-disposable cloud test database.');
require __DIR__.'/../bin/migrate-cloud-storage.php';
$usersBefore=(int)sql('SELECT COUNT(*) FROM users')->fetchColumn();
require __DIR__.'/../bin/migrate-cloud-storage.php';
if ((int)sql('SELECT COUNT(*) FROM users')->fetchColumn()!==$usersBefore) throw new RuntimeException('Cloud migration changed existing accounts.');
$checks=0;$tag=bin2hex(random_bytes(6));$files=[];
function cloud_domain_check(bool $condition,string $label): void { global $checks;if (!$condition) throw new RuntimeException('FAIL '.$label);$checks++;echo 'PASS '.$label."\n"; }
function cloud_domain_denied(callable $operation,int $code,string $label): void { try { $operation(); } catch (AppError $e) { cloud_domain_check($e->getCode()===$code,$label);return; }throw new RuntimeException('FAIL '.$label.' was allowed.'); }
function cloud_domain_user(string $role='user',bool $owner=false): int { global $tag;sql('INSERT INTO users(name,email,password,role,is_owner,email_verified_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',['Cloud fixture','cloud-'.$tag.'-'.bin2hex(random_bytes(4)).'@example.test',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),$role,$owner?1:0]);return (int)db()->lastInsertId(); }
function cloud_domain_file(string $path): int { global $files;$bytes="isolated-cloud-fixture\n".random_bytes(64);if (file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)) throw new RuntimeException('Cannot write isolated file fixture.');$files[]=$path;return strlen($bytes); }
db()->beginTransaction();
try {
    $owner=cloud_domain_user('admin',true);$admin=cloud_domain_user('admin');$alice=cloud_domain_user();$bob=cloud_domain_user();
    cloud_domain_check(cloud_storage_ready(),'Additive cloud migration can run twice');
    cloud_domain_denied(fn()=>cloud_storage_admin_state(['id'=>$admin]),403,'An ordinary platform administrator cannot read owner cloud configuration');
    cloud_domain_denied(fn()=>cloud_storage_admin_action('save',['id'=>$alice],[]),403,'A customer cannot save cloud credentials');
    $saved=cloud_storage_admin_action('save',['id'=>$owner],['provider'=>'s3','name'=>'Isolated fixture','bucket'=>'private-cloud-fixture','region'=>'us-east-1','prefix'=>'test-fixture','aws_access_key_id'=>'AKIAIOSFODNN7EXAMPLE','aws_secret_access_key'=>'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY','activate'=>true]);
    $profile=(int)$saved['profile_id'];
    cloud_domain_check($saved['needs_test']===true && $saved['cloud']['active_profile_id']===0,'New credentials cannot activate before the provider test');
    $stored=cloud_storage_profile($profile);$plain=cloud_storage_credentials($stored);
    cloud_domain_check($stored['credentials_enc']!==$plain['secret_access_key'] && !str_contains($stored['credentials_enc'],'EXAMPLEKEY'),'Credentials are encrypted at rest');
    cloud_domain_check(!str_contains(json_encode($saved),'EXAMPLEKEY') && !str_contains(json_encode($saved),$stored['credentials_enc']),'Owner responses contain neither plaintext nor ciphertext');
    cloud_domain_denied(fn()=>cloud_storage_admin_action('activate',['id'=>$owner],['id'=>$profile]),409,'An unverified profile cannot activate');
    cloud_domain_denied(fn()=>cloud_storage_admin_action('save',['id'=>$owner],['id'=>$profile,'provider'=>'s3','bucket'=>'different-cloud-fixture','region'=>'us-east-1','prefix'=>'test-fixture']),409,'Existing object locations are immutable');
    // Mark the isolated fake profile verified only for queue/domain tests. No
    // worker tick/test function is invoked, therefore no cloud request occurs.
    sql('UPDATE cloud_storage_profiles SET verified_at=UTC_TIMESTAMP() WHERE id=?',[$profile]);cloud_storage_put_setting('cloud_storage_profile_id',$profile);
    sql("INSERT INTO batches(user_id,name,mask_json) VALUES(?,'Cloud fixture','{}')",[$alice]);$batch=(int)db()->lastInsertId();
    $token=bin2hex(random_bytes(16));$sourcePath=ROOT.'/storage/uploads/'.$token.'.media';$bytes=cloud_domain_file($sourcePath);
    sql("INSERT INTO media(batch_id,name,token,expected_bytes,source_bytes,kind,mime,status) VALUES(?,'fixture.png',?,?,?,'image','image/png','ready')",[$batch,$token,$bytes,$bytes]);$media=(int)db()->lastInsertId();
    cloud_domain_check(cloud_storage_source($alice,'cleanup',$media,'source')!==null,'Owning creator can resolve an uploaded source');
    cloud_domain_check(cloud_storage_source($bob,'cleanup',$media,'source')===null,'Another creator cannot resolve the source');
    cloud_domain_check(cloud_storage_source($alice,'cleanup',$media,'output')===null,'Unfinished outputs cannot enter cloud storage');
    $object=cloud_storage_enqueue_source($alice,'cleanup',$media,'source');$again=cloud_storage_enqueue_source($alice,'cleanup',$media,'source');
    cloud_domain_check($object!==null && $object===$again,'Enqueueing the same file version is idempotent');
    cloud_domain_check(cloud_storage_enqueue_source($bob,'cleanup',$media,'source')===null,'Another account cannot queue a private file');
    $record=sql('SELECT * FROM cloud_storage_objects WHERE id=?',[$object])->fetch();
    cloud_domain_check(str_starts_with($record['object_key'],'test-fixture/accounts/'.$alice.'/'),'Queued key belongs to the actual owning account');
    cloud_domain_check(cloud_storage_user_state($bob)['recent']===[],'Customer queue state cannot expose another account’s files');
    sql("UPDATE cloud_storage_objects SET status='ready',sha256=? WHERE id=?",[hash_file('sha256',$sourcePath),$object]);
    cloud_domain_denied(fn()=>cloud_storage_download($bob,$object),404,'A cloud object identifier does not bypass ownership');
    cloud_domain_check(cloud_storage_restore($alice,'cleanup',$media,'source')===$sourcePath,'Existing authorized working copy needs no network transfer');
    sql('UPDATE users SET active=0 WHERE id=?',[$alice]);
    cloud_domain_check(cloud_storage_source($alice,'cleanup',$media,'source')===null,'Suspended accounts cannot restore files');
    cloud_storage_lifecycle_sweep(100);
    cloud_domain_check(sql('SELECT status FROM cloud_storage_objects WHERE id=?',[$object])->fetchColumn()==='ready','Suspension does not erase a retained account’s files');
    sql('UPDATE users SET active=1 WHERE id=?',[$alice]);
    sql('UPDATE media SET expired_at=UTC_TIMESTAMP() WHERE id=?',[$media]);
    cloud_domain_denied(fn()=>cloud_storage_download($alice,$object),410,'Retention immediately revokes cloud download');
    cloud_storage_lifecycle_sweep(100);
    cloud_domain_check(sql('SELECT status FROM cloud_storage_objects WHERE id=?',[$object])->fetchColumn()==='delete_pending','Retention queues remote deletion');
    $brand=suite_profile($alice);$relative='uploads/cloud-'.$tag.'.png';$brandPath=ROOT.'/modules/brand/storage/'.$relative;$brandBytes=cloud_domain_file($brandPath);
    sql("INSERT INTO brand_assets(user_id,name,kind,path,mime,width,height,bytes) VALUES(?,'Brand fixture','image',?,'image/png',1,1,?)",[$brand,$relative,$brandBytes]);$asset=(int)db()->lastInsertId();
    cloud_domain_check(cloud_storage_main_user_id($brand)===$alice,'Embedded identities resolve to their main account');
    cloud_domain_check(cloud_storage_source($alice,'brand',$asset,'source')!==null && cloud_storage_source($bob,'brand',$asset,'source')===null,'Brand sources enforce account ownership');
    $brandObject=cloud_storage_enqueue_source($alice,'brand',$asset,'source');
    sql('UPDATE brand_assets SET trashed_at=UTC_TIMESTAMP() WHERE id=?',[$asset]);cloud_storage_lifecycle_sweep(100);
    cloud_domain_check(sql('SELECT status FROM cloud_storage_objects WHERE id=?',[$brandObject])->fetchColumn()==='delete_pending','Brand trash queues remote deletion');
    sql("UPDATE cloud_storage_objects SET status='delete_failed',attempts=5 WHERE id=?",[$brandObject]);
    cloud_storage_admin_action('retry',['id'=>$owner],['id'=>$brandObject]);
    $retry=sql('SELECT status,attempts FROM cloud_storage_objects WHERE id=?',[$brandObject])->fetch();
    cloud_domain_check($retry['status']==='delete_pending' && (int)$retry['attempts']===0,'Owner can retry a failed remote deletion');
    $deletedKey=(string)sql('SELECT object_key FROM cloud_storage_objects WHERE id=?',[$brandObject])->fetchColumn();
    sql('UPDATE brand_assets SET trashed_at=NULL WHERE id=?',[$asset]);
    cloud_storage_enqueue_source($alice,'brand',$asset,'source');
    $pending=sql('SELECT status,object_key FROM cloud_storage_objects WHERE id=?',[$brandObject])->fetch();
    cloud_domain_check($pending['status']==='delete_pending'&&$pending['object_key']===$deletedKey,'Recycle-bin restore preserves the old object key until its remote deletion finishes');
    // Simulate a successful provider deletion without making a provider request.
    sql("UPDATE cloud_storage_objects SET status='deleted',sha256=?,remote_version='old-version',attempts=3,synced_at=UTC_TIMESTAMP() WHERE id=?",[hash_file('sha256',$brandPath),$brandObject]);
    $revived=cloud_storage_enqueue_source($alice,'brand',$asset,'source');
    $restored=sql('SELECT * FROM cloud_storage_objects WHERE id=?',[$brandObject])->fetch();
    cloud_domain_check($revived===$brandObject&&$restored['status']==='queued'&&$restored['object_key']!==$deletedKey,'A restored source version queues a new immutable cloud object');
    cloud_domain_check($restored['sha256']===null&&$restored['remote_version']===null&&$restored['synced_at']===null&&(int)$restored['attempts']===0,'Restored cloud transfers clear stale remote metadata and retry counters');
    cloud_storage_enqueue_source($alice,'brand',$asset,'source');
    cloud_domain_check(sql('SELECT object_key FROM cloud_storage_objects WHERE id=?',[$brandObject])->fetchColumn()===$restored['object_key'],'Repeating the restore scan keeps its replacement object key stable');
    sql("UPDATE cloud_storage_objects SET status='failed',attempts=5 WHERE id=?",[$brandObject]);
    cloud_storage_enqueue_source($alice,'brand',$asset,'source');
    cloud_domain_check(sql('SELECT status FROM cloud_storage_objects WHERE id=?',[$brandObject])->fetchColumn()==='failed','Routine scans do not bypass the owner retry flow for failed uploads');
    cloud_storage_put_setting('cloud_storage_restore_pending',true);
    cloud_domain_check(cloud_storage_active_profile()===null&&cloud_storage_admin_state(['id'=>$owner])['restore_pending'],'A restored cloud catalog remains visibly paused despite a previously active profile');
    $paused=cloud_storage_tick_unlocked();
    cloud_domain_check(!empty($paused['restore_pending'])&&$paused['deleted']===0&&$paused['synced']===0,'Restore hold prevents both deletion and upload without provider traffic');
    cloud_domain_denied(fn()=>cloud_storage_restore($alice,'brand',$asset,'source'),409,'Restore hold also blocks reading cloud copies before owner revalidation');
    cloud_storage_put_setting('cloud_storage_restore_pending',false);
    $other=new PDO(cfg('dsn'),cfg('db_user'),cfg('db_password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $lock=cloud_storage_lock_name();$statement=$other->prepare('SELECT GET_LOCK(?,0)');$statement->execute([$lock]);
    cloud_domain_check((int)$statement->fetchColumn()===1,'Separate backup process acquires the cloud coordination lock');
    cloud_domain_denied(fn()=>cloud_storage_coordinated(static fn()=>true),409,'Active backup blocks a cloud mutation');
    $statement=$other->prepare('SELECT RELEASE_LOCK(?)');$statement->execute([$lock]);$other=null;
    cloud_domain_check(cloud_storage_coordinated(static fn()=>true)===true,'Cloud mutation resumes after backup releases the lock');
    echo "PASS $checks cloud storage database contracts. No provider request was made.\n";
} finally {
    if (db()->inTransaction()) db()->rollBack();
    foreach ($files as $file) if (is_file($file)) unlink($file);
}
