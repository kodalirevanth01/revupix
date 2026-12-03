<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/app/google-drive.php';
try{$u=require_user();drive_callback((int)$u['id'],$_GET);header('Location: ./?drive=connected#premium',true,303);exit;}
catch(AppError $e){http_response_code($e->getCode()?:400);$message=$e->getMessage();}
catch(Throwable $e){error_log('Google authorization could not finish.');http_response_code(500);$message='Google authorization could not finish. Check the configuration and try again.';}
require_once dirname(__DIR__,3).'/app/brand-settings.php';
$studioName=htmlspecialchars(brand_config()['name'],ENT_QUOTES,'UTF-8');
?><!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Google Drive connection · <?=$studioName?></title>
<link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="../assets/typography.css?v=8.2">
<link rel="stylesheet" href="../assets/revupix-studio.css?v=8.6.0"><?php brand_head('../'); ?>
</head><body class="studio-review"><main class="connection-panel">
<a href="../" class="product-lockup"><img class="product-logo" src="<?=htmlspecialchars(brand_logo_url('studio','../'),ENT_QUOTES,'UTF-8')?>" alt="<?=$studioName?>"><small>By Revuteck</small></a>
<h1>Google Drive connection</h1><p><?=htmlspecialchars($message,ENT_QUOTES,'UTF-8')?></p>
<a href="./?drive=setup#premium">Return to Google Drive settings</a></main></body></html>
