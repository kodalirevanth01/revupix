<?php
declare(strict_types=1);
require_once __DIR__.'/suite.php';
function suite_queue_tick():void {
    $lock=(string)sql("SELECT CONCAT(DATABASE(),'_suite_media')")->fetchColumn();
    if((int)sql('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)return;
    try{
        if(is_file(ROOT.'/storage/maintenance')||(int)sql("SELECT COUNT(*) FROM jobs WHERE status='running' AND type IN ('backup','restore')")->fetchColumn())return;
        suite_queue_tick_unlocked();
    }finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function suite_queue_tick_unlocked():void {
    $dispatch=!setting('queue_paused',false)&&disk_free_space(ROOT.'/storage')>=(float)setting('minimum_free_gb',1)*1073741824&&!is_file(ROOT.'/storage/maintenance');
    static $lastWaitCheck=0;
    if($dispatch && time()-$lastWaitCheck>=10){$lastWaitCheck=time();resume_auto_waits();}
    foreach($dispatch?sql("SELECT j.id FROM brand_jobs j WHERE j.status='queued' AND j.suite_ready=0 ORDER BY j.id LIMIT 100")->fetchAll():[]as $candidate){
        try{
            db()->beginTransaction();$j=sql("SELECT j.*,a.kind,a.metadata,a.name AS asset_name,a.width,a.height,a.duration,a.created_at AS asset_created,s.user_id AS canonical_uid FROM brand_jobs j JOIN brand_assets a ON a.id=j.asset_id JOIN suite_accounts s ON s.brand_user_id=j.user_id WHERE j.id=? AND j.status='queued' AND j.suite_ready=0 FOR UPDATE",[$candidate['id']])->fetch();if(!$j){db()->commit();continue;}
            $u=sql('SELECT id,active,role,email_verified_at,created_ip FROM users WHERE id=? FOR UPDATE',[$j['canonical_uid']])->fetch();if(!$u||!$u['active'])fail('Account access is disabled.',403);
            $options=json_decode($j['options']??'{}',true);$token=null;
            if($j['kind']==='video'&&empty($options['preview'])){
                if($u['role']!=='admin'&&setting('require_verified_email',true)&&!$u['email_verified_at']&&$u['created_ip']&&!in_array($u['created_ip'],[identity_hash('127.0.0.1'),identity_hash('::1')],true))fail('Verify your email before processing videos.',403);
                $token=sql('SELECT source_token FROM suite_transfers WHERE asset_id=? AND user_id=?',[$j['asset_id'],$u['id']])->fetchColumn()?:md5('brand-asset:'.$j['asset_id']);
                enforce_video_limits((int)$u['id'],['kind'=>'video','duration'=>$j['duration'],'width'=>max((int)$j['width'],(int)($options['edit']['output_width']??0)),'height'=>max((int)$j['height'],(int)($options['edit']['output_height']??0))]);
                reserve_video(['kind'=>'video','token'=>$token,'name'=>$j['asset_name'],'duration'=>$j['duration'],'width'=>$j['width'],'height'=>$j['height'],'created_at'=>$j['asset_created'],'_brand_asset'=>(int)$j['asset_id']],(int)$u['id']);
            }
            sql('UPDATE brand_jobs SET suite_ready=1,suite_token=?,suite_settled=0,suite_notified=0 WHERE id=?',[$token,$j['id']]);db()->commit();
        }catch(AppError $e){if(db()->inTransaction())db()->rollBack();sql("UPDATE brand_jobs SET status='failed',error=?,finished_at=UTC_TIMESTAMP(),suite_settled=1 WHERE id=? AND status='queued'",[$e->getMessage(),$candidate['id']]);}
        catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    }
    foreach(sql("SELECT DISTINCT suite_token FROM brand_jobs WHERE suite_token IS NOT NULL AND suite_settled=0 AND status IN ('completed','failed','cancelled')")->fetchAll(PDO::FETCH_COLUMN)as $token){
        if(sql("SELECT id FROM brand_jobs WHERE suite_token=? AND status='completed' LIMIT 1",[$token])->fetch()){settle_usage($token,true);completed_video_source($token);}
        elseif(!sql("SELECT id FROM brand_jobs WHERE suite_token=? AND status IN ('queued','processing') LIMIT 1",[$token])->fetch())settle_usage($token,false);
        else continue;
        sql("UPDATE brand_jobs SET suite_settled=1,suite_ready=0 WHERE suite_token=? AND status IN ('completed','failed','cancelled')",[$token]);
    }
    require_once __DIR__.'/workflows-v8.php';workflow_tick();require_once __DIR__.'/privacy-v9.php';erasure_tick();close_processing_attempts();static $lastRetention=0;if(time()-$lastRetention>=30){retention_sweep();$lastRetention=time();}
    require_once __DIR__.'/experience.php';
    foreach(sql("SELECT j.id,j.name,j.status,s.user_id FROM brand_jobs j JOIN suite_accounts s ON s.brand_user_id=j.user_id WHERE j.suite_notified=0 AND j.status IN ('completed','failed','cancelled') ORDER BY j.id LIMIT 30")->fetchAll()as $j){
        notify_user((int)$j['user_id'],'brand-job:'.$j['id'].':'.$j['status'],'brand',$j['status']==='completed'?'Branded export ready':'Branding export update',$j['name'].' · '.$j['status'],'#brand');
        sql('UPDATE brand_jobs SET suite_notified=1 WHERE id=?',[$j['id']]);
    }
}
