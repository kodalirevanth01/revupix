<?php
declare(strict_types=1);
require_once __DIR__.'/r02-mail.php';
// This file is included only after product-api.php validates a signed-in session and POST CSRF.
if($action==='r02.mail.capabilities')json_response(r02_mail_capabilities($uid));
$scope=(string)($_GET['scope']??'platform');
if($action==='r02.mail.state')json_response(r02_mail_state($uid,$scope));
if(!$post)fail('POST required.',405);
if($action==='r02.mail.save')json_response(r02_mail_save($uid,$scope,input()));
if($action==='r02.mail.test')json_response(r02_mail_test($uid,$scope,input()));
fail('Unknown email settings action.',404);
