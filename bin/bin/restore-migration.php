<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$o=getopt('',['snapshot:','config:']);if(empty($o['snapshot'])||empty($o['config']))exit("Usage: php bin/restore-migration.php --snapshot=/private/clean-database.json --config=/private/empty-database.php\n");
$c=require $o['config'];$p=new PDO($c['dsn'],$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if($p->query('SHOW TABLES')->fetch())throw new RuntimeException('Restore only to a newly created empty database. Existing data is never overwritten.');
$data=json_decode(file_get_contents($o['snapshot']),true,512,JSON_THROW_ON_ERROR);if(empty($data['tables']))throw new RuntimeException('Invalid migration snapshot.');
$p->exec('SET FOREIGN_KEY_CHECKS=0');try{foreach($data['tables']as $name=>$table){if(!preg_match('/^[a-zA-Z0-9_]+$/',$name))throw new RuntimeException('Invalid table.');$p->exec($table['schema']);foreach($table['rows']as $row){$keys=array_keys($row);$q=$p->prepare('INSERT INTO `'.$name.'` (`'.implode('`,`',$keys).'`) VALUES('.implode(',',array_fill(0,count($row),'?')).')');$q->execute(array_values($row));}}}finally{$p->exec('SET FOREIGN_KEY_CHECKS=1');}echo 'Restored '.count($data['tables'])." tables to the empty database. Keep the snapshot private.\n";
