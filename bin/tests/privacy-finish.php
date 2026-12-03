<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/operations.php';
require_once __DIR__.'/../app/billing.php';
require_once __DIR__.'/../app/experience.php';
require_once __DIR__.'/../app/ownership-v9.php';
$name=sql('SELECT DATABASE()')->fetchColumn();
if(!preg_match('/^watermark_privacy_test_[0-9a-f]{8}$/D',$name))throw new RuntimeException('Refusing to run outside a uniquely named disposable privacy database.');
function expect_result(bool $condition,string $label):void { if(!$condition)throw new RuntimeException('Failed: '.$label);echo "PASS $label\n"; }
$mode=$argv[1]??'';
if($mode==='seed'){
    $password=bin2hex(random_bytes(16));
    foreach(['account'=>'user','manager'=>'admin','recipient'=>'user','operator'=>'admin'] as $key=>$role){
        sql('INSERT INTO users(name,email,password,role,is_owner,email_verified_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$key,$key.'@qa.test',password_hash($password,PASSWORD_DEFAULT),$role,$key==='operator'?1:0]);
        $users[$key]=(int)db()->lastInsertId();
    }
    $uid=$users['account'];$recipient=$users['recipient'];$brand=suite_profile($uid);$other=suite_profile($recipient);
    sql('INSERT INTO organizations(name,owner_id,seat_limit) VALUES(?,?,?)',['QA organization',$uid,3]);$org=(int)db()->lastInsertId();sql('UPDATE users SET org_id=? WHERE id IN (?,?)',[$org,$uid,$recipient]);
    sql('INSERT INTO brand_teams(owner_id,name) VALUES(?,?)',[$brand,'QA team']);$team=(int)db()->lastInsertId();sql("INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,'manager'),(?,?,'editor')",[$team,$brand,$team,$other]);
    $ticket=create_ticket($uid,['subject'=>'Account export coverage','category'=>'other','body'=>'A private support message included in export']);
    notify_user($uid,'qa-privacy-test','account','Support update','A personal notification.','#support');
    put_setting('mail_mode','log');account_mail('account@qa.test','Deletion QA','Test spool for erased account');account_mail('recipient@qa.test','Keep QA','Test spool for remaining account');
    $token=bin2hex(random_bytes(16));sql("INSERT INTO batches(user_id,name,mask_json) VALUES(?,'Batch QA','{}')",[$uid]);$batch=(int)db()->lastInsertId();
    sql("INSERT INTO media(batch_id,name,token,expected_bytes,source_bytes,kind,status,output_bytes) VALUES(?,'video.mp4',?,8,8,'video','done',8)",[$batch,$token]);$media=sql('SELECT * FROM media WHERE id=?',[(int)db()->lastInsertId()])->fetch();
    foreach(['source','output'] as $type)file_put_contents(media_path($media,$type),'qa media');
    $brandFile='uploads/'.bin2hex(random_bytes(16)).'.png';$keepFile='uploads/'.bin2hex(random_bytes(16)).'.png';
    foreach([[$brand,$brandFile],[$other,$keepFile]] as [$owner,$file]){
        file_put_contents(ROOT.'/modules/brand/storage/'.$file,'image');
        sql("INSERT INTO brand_assets(user_id,name,kind,path,mime,width,height,bytes) VALUES(?,'image.png','image',?,'image/png',128,128,5)",[$owner,$file]);
    }
    $personalBackup=create_backup($users['operator'],true)['id'];
    $info=compact('users','org','team','brand','token','brandFile','keepFile','personalBackup');
    file_put_contents(ROOT.'/storage/tmp/qa-privacy.json',json_encode($info));
    echo json_encode(['password'=>$password]+$info);
    exit;
}
$fixture=json_decode(file_get_contents(ROOT.'/storage/tmp/qa-privacy.json'),true,512,JSON_THROW_ON_ERROR);
$uid=(int)$fixture['users']['account'];
$recipient=(int)$fixture['users']['recipient'];$operator=(int)$fixture['users']['operator'];
if($mode==='block-billing'){
    $plan=(int)sql('SELECT id FROM plans ORDER BY id LIMIT 1')->fetchColumn();
    sql("INSERT INTO subscriptions(user_id,plan_id,provider,provider_id,status,cancel_at_end) VALUES(?,?,'stripe','sub_privacy_test','active',1)",[$uid,$plan]);
    exit;
}
if($mode==='end-billing'){sql("UPDATE subscriptions SET status='canceled' WHERE user_id=? AND provider_id='sub_privacy_test'",[$uid]);exit;}
if($mode==='abandoned-checkout'){
    $plan=(int)sql('SELECT id FROM plans ORDER BY id LIMIT 1')->fetchColumn();
    sql("INSERT INTO subscriptions(user_id,plan_id,provider,checkout_id,status) VALUES(?,?,'stripe','cs_test_privacy','pending')",[$uid,$plan]);
    $row=(int)db()->lastInsertId();
    $session=['id'=>'cs_test_privacy','mode'=>'subscription','status'=>'expired','client_reference_id'=>(string)$row];
    expect_result((bool)erasure_blockers($uid),'unsettled checkout blocks erasure');
    try{refresh_erasure_billing($uid,fn()=>array_merge($session,['client_reference_id'=>'wrong']));throw new RuntimeException('Cross-account checkout passed');}catch(AppError $e){expect_result($e->getCode()===409,'mismatched provider checkout identity refused');}
    refresh_erasure_billing($uid,fn()=>$session);
    expect_result(!erasure_blockers($uid),'provider-confirmed expired checkout releases erasure');
    exit;
}
if($mode==='erase'){
    $request=(int)sql('SELECT id FROM account_requests WHERE user_id=?',[$uid])->fetchColumn();
    if(!$request)throw new RuntimeException('Fixture has no deletion request.');
    try{restore_backup($operator,(int)$fixture['personalBackup']);throw new RuntimeException('Pending erasure accepted restore');}catch(AppError $e){expect_result($e->getCode()===409,'queued erasure protects restore');}
    erasure_tick($request);erasure_tick($request);
    $job=sql('SELECT status,error,manifest FROM erasure_jobs WHERE request_id=?',[$request])->fetch();
    if($job['status']!=='completed')throw new RuntimeException('Worker erasure failed: '.$job['error']);
    expect_result($job['manifest']===null && sql('SELECT status FROM account_requests WHERE id=?',[$request])->fetchColumn()==='completed','completed request, no retained file manifest, worker retry idempotent');
    expect_result(!sql('SELECT id FROM users WHERE id=?',[$uid])->fetch() && !sql('SELECT id FROM brand_users WHERE id=?',[$fixture['brand']])->fetch(),'both account identities erased');
    expect_result(!is_file(ROOT.'/storage/uploads/'.$fixture['token'].'.media')&&!is_file(ROOT.'/storage/outputs/'.$fixture['token'].'.mp4')&&!is_file(ROOT.'/modules/brand/storage/'.$fixture['brandFile']),'source, output and brand asset erased');
    $mail=array_map(fn($path)=>file_get_contents($path),glob(ROOT.'/storage/mail/*.txt')?:[]);
    expect_result(!array_filter($mail,fn($body)=>str_starts_with($body,'To: account@qa.test')) && (bool)array_filter($mail,fn($body)=>str_starts_with($body,'To: recipient@qa.test')),'local email spool scrubbed for erased account only');
    expect_result(is_file(ROOT.'/modules/brand/storage/'.$fixture['keepFile']) && (int)sql('SELECT owner_id FROM organizations WHERE id=?',[$fixture['org']])->fetchColumn()===$recipient,'other member, transferred organization and unrelated media preserved');
    expect_result(!sql('SELECT id FROM subscriptions WHERE user_id=?',[$uid])->fetch()&&!sql('SELECT id FROM support_tickets WHERE user_id=?',[$uid])->fetch(),'erased account subscriptions and support records removed');
    try{restore_backup($operator,(int)$fixture['personalBackup']);throw new RuntimeException('Old backup accepted');}catch(AppError $e){expect_result($e->getCode()===409,'historical backup cannot resurrect erased media or account');}
    $newBackup=create_backup($operator,true)['id'];
    sql("UPDATE users SET name='Changed for restore test' WHERE id=?",[$recipient]);restore_backup($operator,$newBackup);
    expect_result(sql('SELECT name FROM users WHERE id=?',[$recipient])->fetchColumn()==='recipient' && !sql('SELECT id FROM users WHERE id=?',[$uid])->fetch(),'fresh backup restores the surviving account and preserves erasure');
    exit;
}
throw new RuntimeException('Unknown test action.');
