<?php
declare(strict_types=1);
require __DIR__.'/../app/automatic.php';
if (PHP_SAPI!=='cli' || sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev') exit(1);
function expect_wait(bool $success,string $label): void {
    if (!$success) throw new RuntimeException($label);
    echo "PASS $label\n";
}
$tag=bin2hex(random_bytes(6));
$email='allowance-'.$tag.'@example.test';
sql('INSERT INTO users(name,email,password,email_verified_at,video_limit,created_ip) VALUES(?,?,?,UTC_TIMESTAMP(),1,?)',
    ['Allowance fixture',$email,password_hash(bin2hex(random_bytes(18)),PASSWORD_DEFAULT),identity_hash('127.0.0.1')]);
$uid=(int)db()->lastInsertId();
$scope='email:'.identity_hash($email).':'.free_day()['key'];
$paths=[];$tokens=[];
try {
    sql('INSERT INTO batches(user_id,name,mask_json) VALUES(?,?,?)',[$uid,'Allowance regression',json_encode(sample_mask())]);
    $bid=(int)db()->lastInsertId();
    sql('INSERT INTO usage_counters(scope_key,used,reserved) VALUES(?,1,0)',[$scope]);
    foreach (['first','second'] as $label) {
        $token=bin2hex(random_bytes(16));$tokens[]=$token;
        sql("INSERT INTO media(batch_id,name,token,expected_bytes,source_bytes,kind,width,height,duration,status) VALUES(?,?,?,4,4,'video',64,64,1,'ready')",
            [$bid,$label.'.mp4',$token]);
        $id=(int)db()->lastInsertId(); $ids[]=$id;
        $path=media_path(load_media($id),'source');file_put_contents($path,'test');$paths[]=$path;
        $result=automatic_upload($uid,$id);
        $public=public_media(load_media($id));
        expect_wait(!empty($result['waiting']) && $public['auto_wait_until']===free_day()['end'] && !isset($public['processing']['ip_scope']),"$label upload waits with the correct reset and private queue context");
    }
    cancel_jobs($uid,$bid,[$ids[1]]);
    expect_wait(load_media($ids[1])['status']==='canceled' && !public_media(load_media($ids[1]))['auto_wait_until'],'Cancellation removes the automatic resume');
    resume_auto_waits();
    expect_wait(!sql('SELECT id FROM jobs WHERE user_id=?',[$uid])->fetchColumn(),'Waiting does not consume credit or create an active job');
    sql('UPDATE usage_counters SET used=0 WHERE scope_key=?',[$scope]);
    sql("UPDATE media SET processing_json=JSON_SET(processing_json,'$.next_check',0) WHERE id=?",[$ids[0]]);
    resume_auto_waits();resume_auto_waits();
    $jobs=sql("SELECT payload_json FROM jobs WHERE user_id=? AND status='queued'",[$uid])->fetchAll();
    expect_wait(count($jobs)===1 && json_decode($jobs[0]['payload_json'],true)['automatic']===true,'Worker resumes exactly one automatic render when credit is available');
    expect_wait(account_plan($uid)['reserved']===1 && !public_media(load_media($ids[0]))['auto_wait_until'],'Resumed video reserves one credit and clears waiting state');
    cancel_jobs($uid,$bid,[$ids[0]]);
    expect_wait(account_plan($uid)['reserved']===0,'Canceling the resumed render releases its credit');
} finally {
    foreach ($tokens as $token) {settle_usage($token,false); sql('DELETE FROM usage_reservations WHERE media_token=?',[$token]);}
    sql('DELETE FROM users WHERE id=? AND email=?',[$uid,$email]);sql('DELETE FROM usage_counters WHERE scope_key=?',[$scope]);
    foreach ($paths as $path) if (is_file($path)) unlink($path);
}
