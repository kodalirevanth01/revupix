<?php
declare(strict_types=1);
require_once __DIR__.'/video-care.php';
require_once __DIR__.'/r02-cleanup-care.php';
function video_audio_mode(array $m,array $o):string{
    if($o['audio']==='mute')return 'mute';if($o['audio']==='aac')return 'aac';
    $p=json_decode(run_process([cfg('ffprobe'),'-v','error','-protocol_whitelist','file,pipe','-select_streams','a:0','-show_entries','stream=codec_name','-of','json',media_path($m,'source')],30),true);
    return in_array($p['streams'][0]['codec_name']??'',['aac','mp3','alac'],true)?'copy':'aac';
}
function render_v2(array $m,?callable $tick=null,bool $preview=false,array $payload=[]):array{
    $areas=array_key_exists('areas',$payload)?$payload['areas']:effective_areas($m);$o=effective_options($m);$o=r02_cleanup_video_care($m,$o,$tick,$payload);$source=media_path($m,'source');$target=media_path($m,$preview?'preview':'output');
    $start=$preview?max(0,min(max(0,(float)$m['duration']-.1),(float)($payload['start']??0))):0;$duration=$preview?max(1,min(10,(float)($payload['duration']??3))):0;
    $progress=ROOT.'/storage/tmp/'.$m['token'].'.progress';$crf=['compact'=>25,'high'=>18,'maximum'=>14][$o['quality']];$height=$o['resolution']==='source'?0:(int)$o['resolution'];if($preview)$height=min($height?:720,720);
    $audio=$m['kind']==='video'&&$o['audio']!=='mute'?'aac':'mute';$config=['threads'=>(int)setting('worker_threads',4),'areas'=>$areas,'mode'=>$o['mode'],'height'=>$height,'audio'=>$audio,'ffmpeg'=>cfg('ffmpeg'),'crf'=>$crf,'start'=>$start,'duration'=>$duration,'progress'=>$progress];
    $repairReport=$progress.'.repair.json';
    $config['repair_dropouts']=$m['kind']==='video'&&$o['repair_playback'];
    $config['repair_report']=$repairReport;
    if($o['tracking']){if(!$m['track_json'])fail('Analyze motion first, then enable moving-watermark cleanup.');$config['track']=json_decode($m['track_json'],true);}
    $prepared=ROOT.'/storage/tmp/'.$m['token'].'.repaired.mp4';$config['stabilize_cleanup']=$o['stabilize_cleanup'];$config['live']=media_path($m,'live');$prepareProgress=ROOT.'/storage/tmp/'.$m['token'].'.prepare.progress';
    $file=ROOT.'/storage/tmp/'.$m['token'].'.render.json';$normalized=ROOT.'/storage/tmp/'.$m['token'].'.normalized.png';$poll=function()use($tick,$progress){if($tick)$tick($progress);};
    try{
        if($m['kind']==='video'&&($o['audio_denoise']||$o['audio_normalize']||$o['repair_playback']||$o['repair_audio']||$o['audio_offset_ms']||$o['reduce_flicker'])){prepare_video($m,$o,$prepared,function()use($tick,$prepareProgress){if($tick)$tick($prepareProgress);},$preview?$start+$duration:0,$prepareProgress);$source=$prepared;$audio=$o['audio']==='mute'?'mute':'aac';$config['audio']=$audio;}
        if($m['kind']==='image'){
            run_process([cfg('ffmpeg'),'-v','error','-y','-protocol_whitelist','file,pipe','-i',$source,'-frames:v','1','-update','1',$normalized],120,$poll);file_put_contents($file,json_encode($config));run_process([cfg('python'),ROOT.'/bin/vision.py','image',$normalized,$target,$file],600,$poll);
        }elseif($o['mode']==='enhanced'||$o['tracking']||$o['stabilize_cleanup']){
            file_put_contents($file,json_encode($config));run_process([cfg('python'),ROOT.'/bin/vision.py','video',$source,$target,$file],43200,$poll);
        }else{
            $filters=[];foreach($areas as $area){[$x,$y,$w,$h]=pixel_mask($area,(int)$m['width'],(int)$m['height']);$from=max(0,$area['start']-$start);$to=$area['end']?max(0,$area['end']-$start):999999;if($area['end']&&$area['end']<=$start)continue;$filters[]="delogo=x=$x:y=$y:w=$w:h=$h:enable='between(t,$from,$to)'";}
            if($height)$filters[]="scale=-2:min($height\\,ih)";$filters[]='pad=ceil(iw/2)*2:ceil(ih/2)*2';$filters[]='setsar=1';
            $args=[cfg('ffmpeg'),'-hide_banner','-loglevel','error','-nostdin','-y','-protocol_whitelist','file,pipe'];if($start)$args=array_merge($args,['-ss',(string)$start]);$args=array_merge($args,['-i',$source]);if($duration)$args=array_merge($args,['-t',(string)$duration]);$args=array_merge($args,['-map','0:v:0']);if($audio!=='mute')$args=array_merge($args,['-map','0:a:0?']);$args=array_merge($args,['-vf',implode(',',$filters),'-c:v','libx264','-preset','medium','-crf',(string)$crf,'-pix_fmt','yuv420p','-threads',(string)max(1,min(16,(int)setting('worker_threads',4)))]);if($audio!=='mute'){$args=array_merge($args,['-c:a',$audio]);if($audio==='aac')$args=array_merge($args,['-b:a','192k']);}$args=array_merge($args,['-movflags','+faststart','-progress',$progress,$target]);run_process($args,43200,$poll);
        }
        clearstatcache(true,$target);if(!is_file($target)||filesize($target)<1)throw new RuntimeException('No output was generated.');
        return is_file($repairReport)?json_decode(file_get_contents($repairReport),true,512,JSON_THROW_ON_ERROR):[];
    }finally{@unlink($file);@unlink($progress);@unlink($repairReport);@unlink($normalized);@unlink($prepared);@unlink($prepareProgress);@unlink(media_path($m,'live').'.tmp');@unlink(ROOT.'/storage/tmp/'.$m['token'].'.writing');}
}
function analyze_media(array $m,string $type,?callable $tick=null):array{
    $out=ROOT.'/storage/tmp/'.$m['token'].'.analysis.json';$config=ROOT.'/storage/tmp/'.$m['token'].'.analysis-config.json';$progress=ROOT.'/storage/tmp/'.$m['token'].'.analysis-progress';$frame=ROOT.'/storage/tmp/'.$m['token'].'.analysis.png';
    try{$source=media_path($m,'source');if($type==='detect'){run_process([cfg('ffmpeg'),'-v','error','-y','-protocol_whitelist','file,pipe','-i',$source,'-frames:v','1','-update','1',$frame],120,$tick);$source=$frame;}elseif($m['kind']!=='video')fail('Motion tracking is available for videos.');file_put_contents($config,json_encode(['areas'=>effective_areas($m),'progress'=>$progress]));run_process([cfg('python'),ROOT.'/bin/vision.py',$type,$source,$out,$config],3600,function()use($tick,$progress){if($tick)$tick($progress);});return json_decode(file_get_contents($out),true,512,JSON_THROW_ON_ERROR);}finally{foreach([$out,$config,$progress,$frame]as $f)@unlink($f);}
}
