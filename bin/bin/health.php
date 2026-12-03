<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
try{require __DIR__.'/../app/product.php';sql('SELECT 1');if((int)setting('schema_version',0)<6||(int)setting('suite_version',0)<7)throw new RuntimeException('Migration required.');if(in_array('--worker',$argv,true)){$suite=json_decode(@file_get_contents(ROOT.'/storage/suite-heartbeat')?:'{}',true);$brand=(int)sql("SELECT value FROM brand_settings WHERE name='worker_heartbeat'")->fetchColumn();if(!worker_online()||time()-($suite['at']??0)>30||time()-$brand>30)throw new RuntimeException('A processing engine heartbeat is missing.');}echo "OK\n";}catch(Throwable $e){fwrite(STDERR,"Application health check failed.\n");exit(1);}
