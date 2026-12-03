<?php
declare(strict_types=1);
require __DIR__.'/../app/product.php';
if(PHP_SAPI!=='cli'||sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')throw new RuntimeException('Development database required.');
$name='watermark_remover_install_'.bin2hex(random_bytes(4));$dir=ROOT.'/storage/tmp/'.$name;mkdir($dir,0700,true);
foreach(['app','bin','database']as $part){mkdir($dir.'/'.$part);foreach(glob(ROOT.'/'.$part.'/*')as $file)if(is_file($file))copy($file,$dir.'/'.$part.'/'.basename($file));}
mkdir($dir.'/modules/brand/database',0700,true);copy(ROOT.'/modules/brand/database/full_install.sql',$dir.'/modules/brand/database/full_install.sql');
mkdir($dir.'/config');$config=require ROOT.'/config/local.php';$config['dsn']=preg_replace('/dbname=[^;]+/','dbname='.$name,$config['dsn']);file_put_contents($dir.'/config/local.php','<?php return '.var_export($config,true).';');
db()->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4');$test=new PDO($config['dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
try{
 echo run_process([cfg('php'),$dir.'/bin/install.php'],60);
 foreach(['free_videos'=>'10','ip_free_videos'=>'10','retained_videos'=>'10','product_version'=>'8','schema_version'=>'6']as $key=>$value){$q=$test->prepare('SELECT value_json FROM settings WHERE name=?');$q->execute([$key]);if($q->fetchColumn()!==$value)throw new RuntimeException('Unexpected fresh setting '.$key);echo 'PASS fresh '.$key."\n";}
 $q=$test->query("SHOW COLUMNS FROM usage_reservations LIKE 'period_end'");if(!$q->fetch())throw new RuntimeException('Usage period columns missing.');echo "PASS fresh daily usage ledger\n";
 foreach(['brand_projects','suite_accounts','suite_transfers','suite_video_lifecycle','workflows','workflow_runs','account_requests','processing_attempts']as $table){$test->query('SELECT COUNT(*) FROM `'.$table.'`');echo 'PASS fresh '.$table."\n";}
 $p=proc_open([cfg('php'),$dir.'/bin/create-admin.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fwrite($pipes[0],json_encode(['name'=>'Hosting owner','email'=>'owner@example.test','password'=>'HostingSetup!2026']));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('CLI admin setup failed: '.$err);
 if((int)$test->query("SELECT COUNT(*) FROM users WHERE role='admin' AND is_owner=1")->fetchColumn()!==1)throw new RuntimeException('Admin not created.');echo "PASS first administrator created through stdin\n";
 $test->exec("UPDATE settings SET value_json='321' WHERE name='free_videos'");echo run_process([cfg('php'),$dir.'/bin/migrate-v8.php'],30);
 if($test->query("SELECT value_json FROM settings WHERE name='free_videos'")->fetchColumn()!=='321')throw new RuntimeException('Migration overwrote customized limit.');echo "PASS rerunning migration preserves admin customization\nALL 16 FRESH INSTALL CHECKS PASSED\n";
}finally{$test=null;db()->exec('DROP DATABASE `'.$name.'`');}
