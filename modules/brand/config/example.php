<?php
$c=require dirname(__DIR__,3).'/config/local.php';
return $c+['max_upload_mb'=>512,'max_resumable_mb'=>2048,'timezone'=>'Asia/Kolkata'];
