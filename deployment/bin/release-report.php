<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/release.php';$missing=0;
foreach(release_checks()as $check){echo ($check['ready']?'READY ':'SETUP ').$check['label']."\n";if(!$check['ready']&&empty($check['optional']))$missing++;}
echo "Configuration only: confirm real inbox delivery and merchant test checkout separately.\n";
exit($missing?2:0);
