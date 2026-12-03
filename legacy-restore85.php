<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../app/operations.php';
if(!preg_match('/^watermark_privacy_test_[a-f0-9]{8}$/D',(string)sql('SELECT DATABASE()')->fetchColumn()))throw new RuntimeException('Unique disposable database required.');
function verified(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('Failed: '.$name);echo 'PASS '.$name."\n";}
$record=ROOT.'/storage/tmp/restore-84-fixture.json';
if(($argv[1]??'')==='seed84'){
    verified(!sql("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='retention_paid'")->fetchColumn(),'source database predates retention upgrade');
    sql("INSERT INTO users(name,email,password,role,is_owner,email_verified_at) VALUES('Operator','operator@example.test',?,'admin',1,UTC_TIMESTAMP())",[password_hash(bin2hex(random_bytes(10)),PASSWORD_DEFAULT)]);$admin=(int)db()->lastInsertId();
    sql("INSERT INTO users(name,email,password,video_limit,email_verified_at) VALUES('Creator','restore@example.test',?,257,UTC_TIMESTAMP())",[password_hash(bin2hex(random_bytes(10)),PASSWORD_DEFAULT)]);$uid=(int)db()->lastInsertId();
    put_setting('free_videos',31);put_setting('retained_videos',1);
    $pid=(int)sql("SELECT id FROM plans WHERE kind='personal' ORDER BY id LIMIT 1")->fetchColumn();
    sql("INSERT INTO subscriptions(user_id,plan_id,provider,provider_id,seats,status,period_end) VALUES(?,?,'stripe','sub_old_restore',2,'canceled',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY))",[$uid,$pid]);$sub=(int)db()->lastInsertId();
    sql("INSERT INTO billing_invoices(subscription_id,provider,provider_invoice,currency,status,amount_paid,period_start,period_end,payment_refs_json) VALUES(?,'stripe','in_restore_test','INR','paid',100,DATE_SUB(UTC_TIMESTAMP(),INTERVAL 31 DAY),DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY),'[]')",[$sub]);
    sql("INSERT INTO batches(user_id,name,mask_json) VALUES(?,'Restore protected media','{}')",[$uid]);$bid=(int)db()->lastInsertId();
    $tokens=[];
    foreach(['One.mp4','Two.mp4'] as $file){
        $token=bin2hex(random_bytes(16));$tokens[]=$token;
        sql("INSERT INTO media(batch_id,name,token,expected_bytes,source_bytes,output_bytes,kind,status,completed_at) VALUES(?,?,?,7,7,7,'video','done',UTC_TIMESTAMP())",[$bid,$file,$token]);
        $media=load_media((int)db()->lastInsertId());register_video_source($uid,$media);completed_video_source($token);
        foreach(['source','output'] as $type)file_put_contents(media_path($media,$type),'sample!');
    }
    $archive=(int)create_backup($admin,true)['id'];
    file_put_contents($record,json_encode(compact('admin','uid','tokens','archive','pid','sub')));
    verified($archive>0,'8.4 application created a real pre-upgrade ZIP with two videos');
    exit;
}
extract(json_decode(file_get_contents($record),true,512,JSON_THROW_ON_ERROR));
if(($argv[1]??'')!=='restore85')throw new RuntimeException('Unexpected action');
sql('UPDATE users SET video_limit=NULL,retention_grace_until=NULL WHERE id=?',[$uid]);put_setting('release_85_schema',0);
restore_backup($admin,$archive);
verified((int)setting('release_85_schema',0)===1 && setting('retention_grace_initialized',false) && (int)setting('retention_grace_days',0)===7,'schema readiness and seven-day grace restored');
$policy=video_policy($uid);
verified($policy['grace_active'] && !$policy['paid_access'] && $policy['keep']===1,'formerly paid customer receives bounded free-plan download grace');
verified((int)sql('SELECT video_limit FROM users WHERE id=?',[$uid])->fetchColumn()===257 && (int)setting('free_videos')===31,'source account and site limits preserved');
$invoice=sql('SELECT plan_id,seats FROM billing_invoices WHERE subscription_id=?',[$sub])->fetch();
verified((int)$invoice['plan_id']===$pid && (int)$invoice['seats']===2,'legacy invoice restored with billed plan and seat count');
verified(!(int)sql('SELECT COUNT(*) FROM billing_changes')->fetchColumn() && !(int)sql('SELECT COUNT(*) FROM ownership_transfers')->fetchColumn(),'missing optional tables restore cleanly');
retention_sweep_v8($uid);
verified(count(retention_inventory($uid))===2 && is_file(ROOT.'/storage/uploads/'.$tokens[0].'.media') && is_file(ROOT.'/storage/outputs/'.$tokens[1].'.mp4'),'first sweep after restore protects files above free cap');
sql('UPDATE users SET retention_grace_until=TIMESTAMPADD(HOUR,8,UTC_TIMESTAMP()) WHERE id=?',[$uid]);
$until=sql('SELECT retention_grace_until FROM users WHERE id=?',[$uid])->fetchColumn();
$modern=(int)create_backup($admin,true)['id'];restore_backup($admin,$modern);
verified(sql('SELECT retention_grace_until FROM users WHERE id=?',[$uid])->fetchColumn()===$until,'8.5 restore preserves current grace deadline without extending it');
