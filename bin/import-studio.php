<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/product.php';require_once __DIR__.'/../app/unified-db.php';
$options=getopt('',['from:','apply']);$from=realpath($options['from']??'');
if(!$from||!is_file($from.'/config/local.php'))throw new RuntimeException('Use --from=/absolute/path/to/WatermarkStudio');
$c=require $from.'/config/local.php';$old=new PDO($c['dsn'],$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$users=$old->query('SELECT * FROM users')->fetchAll();$counts=[];foreach(brand_tables() as $t)$counts[$t]=(int)$old->query('SELECT COUNT(*) FROM `'.$t.'`')->fetchColumn();
if(!isset($options['apply'])){echo json_encode(['mode'=>'dry-run','tables'=>$counts,'accounts'=>count($users),'destination'=>'same product database; brand_ tables','changes'=>false],JSON_PRETTY_PRINT)."\n";exit;}
if(setting('studio_imported',false)){echo "Studio already imported; no changes.\n";exit;}
if((int)sql('SELECT COUNT(*) FROM brand_users')->fetchColumn())throw new RuntimeException('Import must run before opening the new branding workspace.');
if((int)$old->query("SELECT COUNT(*) FROM jobs WHERE status IN ('queued','processing')")->fetchColumn()||(int)$old->query("SELECT COUNT(*) FROM studio_tasks WHERE status IN ('queued','processing')")->fetchColumn())throw new RuntimeException('Finish or cancel Studio work before importing.');
foreach($users as $u)if($u['totp_secret'])throw new RuntimeException('An old Studio account has two-factor authentication. Migrate its encrypted authenticator before importing.');
// Stage media before committing data. Preserve IDs because JSON layouts reference them.
$files=0;$bytes=0;
foreach(['uploads','exports']as $folder){$dest=ROOT.'/modules/brand/storage/'.$folder;foreach(glob($from.'/storage/'.$folder.'/*')?:[]as $file){if(!is_file($file)||is_link($file))continue;$to=$dest.'/'.basename($file);if(is_file($to)&&hash_file('sha256',$to)!==hash_file('sha256',$file))throw new RuntimeException('A destination media file conflicts.');if(!copy($file,$to)||hash_file('sha256',$file)!==hash_file('sha256',$to))throw new RuntimeException('Media copy verification failed.');$files++;$bytes+=filesize($file);}}
if(!copy($from.'/config/auth.key',ROOT.'/modules/brand/config/auth.key'))throw new RuntimeException('Could not preserve the Studio encryption key.');
db()->exec('SET FOREIGN_KEY_CHECKS=0');db()->beginTransaction();
try{
    foreach(brand_tables()as $table){if(in_array($table,['studio_sessions','login_attempts','api_tokens'],true))continue;sql('DELETE FROM `brand_'.$table.'`');foreach($old->query('SELECT * FROM `'.$table.'`')->fetchAll()as $row){$columns=array_keys($row);sql('INSERT INTO `brand_'.$table.'` (`'.implode('`,`',$columns).'`) VALUES('.implode(',',array_fill(0,count($row),'?')).')',array_values($row));}}
    $linked=0;$created=0;
    foreach($users as $u){$canonical=sql('SELECT id FROM users WHERE email=?',[strtolower($u['email'])])->fetch();if(!$canonical){sql('INSERT INTO users(name,email,password,role,active) VALUES(?,?,?,?,?)',[$u['name'],strtolower($u['email']),$u['password_hash'],$u['role']==='admin'?'admin':'user',$u['active']]);$canonical=['id'=>(int)db()->lastInsertId()];$created++;}else{$linked++;}sql('INSERT INTO suite_accounts(user_id,brand_user_id) VALUES(?,?)',[$canonical['id'],$u['id']]);}
    sql("UPDATE brand_settings SET value='0' WHERE name='worker_heartbeat'");sql("INSERT INTO brand_settings(name,value) VALUES('premium_workers','1') ON DUPLICATE KEY UPDATE value='1'");
    sql("UPDATE brand_jobs SET suite_notified=1,suite_settled=1 WHERE status IN ('completed','failed','cancelled')");put_setting('studio_imported',true);db()->commit();
    echo json_encode(['imported'=>true,'accounts_linked'=>$linked,'accounts_created'=>$created,'files_hash_verified'=>$files,'bytes'=>$bytes,'preserved_domain_ids'=>true],JSON_PRETTY_PRINT)."\n";
}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{db()->exec('SET FOREIGN_KEY_CHECKS=1');}
