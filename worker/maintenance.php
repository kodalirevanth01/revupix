<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/experience.php';
require_once __DIR__.'/../app/billing.php';
$lock=fopen(ROOT.'/storage/maintenance-worker.lock','c');
if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit("Notification maintenance already running.\n");
$loop=in_array('--loop',$argv,true);$lastBilling=0;$nextError=0;
try{
    do{
        if(is_file(ROOT.'/storage/suite.stop'))break;
        $databaseLock=account_maintenance_lock_name();
        if(!is_file(ROOT.'/storage/maintenance')&&(int)sql('SELECT GET_LOCK(?,0)',[$databaseLock])->fetchColumn()===1)try{
            if(is_file(ROOT.'/storage/maintenance'))continue;
            notify_finished_batches();deliver_notifications();
            if(time()-$lastBilling>=60){$lastBilling=time();billing_maintenance();}
        }catch(Throwable $error){if(time()>=$nextError){error_log('Account maintenance deferred ('.get_class($error).').');$nextError=time()+60;}}finally{sql('SELECT RELEASE_LOCK(?)',[$databaseLock]);}
        if($loop)sleep(5);
    }while($loop);
}finally{flock($lock,LOCK_UN);fclose($lock);}
