<?php
declare(strict_types=1);

// Integration fixture. Requires an empty, disposable notice database, local PHP HTTP server,
// and tests/smtp-fixture.py running on loopback with its generated test CA in config.
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../app/experience.php';
if (!preg_match('/^rx86_notice_[0-9a-f]{8}$/D', sql('SELECT DATABASE()')->fetchColumn())
    || (int)sql('SELECT COUNT(*) FROM users')->fetchColumn() !== 0
    || !isset($argv[1]) || !ctype_digit($argv[1])
    || !is_file(ROOT.'/storage/tmp/smtp-test/ca.pem')) {
    throw new RuntimeException('An empty isolated notification database and loopback test services are required.');
}
$base = 'http://127.0.0.1:'.(int)$argv[1].'/';
$password = bin2hex(random_bytes(18));
function passed(bool $ok, string $description): void {
    if (!$ok) throw new RuntimeException('FAILED '.$description);
    echo 'PASS '.$description."\n";
}
function create_test_user(string $name, string $role='user', bool $verified=true): int {
    global $password;
    sql('INSERT INTO users(name,email,password,role,email_verified_at) VALUES(?,?,?,?,?)',[
        $name,$name.'@example.test',password_hash($password,PASSWORD_DEFAULT),$role,$verified ? gmdate('Y-m-d H:i:s') : null
    ]);
    return (int)db()->lastInsertId();
}
function call_test_api(object $client, string $action, ?array $body=null, string $file='product-api.php'): array {
    global $base;
    curl_setopt_array($client->curl,[CURLOPT_URL=>$base.$file.'?action='.$action,
        CURLOPT_POSTFIELDS=>$body===null?'':json_encode($body), CURLOPT_CUSTOMREQUEST=>$body===null?'GET':'POST',
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.$client->csrf]]);
    $response=curl_exec($client->curl);
    $status=curl_getinfo($client->curl,CURLINFO_RESPONSE_CODE);
    if ($status!==200) throw new RuntimeException("HTTP $status for $action");
    $result=json_decode($response,true,512,JSON_THROW_ON_ERROR);
    $client->csrf=$result['csrf']??$client->csrf;
    return $result;
}
function test_session(string $name): object {
    global $password;
    $c=(object)['curl'=>curl_init(),'csrf'=>''];
    curl_setopt_array($c->curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'']);
    call_test_api($c,'state',null,'api.php');
    call_test_api($c,'login',['email'=>$name.'@example.test','password'=>$password],'api.php');
    return $c;
}
function charged_video(int $uid, bool $success=true): string {
    $token=bin2hex(random_bytes(16));
    db()->beginTransaction();
    try {
        reserve_video(['id'=>null,'kind'=>'video','token'=>$token,'name'=>'fixture.mp4','width'=>640,'height'=>360,'duration'=>1],$uid,identity_hash('127.0.0.1'));
        db()->commit();
    } catch(Throwable $e) {db()->rollBack();throw $e;}
    settle_usage($token,$success);
    return $token;
}
function usage_count(int $uid, string $pattern='%'): int {
    return (int)sql("SELECT COUNT(*) FROM notifications WHERE user_id=? AND kind='usage' AND event_key LIKE ?",[$uid,$pattern])->fetchColumn();
}
function edit_defaults(array $settings): void {
    global $admin,$password;
    call_test_api($admin,'admin.settings',['settings'=>$settings,'confirm_password'=>$password]);
}
function edit_limits(int $id,array $values): void {
    global $admin;
    call_test_api($admin,'admin.user',['id'=>$id]+$values);
}

foreach (['mail_mode'=>'smtp','smtp_host'=>'localhost','smtp_port'=>18587,'smtp_from'=>'mailer@example.test',
    'smtp_user'=>'fixture','smtp_password'=>protect_secret('fixture-password'),'enforce_ip'=>false,'free_videos'=>10,
    'retained_videos'=>10,'usage_warning_percent'=>80,'public_url'=>$base,
    'site_identity'=>['name'=>'Revupix QA']] as $key=>$value) put_setting($key,$value);
