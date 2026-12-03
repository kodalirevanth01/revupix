<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
umask(0007);$root=dirname(__DIR__);
foreach(['uploads','outputs','thumbs','tmp','logs','previews','backups','backups/import','mail','tracking','sessions']as $dir)if(!is_dir($root.'/storage/'.$dir))mkdir($root.'/storage/'.$dir,0770,true);
if(!is_file($root.'/config/local.php'))copy($root.'/config/hosting.php',$root.'/config/local.php');
require_once $root.'/app/product.php';
$ready=false;for($attempt=0;$attempt<30;$attempt++){try{db();$ready=true;break;}catch(PDOException $e){sleep(2);}}
if(!$ready)throw new RuntimeException('Database unavailable; check configured host and secret files.');
$exists=(int)sql("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users'")->fetchColumn();
if(!$exists)require __DIR__.'/install.php';else require __DIR__.'/migrate-v6.php';
require_once __DIR__.'/migrate-v7.php';
require_once __DIR__.'/migrate-v8.php';
require_once __DIR__.'/migrate-finish.php';
$url=rtrim((string)getenv('WR_PUBLIC_URL'),'/');
if($url){if(!filter_var($url,FILTER_VALIDATE_URL)||!str_starts_with($url,'https://'))throw new RuntimeException('WR_PUBLIC_URL must be an HTTPS URL.');put_setting('public_url',$url);put_setting('force_https',true);}
echo "Hosting initialization complete. Open the studio over HTTPS to set up the first administrator, or use bin/create-admin.php.\n";
