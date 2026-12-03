<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';require ROOT.'/app/media.php';
echo json_encode(probe($argv[1]??''),JSON_THROW_ON_ERROR);
