<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../app/quality.php';
if(sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')throw new RuntimeException('Use the development database.');

$token=bin2hex(random_bytes(16));$email="motion-$token@example.test";
sql("INSERT INTO users(name,email,password,email_verified_at) VALUES('Motion acceptance',?,?,UTC_TIMESTAMP())",[$email,password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);
$uid=(int)db()->lastInsertId();$m=null;$input=ROOT.'/storage/tmp/'.$token.'.avi';
try{
    run_process([cfg('python'),__DIR__.'/moving-sparkle.py','--fixture',$input],45);
    $info=probe_media($input);$bytes=filesize($input);
    sql('INSERT INTO batches(user_id,name,mask_json) VALUES(?,?,?)',[$uid,'Moving sparkle acceptance',json_encode(sample_mask())]);
    $bid=(int)db()->lastInsertId();
    sql("INSERT INTO media(batch_id,name,token,expected_bytes,source_bytes,kind,mime,width,height,duration,status) VALUES(?,?,?,?,?,'video','video/x-msvideo',?,?,?,'ready')",
        [$bid,'Moving sparkle.avi',$token,$bytes,$bytes,$info['width'],$info['height'],$info['duration']]);
    $m=load_media((int)db()->lastInsertId());
    if(!copy($input,media_path($m,'source')))throw new RuntimeException('Cannot prepare the test video.');
    automatic_render($m);
    $m=load_media((int)$m['id']);
    if(!effective_options($m)['tracking']||empty(json_decode($m['track_json'],true)['points']))throw new RuntimeException('Validated motion track was not saved.');
    $report=visual_quality($m,true);
    if($report['status']!=='clear'||empty($report['watermark_checked']))throw new RuntimeException('Automatic quality verification failed.');
    verify_result($m);
    $out=media_path($m,'output');$final=probe_media($out);
    if(abs($final['duration']-$info['duration'])>.1||$final['width']!=$info['width']||$final['height']!=$info['height'])throw new RuntimeException('Output duration or resolution changed.');
    echo run_process([cfg('python'),__DIR__.'/moving-sparkle.py','--verify',$input,$out],90),PHP_EOL;
    echo "PASS automatic PHP detection, FFmpeg timing repair, tracked reconstruction, quality scan and playable output.\n";
}finally{
    if($m)foreach(['source','output','preview','live','thumb','clean_thumb','lock'] as $type){$path=media_path($m,$type);if(is_file($path))unlink($path);}
    if(is_file($input))unlink($input);
    sql('DELETE FROM users WHERE id=? AND email=?',[$uid,$email]);
}
