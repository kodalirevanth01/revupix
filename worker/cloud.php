<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/cloud-storage.php';
$lock=fopen(ROOT.'/storage/cloud-worker.lock','c');
if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit("Cloud worker already running.\n");
$loop=in_array('--loop',$argv,true);$lastScan=0;$nextError=0;
try{
    do{
        if(is_file(ROOT.'/storage/suite.stop'))break;
        if(cloud_storage_ready()&&!is_file(ROOT.'/storage/maintenance')){
            try{
                if(time()-$lastScan>=10){cloud_storage_scan(50);$lastScan=time();}
                cloud_storage_tick(2);
            }catch(Throwable $error){
                if(!in_array((int)$error->getCode(),[409,503],true)&&time()>=$nextError){
                    error_log('Cloud worker paused after a '.get_class($error).'. Inspect the owner storage queue.');$nextError=time()+60;
                }
            }
        }
        if($loop)sleep(2);
    }while($loop);
}finally{flock($lock,LOCK_UN);fclose($lock);}
