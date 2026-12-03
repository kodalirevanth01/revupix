<?php
declare(strict_types=1);
require_once __DIR__.'/product.php';
function suite_profile(int $uid):int {
    $u=sql('SELECT * FROM users WHERE id=? AND active=1',[$uid])->fetch();if(!$u)fail('Account unavailable.',401);
    $lock='suite-account:'.$uid;if((int)sql('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1)fail('Workspace is busy. Try again.',409);
    try{$id=sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$uid])->fetchColumn();if(!$id){sql('INSERT INTO brand_users(name,email,password_hash,role,active) VALUES(?,?,?,?,?)',[$u['name'],$u['email'],$u['password'],$u['role']==='admin'?'admin':'member',1]);$id=(int)db()->lastInsertId();sql('INSERT INTO suite_accounts(user_id,brand_user_id) VALUES(?,?)',[$uid,$id]);}return (int)$id;}finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function suite_transfer(int $uid,int $mid):array {
    $brand=suite_profile($uid);$m=load_media($mid);if((int)$m['user_id']!==$uid)fail('File not found.',404);
    $lock='suite-transfer:'.$mid;if((int)sql('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1)fail('This file is already being prepared.',409);
    $created=[];
    try{
        db()->beginTransaction();$m=sql('SELECT * FROM media WHERE id=? FOR UPDATE',[$mid])->fetch();if($m['status']!=='done'||!is_file(media_path($m,'output')))fail('Wait for a completed result before branding it.',409);
        $source=media_path($m,'output');$hash=hash_file('sha256',$source);$old=sql('SELECT t.project_id,a.path FROM suite_transfers t JOIN brand_assets a ON a.id=t.asset_id WHERE t.media_id=? AND t.sha256=? AND a.trashed_at IS NULL',[$mid,$hash])->fetch();
        if($old&&is_file(ROOT.'/modules/brand/storage/'.$old['path'])){db()->commit();return ['url'=>'brand/#project/'.$old['project_id'],'reused'=>true];}
        $rel='uploads/'.bin2hex(random_bytes(16)).($m['kind']==='video'?'.mp4':'.png');$path=ROOT.'/modules/brand/storage/'.$rel;
        $used=product_state($uid)['storage_bytes'];$limit=account_plan($uid)['storage_limit'];if($used+filesize($source)>$limit)fail('Your workspace storage allowance is full.',409);
        if(!copy($source,$path))fail('Could not prepare this result.',500);$created[]=$path;
        $thumb=null;$clean=media_path($m,'clean_thumb');if(!is_file($clean))$clean=media_path($m,'thumb');if(is_file($clean)){$thumb='uploads/'.bin2hex(random_bytes(16)).'.jpg';$dest=ROOT.'/modules/brand/storage/'.$thumb;if(copy($clean,$dest))$created[]=$dest;else $thumb=null;}
        require_once __DIR__.'/media.php';$info=json_decode(run_process([cfg('php')?:PHP_BINARY,ROOT.'/modules/brand/bin/probe.php',$path],45),true,512,JSON_THROW_ON_ERROR);
        sql('INSERT INTO brand_assets(user_id,name,kind,path,thumb,mime,width,height,duration,bytes,metadata) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$brand,output_filename($m),$m['kind'],$rel,$thumb,$m['kind']==='video'?'video/mp4':'image/png',$info['width'],$info['height'],$info['duration'],filesize($path),json_encode($info['metadata']+['cleaned_media_id'=>$mid])]);$aid=(int)db()->lastInsertId();
        sql('INSERT INTO brand_asset_hashes(asset_id,sha256) VALUES(?,?)',[$aid,$hash]);sql('INSERT INTO brand_projects(user_id,asset_id,name,layers) VALUES(?,?,?,?)',[$brand,$aid,mb_substr(pathinfo($m['name'],PATHINFO_FILENAME).' · branded',0,150),'[]']);$pid=(int)db()->lastInsertId();
        sql('INSERT INTO suite_transfers(user_id,media_id,asset_id,project_id,sha256,source_token) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE asset_id=VALUES(asset_id),project_id=VALUES(project_id),source_token=VALUES(source_token)',[$uid,$mid,$aid,$pid,$hash,$m['token']]);db()->commit();
        return ['url'=>'brand/#project/'.$pid,'reused'=>false];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();foreach($created as $f)@unlink($f);throw $e;}finally{sql('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function suite_state(int $uid):array {
    $brand=suite_profile($uid);return ['brand_projects'=>(int)sql('SELECT COUNT(*) FROM brand_projects WHERE user_id=?',[$brand])->fetchColumn(),'brand_files'=>(int)sql('SELECT COUNT(*) FROM brand_assets WHERE user_id=? AND trashed_at IS NULL',[$brand])->fetchColumn(),'brand_exports'=>(int)sql("SELECT COUNT(*) FROM brand_jobs WHERE user_id=? AND status='completed' AND trashed_at IS NULL",[$brand])->fetchColumn(),'brand_worker'=>time()-(int)(sql("SELECT value FROM brand_settings WHERE name='worker_heartbeat'")->fetchColumn())<20];
}
