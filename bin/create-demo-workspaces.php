<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/saas-owner.php';
require_once __DIR__.'/../app/experience.php';
$options=getopt('',['owner-id:','create','json']);
if(!isset($options['owner-id'],$options['create']))exit("Usage: php bin/create-demo-workspaces.php --owner-id=OWNER_USER_ID --create [--json]\nRun on your own server after migrations. Generated passwords are printed once and must be changed at first sign-in.\n");
try{
    $ownerId=filter_var($options['owner-id'],FILTER_VALIDATE_INT);if(!$ownerId)throw new RuntimeException('Provide a valid product-owner account id.');
    $result=saas_demo_create($ownerId);
    if(isset($options['json']))echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
    else{
        echo $result['message']."\n";
        foreach($result['credentials'] as $credential){
            echo "\n".$credential['role'].($credential['organization_name']?' — '.$credential['organization_name']:'')."\n";
            echo 'Login: '.$credential['login_url']."\nEmail: ".$credential['email']."\nTemporary password: ".$credential['password']."\n";
        }
    }
}catch(Throwable $error){fwrite(STDERR,($error instanceof AppError?$error->getMessage():'Starter workspace setup failed. Check the application log.')."\n");exit(1);}
