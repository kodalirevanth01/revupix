<?php
declare(strict_types=1);
require __DIR__.'/../app/billing.php';
session_write_close();
try{
    if($_SERVER['REQUEST_METHOD']!=='POST')fail('POST required.',405);$provider=$_GET['provider']??'';if(!in_array($provider,['stripe','razorpay'],true))fail('Unknown provider.',404);
    $body=file_get_contents('php://input',false,null,0,2097153);if(strlen($body)>2097152)fail('Request too large.',413);
    $sig=$_SERVER[$provider==='stripe'?'HTTP_STRIPE_SIGNATURE':'HTTP_X_RAZORPAY_SIGNATURE']??'';
    if(!verify_webhook($provider,$body,$sig))fail('Invalid webhook signature.',400);
    $event=json_decode($body,true,512,JSON_THROW_ON_ERROR);$id=$provider==='stripe'?(string)($event['id']??''):hash('sha256',$body);if($id==='')fail('Missing event ID.');
    $lock='wr-webhook-'.substr(hash('sha256',$provider.$id),0,40);if(!(int)sql('SELECT GET_LOCK(?,15)',[$lock])->fetchColumn())fail('Webhook busy.',503);
    try{if(!sql('SELECT event_id FROM webhook_events WHERE provider=? AND event_id=?',[$provider,$id])->fetch()){
        handle_billing_event($provider,$event);sql('INSERT IGNORE INTO webhook_events(provider,event_id) VALUES(?,?)',[$provider,$id]);
    }}finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
    json_response(['received'=>true]);
}catch(Throwable $e){error_log('Webhook: '.$e->getMessage());json_response(['error'=>$e instanceof AppError?$e->getMessage():'Webhook could not be processed.'],($e instanceof AppError?$e->getCode():503)?:503);}
