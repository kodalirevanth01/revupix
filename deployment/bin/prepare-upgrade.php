<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$deployed='C:/laragon/www/watermark-remover';
$source=dirname(__DIR__);
$config=require $deployed.'/config/local.php';
$pdo=new PDO($config['dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$backup='C:/laragon/backups/watermark-remover';if(!is_dir($backup))mkdir($backup,0700,true);
$stamp=date('Ymd-His');$dump=['version'=>1,'created_at'=>date(DATE_ATOM),'tables'=>[]];
$pdo->beginTransaction();
foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as $table){if(!preg_match('/^[a-z0-9_]+$/',$table))throw new RuntimeException('Invalid table');$dump['tables'][$table]=['ddl'=>$pdo->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_NUM)[1],'rows'=>$pdo->query('SELECT * FROM `'.$table.'`')->fetchAll()];}
$pdo->commit();
$json=$backup.'/before-v2-'.$stamp.'.json';file_put_contents($json,json_encode($dump,JSON_THROW_ON_ERROR));
$zip=$backup.'/before-v2-'.$stamp.'.zip';
$code='import pathlib,zipfile,sys; root=pathlib.Path(sys.argv[1]); z=zipfile.ZipFile(sys.argv[2],"w",zipfile.ZIP_DEFLATED); [z.write(p,"application/"+p.relative_to(root).as_posix()) for p in root.rglob("*") if p.is_file() and p.name not in ("worker.lock","worker-heartbeat")]; z.write(sys.argv[3],"database.json"); z.close()';
$p=proc_open([$config['python'],'-c',$code,$deployed,$zip,$json],[0=>['file','NUL','r'],1=>STDOUT,2=>STDERR],$pipes);if(proc_close($p)!==0)throw new RuntimeException('Backup failed');unlink($json);
if(!is_file($source.'/config/local.php')){
    $dev=$config;$dev['dsn']=preg_replace('/dbname=[^;]+/','dbname=watermark_remover_v2_dev',$config['dsn']);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS watermark_remover_v2_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    file_put_contents($source.'/config/local.php',"<?php\nreturn ".var_export($dev,true).";\n");
    $devdb=new PDO($dev['dsn'],$dev['db_user'],$dev['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    foreach(explode(';',file_get_contents($source.'/database/schema.sql'))as $s)if(trim($s)!=='')$devdb->exec($s);
}
echo 'Backup saved: '.$zip."\nIsolated development database ready.\n";
