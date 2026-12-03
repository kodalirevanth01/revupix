<?php
declare(strict_types=1);if(PHP_SAPI!=='cli')exit(1);
$root='C:/laragon/www/watermark-remover';$dir=$argv[1]??'';$real=realpath($dir);if(!$real||!str_starts_with(strtolower(str_replace('\\','/',$real)),'c:/laragon/backups/watermark-studio-unified/'))throw new RuntimeException('Private release backup directory required.');
$c=require $root.'/config/local.php';$db=new PDO($c['dsn'],$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$dump=['tables'=>[]];
foreach($db->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_NUM)as $row){$table=$row[0];$dump['tables'][$table]=['schema'=>$db->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_NUM)[1],'rows'=>$db->query('SELECT * FROM `'.$table.'`')->fetchAll()];}
$json=json_encode($dump,JSON_THROW_ON_ERROR);$path=$real.'/database-before-v8.json';file_put_contents($path,$json);if(hash_file('sha256',$path)!==hash('sha256',$json))throw new RuntimeException('Backup checksum failed.');echo count($dump['tables'])." tables backed up privately.\n";
