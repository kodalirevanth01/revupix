<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../app/product.php';
if (sql('SELECT DATABASE()')->fetchColumn() !== 'wm_finish85_qa') throw new RuntimeException('Use the isolated release QA database.');
$tag='allowance-'.bin2hex(random_bytes(6)); $pass=bin2hex(random_bytes(18)); $users=[]; $tokens=[];
function req($c, string $action, ?array $body=null, int $expected=200, string $endpoint='product-api.php'): array {
    global $tokens;
    $id=spl_object_id($c);
    curl_setopt_array($c,[CURLOPT_URL=>'http://127.0.0.1:8275/'.$endpoint.'?action='.$action,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-CSRF-Token: '.($tokens[$id]??'')],
        CURLOPT_POSTFIELDS=>$body===null?'':json_encode($body), CURLOPT_CUSTOMREQUEST=>$body===null?'GET':'POST']);
    $raw=curl_exec($c);
    $code=curl_getinfo($c,CURLINFO_RESPONSE_CODE);
    if ($code!==$expected) throw new RuntimeException("Unexpected status for $action: $code (expected $expected).");
    $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if (isset($d['csrf'])) $tokens[$id]=$d['csrf'];
    return $d;
}
function identity(string $role, bool $owner=false) {
    global $users,$tag,$pass;
    $email=$tag.'-'.count($users).'@example.test';
    sql('INSERT INTO users(name,email,password,role,is_owner,email_verified_at,created_ip) VALUES(?,?,?,?,?,UTC_TIMESTAMP(),?)',[$tag,$email,password_hash($pass,PASSWORD_DEFAULT),$role,$owner?1:0,identity_hash('127.0.0.1')]);
    $id=(int)db()->lastInsertId(); $users[$id]=$email;
    $c=curl_init();curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_TIMEOUT=>30,CURLOPT_PROXY=>'']);
    req($c,'state',null,200,'api.php');
    req($c,'login',['email'=>$email,'password'=>$pass],200,'api.php');
    if ((int)req($c,'bootstrap')['user']['id']!==$id)throw new RuntimeException('Development sign-in identity mismatch.');
    return [$id,$c];
}
function expect(bool $condition,string $description) {
    if (!$condition)throw new RuntimeException('Failed: '.$description);
    echo 'PASS '.$description.PHP_EOL;
}
try {
    [$owner,$admin]=identity('admin',true);
    [$uid,$creator]=identity('user');
    $settings=setting('enforce_ip',false); $oldIp=setting('ip_free_videos',10);
    $ip=identity_hash('127.0.0.1');
    $row=['id'=>$uid,'active'=>true,'verified'=>true,'video_limit'=>150000,'retained_videos_override'=>5000,'free_ip_exempt'=>true];
    req($creator,'admin.user',$row,403);
    req($admin,'admin.user',$row);
    $p=req($creator,'bootstrap');
    expect($p['account']['limit']===150000 && $p['retention']['keep']===5000, 'Admin grants a free account large independent daily and saved limits.');
    req($admin,'admin.user',['id'=>$uid,'video_limit'=>'420.5'],400);
    req($admin,'admin.user',['id'=>$uid,'retained_videos_override'=>-7],400);
    expect(req($creator,'bootstrap')['account']['limit']===150000, 'Invalid edits leave the existing grant intact.');
    put_setting('enforce_ip',true); put_setting('ip_free_videos',0);
    req($admin,'admin.user',['id'=>$uid,'unlimited_daily'=>true,'retained_videos_override'=>0]);
    $p=req($creator,'bootstrap');
    expect($p['account']['remaining']===null && !$p['account']['paid'] && !$p['account']['admin_exempt'] && $p['retention']['keep']===null, 'Unlimited free grant needs no paid access; explicit IP exemption survives other edits.');
    $token=bin2hex(random_bytes(16));
    $sample=['id'=>null,'kind'=>'video','token'=>$token,'name'=>'qa.mp4','width'=>640,'height'=>360,'duration'=>1];
    db()->beginTransaction(); reserve_video($sample,$uid,$ip); db()->commit();
    expect(req($creator,'bootstrap')['account']['reserved']===1, 'Unlimited processing still records the reservation.');
    settle_usage($token,true); settle_usage($token,true);
    expect(req($creator,'bootstrap')['account']['used']===1, 'One successful video counts exactly once.');
    try { enforce_video_limits($uid,array_merge($sample,['duration'=>30000])); throw new RuntimeException('Duration guard bypassed'); } catch (AppError $e) { expect($e->getCode()===402, 'Unlimited daily processing respects the free duration limit.'); }
    req($admin,'admin.user',['id'=>$uid,'free_ip_exempt'=>false]);
    $a=req($creator,'bootstrap')['account'];
    expect($a['remaining']===0 && $a['limit']===null && $a['used']===1, 'Shared IP cap continues to apply when the administrator keeps it enabled.');
    req($admin,'admin.user',['id'=>$uid,'video_limit'=>0,'free_ip_exempt'=>true]);
    expect(req($creator,'bootstrap')['account']['remaining']===0,'A zero daily allowance blocks additional free processing.');
    req($admin,'admin.user',['id'=>$uid,'video_limit'=>'','retained_videos_override'=>'']);
    $p=req($creator,'bootstrap');
    expect($p['account']['limit']===(int)setting('free_videos',10) && $p['retention']['keep']===(int)setting('retained_videos',10) && $p['account']['used']===1,'Restoring defaults preserves usage.');
} finally {
    if(db()->inTransaction()) db()->rollBack();
    if(isset($settings)){put_setting('enforce_ip',$settings);put_setting('ip_free_videos',$oldIp);}
    foreach($users as $id=>$email)sql('DELETE FROM users WHERE id=? AND email=?',[$id,$email]);
}