$adminId=create_test_user('operator','admin'); $admin=test_session('operator');
$uid=create_test_user('threshold');$creator=test_session('threshold');
call_test_api($creator,'notifications.preference',['email'=>true]);
for($i=0;$i<7;$i++) charged_video($uid);
$released=charged_video($uid,false);
settle_usage($released,true);
passed(usage_count($uid)===0 && account_plan($uid)['used']===7,'No early warning or charge for cancellation or a late completion of the released reservation.');
$eighth=charged_video($uid);settle_usage($eighth,true);charged_video($uid);
$notices=call_test_api($creator,'notifications')['items'];
passed(usage_count($uid)===1 && str_contains($notices[0]['body'],'8 of 10') && $notices[0]['link']==='#billing','At 80% a single low-balance alert appears in the creator’s inbox, including after duplicate settlement.');
$last=charged_video($uid);settle_usage($last,true);
passed(usage_count($uid,'credits:%:empty')===1 && account_plan($uid)['used']===10,'The final credit creates exactly one exhausted alert.');
$disabled=create_test_user('no-warning');edit_limits($disabled,['video_limit'=>2]);
edit_defaults(['usage_warning_percent'=>0]);charged_video($disabled);charged_video($disabled);
passed(!usage_count($disabled,'credits:%:low') && usage_count($disabled,'credits:%:empty')===1,'Disabling early warnings still notifies at exhaustion.');
$custom=create_test_user('custom-threshold');edit_defaults(['usage_warning_percent'=>50]);
for($i=0;$i<4;$i++)charged_video($custom);
passed(!usage_count($custom,'credits:%:low'),'The configured 50% warning waits until the fifth of ten credits.');
charged_video($custom);
passed(usage_count($custom,'credits:%:low')===1,'Custom warning threshold triggers on the next successful charge.');

$unlimited=create_test_user('unlimited');edit_limits($unlimited,['unlimited_daily'=>true,'retained_videos_override'=>0]);
for ($i=0;$i<11;$i++) charged_video($unlimited);
passed(usage_count($unlimited)===0 && account_plan($unlimited)['used']===11,'Unlimited account records completed work without threshold or exhaustion alerts.');
$paid=create_test_user('paid');$plan=(int)sql('SELECT id FROM plans ORDER BY id LIMIT 1')->fetchColumn();
sql('UPDATE users SET plan_id=?,plan_until=TIMESTAMPADD(DAY,30,UTC_TIMESTAMP()) WHERE id=?',[$plan,$paid]);
edit_limits($paid,['video_limit'=>1,'retained_videos_override'=>1]);
passed(account_plan($paid)['paid'] && !usage_count($paid),'Editing dormant free limits causes no reduction alert for a paid user.');
sql('UPDATE users SET video_limit=NULL,retained_videos_override=NULL WHERE id=?',[$paid]);
$member=create_test_user('complimentary');
sql("INSERT INTO organizations(name,owner_id,manual_plan_id,manual_granted_at) VALUES('QA company',?,?,UTC_TIMESTAMP())",[$member,$plan]);
$org=(int)db()->lastInsertId();sql('UPDATE users SET org_id=? WHERE id=?',[$org,$member]);
$off=create_test_user('opt-out');$offClient=test_session('opt-out');
call_test_api($offClient,'notifications.preference',['email'=>true]);
edit_limits($off,['video_limit'=>8,'retained_videos_override'=>6]);
edit_limits($off,['video_limit'=>8,'retained_videos_override'=>6]);
passed(usage_count($off,'limit:daily:%')===1 && usage_count($off,'limit:saved:%')===1,'Two independent per-account reductions each produce one alert on repeated saves.');
call_test_api($offClient,'notifications.preference',['email'=>false]);
$unverified=create_test_user('no-verification','user',false);sql('UPDATE users SET notify_email=1 WHERE id=?',[$unverified]);
edit_limits($unverified,['video_limit'=>7]);
$default=create_test_user('inherits');$inheritor=test_session('inherits');call_test_api($inheritor,'notifications.preference',['email'=>true]);
edit_defaults(['free_videos'=>6,'retained_videos'=>4]);edit_defaults(['free_videos'=>6,'retained_videos'=>4]);
passed(usage_count($default,'default-limit:daily:%')===1 && usage_count($default,'default-limit:saved:%')===1,'Reduced defaults reach inheriting customers once per setting.');
passed(usage_count($off,'default-limit:%')===0 && usage_count($unlimited,'default-limit:%')===0 && usage_count($paid,'default-limit:%')===0 && usage_count($member,'default-limit:%')===0 && usage_count($adminId)===0,'Overrides, unlimited grants, paid plans, complimentary organizations and administrators are excluded from inherited reductions.');
edit_limits($unlimited,['video_limit'=>100,'retained_videos_override'=>250]);
passed(usage_count($unlimited,'limit:%')===2,'Moving a free customer from unlimited counts to a finite daily and saved limit sends both explanations.');
edit_limits($default,['video_limit'=>100,'retained_videos_override'=>40]);
passed(usage_count($default,'limit:%')===0,'Increasing account limits does not send a reduction notice.');
$all=call_test_api($inheritor,'notifications')['items'];
passed(count($all)===2 && count(array_intersect(array_column($all,'link'),['#billing','#downloads']))===2,'Settings notices direct the customer to their actual balance and the affected downloads.');
$path=ROOT.'/storage/tmp/smtp-test/messages.jsonl';
put_setting('smtp_port',1);
deliver_notifications();
passed((int)sql("SELECT COUNT(*) FROM notifications WHERE email_state='sent'")->fetchColumn()===0 &&
    (bool)sql("SELECT 1 FROM notifications WHERE email_state='pending' AND email_attempts=1 AND email_next_at>UTC_TIMESTAMP() LIMIT 1")->fetchColumn(),
    'A failed SMTP connection leaves the message pending for a scheduled retry.');
