<?php
declare(strict_types=1);if(PHP_SAPI!=='cli')exit;
$target='C:/laragon/www/watermark-remover';$config=require $target.'/config/local.php';$pdo=new PDO($config['dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$active=(int)$pdo->query("SELECT COUNT(*) FROM media WHERE status IN ('queued','processing','uploading')")->fetchColumn();if($active)throw new RuntimeException('Wait for active uploads and processing before upgrading.');
$snapshot=['users'=>$pdo->query('SELECT id,email,password,role,active FROM users ORDER BY id')->fetchAll(),'batches'=>$pdo->query('SELECT id,user_id,name FROM batches ORDER BY id')->fetchAll(),'media'=>$pdo->query('SELECT id,batch_id,token,name,status FROM media ORDER BY id')->fetchAll(),'files'=>[]];
foreach(['uploads','outputs','thumbs']as $dir)foreach(glob($target.'/storage/'.$dir.'/*')?:[]as $file)if(is_file($file)&&!str_ends_with($file,'.lock'))$snapshot['files'][$dir.'/'.basename($file)]=hash_file('sha256',$file);
$path=dirname(__DIR__).'/storage/tmp/production-before.json';
if(in_array('--verify',$argv,true)){$before=json_decode(file_get_contents($path),true);if($before!==$snapshot)throw new RuntimeException('Production snapshot changed. Inspect preservation before continuing.');echo 'Preserved '.count($snapshot['users']).' accounts, '.count($snapshot['batches']).' batches, '.count($snapshot['media']).' media records and '.count($snapshot['files'])." file hashes.\n";}
else{file_put_contents($path,json_encode($snapshot,JSON_THROW_ON_ERROR));echo 'Captured '.count($snapshot['users']).' accounts, '.count($snapshot['batches']).' batches, '.count($snapshot['media'])." media records. No active uploads/jobs.\n";}
