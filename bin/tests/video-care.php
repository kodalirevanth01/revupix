<?php
declare(strict_types=1);
require __DIR__.'/../app/automatic.php';
if(PHP_SAPI!=='cli'||sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')throw new RuntimeException('Development database required.');
$count=0;$records=[];$uid=0;
function ok(bool $value,string $label):void{global $count;if(!$value)throw new RuntimeException('FAILED '.$label);echo 'PASS '.$label."\n";$count++;}
function clip(string $name,array $filters=[]):array{
    global $bid,$records;$token=bin2hex(random_bytes(16));$path=ROOT.'/storage/uploads/'.$token.'.media';
    run_process(array_merge([cfg('ffmpeg'),'-v','error','-y','-f','lavfi','-i','testsrc2=size=320x180:rate=25:duration=3','-f','lavfi','-i','sine=frequency=440:sample_rate=48000:duration=3'],$filters,['-c:v','libx264','-threads','2','-pix_fmt','yuv420p','-c:a','aac','-t','3','-f','mp4',$path]),40);
    $info=probe_media($path);sql("INSERT INTO media(batch_id,name,token,expected_bytes,source_bytes,kind,mime,width,height,duration,status) VALUES(?,?,?,?,?,'video','video/mp4',?,?,?,'ready')",[$bid,$name,$token,filesize($path),filesize($path),$info['width'],$info['height'],$info['duration']]);$id=(int)db()->lastInsertId();$records[]=$id;return load_media($id);
}
function inspect_output(array $m,string $type='output'):array{return json_decode(run_process([cfg('ffprobe'),'-v','error','-show_streams','-show_format','-of','json',media_path($m,$type)],30),true);}
try {
 sql('INSERT INTO users(name,email,password,email_verified_at,created_ip) VALUES(?,?,?,UTC_TIMESTAMP(),?)',['Video Care QA','care-'.bin2hex(random_bytes(5)).'@example.test',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),identity_hash('127.0.0.1')]);$uid=(int)db()->lastInsertId();
 sql('INSERT INTO batches(user_id,name,mask_json) VALUES(?,?,?)',[$uid,'Video care fixture',json_encode(['x'=>.75,'y'=>.75,'w'=>.13,'h'=>.12])]);$bid=(int)db()->lastInsertId();
 $m=clip('irregular.mp4',['-vf',"select='not(mod(n,3))+not(mod(n,7))'",'-fps_mode','vfr']);$hash=hash_file('sha256',media_path($m,'source'));$health=inspect_video($m);
 ok($health['uneven_intervals']>0,'Quick check identifies irregular frame intervals');ok($health['has_audio']&&$health['frames_checked']>10,'Quick check reads audio and frame metadata');ok($health['full_scan']&&$health['scan_seconds']<4,'Report states actual bounded scan coverage');
 $m['options_json']=json_encode(['repair_playback'=>true,'repair_audio'=>true,'audio_offset_ms'=>500]);render_v2($m);$o=inspect_output($m);$v=array_values(array_filter($o['streams'],fn($s)=>$s['codec_type']==='video'))[0];
 ok(abs((float)$o['format']['duration']-(float)$m['duration'])<.15,'Playback and audio repair preserve clip duration');ok($v['width']===320&&$v['height']===180,'Repair preserves picture dimensions');
 $healed=$m;$healed['token']=$m['token'];$normalized=ROOT.'/storage/tmp/'.$m['token'].'.verified.mp4';copy(media_path($m,'output'),$normalized);
 $times=json_decode(run_process([cfg('ffprobe'),'-v','error','-select_streams','v:0','-show_entries','frame=best_effort_timestamp_time','-of','json',$normalized]),true)['frames'];$deltas=[];for($i=1;$i<count($times);$i++)$deltas[]=(float)$times[$i]['best_effort_timestamp_time']-(float)$times[$i-1]['best_effort_timestamp_time'];ok(max($deltas)-min($deltas)<.002,'Playback output has evenly spaced frame timestamps');@unlink($normalized);
 $audio=run_process([cfg('python'),ROOT.'/tests/video_metrics.py','audio',cfg('ffmpeg'),media_path($m,'output')]);ok((float)$audio>.45&&(float)$audio<.56,'Positive audio adjustment delays sound by 500 ms');
 $m['options_json']=json_encode(['audio_offset_ms'=>-500,'stabilize_cleanup'=>true,'mode'=>'enhanced']);render_v2($m);$o=inspect_output($m);ok(abs((float)$o['format']['duration']-(float)$m['duration'])<.15,'Enhanced cleanup with earlier audio retains the final video frames');
 render_v2($m,null,true,['start'=>1,'duration'=>1]);$preview=inspect_output($m,'preview');ok(abs((float)$preview['format']['duration']-1)<.15,'Short preview applies repair and respects selected range');ok(hash_file('sha256',media_path($m,'source'))===$hash,'Original upload remains byte-for-byte unchanged');
 $mute=$m;$mute['options_json']=json_encode(['repair_playback'=>true,'repair_audio'=>true,'audio'=>'mute']);render_v2($mute);ok(count(array_filter(inspect_output($mute)['streams'],fn($s)=>$s['codec_type']==='audio'))===0,'Mute remains respected when repair is enabled');
 $f=clip('flicker.mp4',['-vf',"geq=lum='if(mod(N,2),130,100)':cb=128:cr=128"]);$f['options_json']=json_encode(['reduce_flicker'=>true]);render_v2($f);$before=(float)run_process([cfg('python'),ROOT.'/tests/video_metrics.py','brightness',cfg('ffmpeg'),media_path($f,'source')]);$after=(float)run_process([cfg('python'),ROOT.'/tests/video_metrics.py','brightness',cfg('ffmpeg'),media_path($f,'output')]);ok($after<$before*.35,'Brightness flicker reduced on controlled alternating-light fixture');
 $plan=automatic_plan($f);ok($plan['options']['reduce_flicker']===true,'Automatic analysis selects brightness repair for detected flicker');automatic_render($f);$automaticAfter=(float)run_process([cfg('python'),ROOT.'/tests/video_metrics.py','brightness',cfg('ffmpeg'),media_path($f,'output')]);ok($automaticAfter<$before*.35,'Automatic pipeline reduces measured flicker without selecting a control');
 $beforeUsed=account_plan($uid)['used'];enqueue_task($uid,'health',(int)$f['id']);echo run_process([cfg('php'),ROOT.'/worker/queue.php','--batch='.$bid],600);$fresh=load_media((int)$f['id']);ok(!empty($fresh['health_json'])&&isset(public_media($fresh)['health']),'Queued video check persists a public report');ok(account_plan($uid)['used']===$beforeUsed&&account_plan($uid)['reserved']===0,'Health checks do not consume or reserve video credits');
 $o=output_options(['audio_offset_ms'=>999999,'repair_playback'=>true]);ok($o['audio_offset_ms']===5000&&$o['repair_playback'],'Audio adjustment constrained to safe numeric bounds');
 ok(!is_file(ROOT.'/storage/tmp/'.$m['token'].'.repaired.mp4'),'Intermediate repair copy removed after processing');
 echo 'ALL '.$count." VIDEO CARE CHECKS PASSED\n";
} finally {
 foreach($records as $id){$m=load_media($id);foreach(['source','output','preview','thumb','live']as $type)@unlink(media_path($m,$type));}
 if($uid)sql('DELETE FROM users WHERE id=?',[$uid]);
}
