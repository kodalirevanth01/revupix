<?php
declare(strict_types=1);
// R01: private resumable branding uploads. All calls originate from studio_api
// after the existing authenticated user, CSRF and canonical account guard.
function r01_upload_id(mixed $value): string {
    if (!is_string($value) || !preg_match('/^[a-f0-9]{40}$/D',$value)) fail('Invalid upload session.',400);
    return $value;
}
function r01_upload_locked(string $id, callable $work): mixed {
    $lock=hash('sha256','upload'.$id);
    if ((int)query('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1) fail('Upload is busy. Retry shortly.',409);
    try { return $work(); } finally { query('SELECT RELEASE_LOCK(?)',[$lock]); }
}
function r01_upload_row(string $id,int $uid): array {
    return one('SELECT * FROM upload_sessions WHERE id=? AND user_id=?',[$id,$uid])??fail('Upload session not found.',404);
}
function r01_upload_asset(array $a): array {
    unset($a['path'],$a['thumb'],$a['render_path']);
    $a['metadata']=json_decode($a['metadata']??'null',true);
    if (is_array($a['metadata'])) unset($a['metadata']['animated_path']);
    return $a;
}
function r01_upload_snapshot(array $r,int $uid): array {
    if ($r['asset_id']) {
        $a=one('SELECT * FROM assets WHERE id=? AND user_id=? AND trashed_at IS NULL',[$r['asset_id'],$uid]);
        if (!$a) fail('The saved media was removed. Start a new upload.',410);
        return ['id'=>$r['id'],'offset'=>(int)$r['total_bytes'],'chunk_bytes'=>4194304,'asset'=>r01_upload_asset($a)];
    }
    $path=storage('tmp/upload-'.$r['id'].'.part');clearstatcache(true,$path);
    $actual=is_file($path)?filesize($path):0;
    if ($actual===false) fail('The server cannot read upload storage. Ask the owner to check permissions.',503);
    $offset=min((int)$r['received'],(int)$actual,(int)$r['total_bytes']);
    if ($offset!==(int)$r['received']) query('UPDATE upload_sessions SET received=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND user_id=?',[$offset,$r['id'],$uid]);
    return ['id'=>$r['id'],'offset'=>$offset,'chunk_bytes'=>4194304,'asset'=>null];
}
function r01_upload_begin(array $b,int $uid): array {
    $name=clean_name($b['name']??'',255);$total=(int)numeric_value($b['size']??0,1,(int)cfg('max_resumable_mb',4096)*1048576,'file size');
    $fp=$b['fingerprint']??'';if(!is_string($fp)||!preg_match('/^[a-f0-9]{64}$/D',$fp))fail('Invalid file fingerprint.');
    $kind=($b['kind']??'media')==='logo'?'logo':'media';
    // Bind resume hints to the authenticated user and exact file metadata.
    $resume=null;
    if (!empty($b['resume_id'])) {
        $resume=one('SELECT * FROM upload_sessions WHERE id=? AND user_id=? AND fingerprint=? AND total_bytes=? AND name=? AND kind=?',[r01_upload_id($b['resume_id']),$uid,$fp,$total,$name,$kind]);
        if ($resume && $resume['asset_id'] && !one('SELECT id FROM assets WHERE id=? AND user_id=? AND trashed_at IS NULL',[$resume['asset_id'],$uid])) $resume=null;
    }
    $key=hash('sha256','r01-brand-begin:'.$uid);
    if ((int)query('SELECT GET_LOCK(?,5)',[$key])->fetchColumn()!==1)fail('Another upload is being prepared. Retry shortly.',409);
    try {
        $r=$resume??one('SELECT * FROM upload_sessions WHERE user_id=? AND fingerprint=? AND total_bytes=? AND name=? AND kind=? AND asset_id IS NULL ORDER BY updated_at DESC LIMIT 1',[$uid,$fp,$total,$name,$kind]);
        if (!$r) {
            premium_quota($uid,$total);
            if ((int)query('SELECT COUNT(*) FROM upload_sessions WHERE user_id=? AND asset_id IS NULL',[$uid])->fetchColumn()>=50)fail('Finish or discard incomplete uploads first.');
            $id=bin2hex(random_bytes(20));
            query('INSERT INTO upload_sessions(id,user_id,name,kind,total_bytes,fingerprint) VALUES(?,?,?,?,?,?)',[$id,$uid,$name,$kind,$total,$fp]);
        } else $id=$r['id'];
        return r01_upload_locked($id,static function()use($id,$uid){$row=r01_upload_row($id,$uid);$result=r01_upload_snapshot($row,$uid);if(!$row['asset_id'])query('UPDATE upload_sessions SET updated_at=UTC_TIMESTAMP() WHERE id=? AND user_id=?',[$id,$uid]);return $result;});
    } finally {query('SELECT RELEASE_LOCK(?)',[$key]);}
}
function r01_upload_status(string $id,int $uid): array {
    return r01_upload_locked(r01_upload_id($id),static fn()=>r01_upload_snapshot(r01_upload_row($id,$uid),$uid));
}
function r01_upload_chunk(string $id,int $uid,int $offset,string $bytes): array {
    return r01_upload_locked(r01_upload_id($id),static function()use($id,$uid,$offset,$bytes){
        $r=r01_upload_row($id,$uid);$s=r01_upload_snapshot($r,$uid);
        if($s['asset'])fail('Upload is already finished. Refresh its status.',409);
        $len=strlen($bytes);if($len<1||$len>4194304||$offset<0||$offset+$len>(int)$r['total_bytes'])fail('Invalid upload chunk.');
        if($offset!==$s['offset'])fail('Upload position changed. Resume from the saved position.',409);
        $path=storage('tmp/upload-'.$id.'.part');$fp=@fopen($path,'c+b');
        if(!$fp)fail('The server cannot write the video upload. Ask the owner to check branding temporary storage.',503);
        try {
            if(!ftruncate($fp,$offset)||fseek($fp,$offset)!==0)fail('The server cannot reposition the upload. Check storage.',503);
            $written=0;while($written<$len){$n=@fwrite($fp,substr($bytes,$written));if($n===false||$n===0){@ftruncate($fp,$offset);fail('Disk write failed. Check free space and retry the same file.',503);}$written+=$n;}
            if(!fflush($fp)){@ftruncate($fp,$offset);fail('Could not flush the video upload. Retry the same file.',503);}
            query('UPDATE upload_sessions SET received=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND user_id=?',[$offset+$len,$id,$uid]);
        } finally {fclose($fp);}
        return ['offset'=>$offset+$len];
    });
}
function r01_upload_finish(string $id,int $uid): array {
    return r01_upload_locked(r01_upload_id($id),static function()use($id,$uid){
        $r=r01_upload_row($id,$uid);$snapshot=r01_upload_snapshot($r,$uid);
        if($snapshot['asset'])return $snapshot['asset'];
        $path=storage('tmp/upload-'.$id.'.part');clearstatcache(true,$path);
        if($snapshot['offset']!==(int)$r['total_bytes']||!is_file($path)||filesize($path)!==(int)$r['total_bytes'])fail('Upload is incomplete. Select the same file to resume.',409);
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
        $types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif','video/mp4'=>'mp4','video/quicktime'=>'mov','video/webm'=>'webm','video/x-matroska'=>'mkv','video/x-msvideo'=>'avi','video/avi'=>'avi','video/msvideo'=>'avi'];
        if(!isset($types[$mime]))fail('Unsupported media format. Choose a valid image or MP4, MOV, WebM, MKV or AVI video.');
        $kind=$r['kind']==='logo'?'logo':(str_starts_with($mime,'image/')?'image':'video');
        $duplicate=premium_duplicate($path,$kind,$uid);
        if($duplicate){query('UPDATE upload_sessions SET asset_id=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND user_id=?',[$duplicate['id'],$id,$uid]);@unlink($path);return r01_upload_asset($duplicate);}
        // During finalization both source copies coexist. Check physical space,
        // without charging the quota reservation a second time.
        $free=@disk_free_space(ROOT.'/storage');if($free===false||$free<(int)$r['total_bytes']+268435456)fail('Not enough free disk space to finalize this video. Free storage and retry the same file.',503);
        $rel='uploads/'.bin2hex(random_bytes(20)).'.'.$types[$mime];$target=storage($rel);$a=null;$commitAttempted=false;
        if(!@copy($path,$target)){@unlink($target);fail('Could not finalize the uploaded video. Check storage permissions and disk space.',503);}
        try {
            db()->beginTransaction();
            $a=register_asset($rel,$r['name'],$kind,$uid,$mime);
            $count=query('UPDATE upload_sessions SET asset_id=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND user_id=? AND asset_id IS NULL',[$a['id'],$id,$uid])->rowCount();
            if($count!==1)throw new RuntimeException('Brand upload session changed during finalization.');
            $commitAttempted=true;db()->commit();
        } catch(Throwable $error) {
            $rolledBack=false;
            try{if(db()->inTransaction()){$rolledBack=db()->rollBack();}}catch(Throwable $rollback){error_log('R01 brand upload rollback could not be confirmed.');}
            // A failed COMMIT can be ambiguous. Keep the original .part and
            // staged media if the server cannot prove a rollback.
            if(!$commitAttempted||$rolledBack){@unlink($target);if($a)foreach(array_unique(array_filter([$a['thumb']??null,$a['render_path']??null,json_decode($a['metadata']??'{}',true)['animated_path']??null])) as $derived)@unlink(storage($derived));}
            else error_log('R01 brand upload commit uncertain; retained staged media for recovery.');
            throw $error;
        }
        @unlink($path);
        return r01_upload_asset($a);
    });
}
