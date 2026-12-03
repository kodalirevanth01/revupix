<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);$opts=getopt('',['credentials-from:']);
foreach(['uploads','outputs','thumbs','tmp','logs'] as $dir)if(!is_dir($root.'/storage/'.$dir))mkdir($root.'/storage/'.$dir,0770,true);
$config=$root.'/config/local.php';
if(!is_file($config)){
    $conf=require $root.'/config/example.php';
    if(isset($opts['credentials-from'])){
        $old=require $opts['credentials-from'];
        if(!isset($old['dsn'],$old['db_user'],$old['db_password']))throw new RuntimeException('Incompatible database configuration.');
        $conf['dsn']=preg_replace('/dbname=[^;]+/','dbname=watermark_remover',$old['dsn']);
        $conf['db_user']=$old['db_user'];$conf['db_password']=$old['db_password'];
    }
    $server=new PDO(preg_replace('/dbname=[^;]+;?/','',$conf['dsn']),$conf['db_user'],$conf['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE IF NOT EXISTS watermark_remover CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $fp=fopen($config,'x');fwrite($fp,"<?php\n// Private configuration: do not publish.\nreturn ".var_export($conf,true).";\n");fclose($fp);
}
require_once $root.'/app/bootstrap.php';
foreach(explode(';',file_get_contents($root.'/database/schema.sql'))as $statement)if(trim($statement)!=='')db()->exec($statement);
echo "Watermark Remover database is ready.\n";
require __DIR__.'/migrate-v2.php';
require __DIR__.'/migrate-v6.php';
require __DIR__.'/migrate-v7.php';
foreach(['ffmpeg','ffprobe','python','php']as $key)echo $key.': '.(is_file(cfg($key))?'ready':'check configuration')."\n";
echo "Open http://localhost/watermark-remover/public/ to create your administrator.\n";

require_once __DIR__.'/migrate-v8.php';
require_once __DIR__.'/migrate-finish.php';
require_once __DIR__.'/migrate-workspaces.php';

require_once __DIR__.'/migrate-saas.php';
require_once __DIR__.'/migrate-cloud-storage.php';
