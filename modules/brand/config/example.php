<?php
$root=dirname(__DIR__,3);
require_once $root.'/app/hosting-tools.php';
$c=hosting_owner_runtime_paths(hosting_runtime_paths(require $root.'/config/local.php'));
return $c+['max_upload_mb'=>512,'max_resumable_mb'=>2048,'timezone'=>'Asia/Kolkata'];