put_setting('smtp_port',18587);
sql("UPDATE notifications SET email_next_at=NULL WHERE email_state='pending'");
$bootstrap=var_export(realpath(ROOT.'/app/experience.php'),true);
run_process([PHP_BINARY,'-d','sys_temp_dir='.ROOT.'/storage/tmp/unavailable/none','-r',"require $bootstrap; deliver_notifications();"],60);
$received=is_file($path)?count(file($path)):0;
passed((int)sql("SELECT COUNT(*) FROM notifications WHERE email_state='sent'")->fetchColumn()===$received,
    'An unavailable PHP temporary directory cannot produce a false sent receipt.');
sql("UPDATE notifications SET email_next_at=NULL WHERE email_state='pending'");
for($i=0;$i<25;$i++){
    if(!sql("SELECT COUNT(*) FROM notifications WHERE email_state='pending'")->fetchColumn())break;
    deliver_notifications();
}
$pending=(int)sql("SELECT COUNT(*) FROM notifications WHERE email_state IN ('pending','failed')")->fetchColumn();
passed($pending===0,'The delivery worker drains all eligible notices through the local SMTP fixture.');
$sent=(int)sql("SELECT COUNT(*) FROM notifications WHERE email_state='sent'")->fetchColumn();
$messages=array_map(static fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),file($path,FILE_IGNORE_NEW_LINES));
$valid=count($messages)===$sent && $sent>=6;
$recipients=[];
foreach($messages as $message){
    [$headers,$plain]=explode("\r\n\r\n",$message['body'],2);
    preg_match('/^Subject: (.+)$/mi',preg_replace('/\r\n[ \t]+/',' ',$headers),$subject);
    $valid=$valid && $message['tls'] && str_starts_with(mb_decode_mimeheader(trim($subject[1])),'Revupix QA | ')
        && str_contains($plain,'Revupix QA · By Revuteck') && str_contains($plain,'/app.php#');
    $recipients[]=$message['recipient'];
}
passed($valid,'Every sent message uses STARTTLS, the configured product in its subject, a working studio link and the By Revuteck signature.');
passed(!array_filter($recipients,static fn($to)=>str_contains($to,'opt-out@')||str_contains($to,'no-verification@')) && usage_count($off)===2,'Opting out after enqueue and unverified addresses suppress delivery while preserving in-app alerts.');
deliver_notifications();
passed(count(file($path))===$sent,'A repeated delivery pass sends no duplicate email.');

