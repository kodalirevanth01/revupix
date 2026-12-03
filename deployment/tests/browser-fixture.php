<?php
declare(strict_types=1);require __DIR__.'/../app/automatic.php';
if(PHP_SAPI!=='cli'||sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')throw new RuntimeException('Development database only.');
if(in_array('--retry',$argv,true)){$f=json_decode(file_get_contents(ROOT.'/storage/tmp/browser-fixture.json'),true);$m=load_media((int)$f['media']);queue_files((int)$m['user_id'],(int)$f['batch'],[(int)$f['media']],true,true);echo "Review render queued again.\n";exit;}
$f=json_decode(file_get_contents(ROOT.'/storage/tmp/onboarding-session.json'),true);$uid=(int)$f['uid'];
sql('INSERT INTO batches(user_id,name,mask_json) VALUES(?,?,?)',[$uid,'Automatic finishing review',json_encode(sample_mask())]);$bid=(int)db()->lastInsertId();$token=bin2hex(random_bytes(16));$path=ROOT.'/storage/uploads/'.$token.'.media';
run_process([cfg('ffmpeg'),'-v','error','-y','-stream_loop','7','-i','D:/Kestra/Freelancer_working_on_laptop_628754d9_1080p.mp4','-c','copy','-f','mp4',$path],40);$p=probe_media($path);
sql("INSERT INTO media(batch_id,name,token,expected_bytes,source_bytes,kind,mime,width,height,duration,status) VALUES(?,?,?,?,?,'video','video/mp4',?,?,?,'ready')",[$bid,'Freelancer · automatic review.mp4',$token,filesize($path),filesize($path),$p['width'],$p['height'],$p['duration']]);$id=(int)db()->lastInsertId();thumbnail(load_media($id));automatic_upload($uid,$id);file_put_contents(ROOT.'/storage/tmp/browser-fixture.json',json_encode(['batch'=>$bid,'media'=>$id]));echo 'Browser fixture batch '.$bid." queued.\n";
