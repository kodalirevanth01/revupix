<?php
declare(strict_types=1);
require_once dirname(__DIR__,3).'/app/cloud-storage.php';

/** Invoke only after the caller has checked ownership or a valid review/publication grant. */
function brand_cloud_restore_file(int $brandUserId,int $id,string $variant,string $path): void {
    if(is_file($path))return;
    if(PHP_SAPI!=='cli'){if(session_status()===PHP_SESSION_ACTIVE)session_write_close();if(function_exists('set_time_limit'))set_time_limit(0);}
    $canonical=cloud_storage_main_user_id($brandUserId);
    if($canonical>0)cloud_storage_restore($canonical,'brand',$id,$variant);
    clearstatcache(true,$path);
}
