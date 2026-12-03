<?php
declare(strict_types=1);
require_once __DIR__.'/product.php';

function inspect_video(array $m, ?callable $tick=null):array {
    if($m['kind']!=='video')fail('Video checks are available for videos only.');
    $report=ROOT.'/storage/tmp/'.$m['token'].'.health.json';
    try {
        run_process([cfg('python'),ROOT.'/bin/video_health.py',cfg('ffmpeg'),cfg('ffprobe'),media_path($m,'source'),$report],600,$tick);
        return json_decode(file_get_contents($report),true,512,JSON_THROW_ON_ERROR);
    } finally {@unlink($report);}
}

/** Normalize only when requested. Keep one shared timeline for picture and sound. */
function prepare_video(array $m,array $o,string $target,?callable $tick=null,float $until=0,?string $progress=null):void {
    $source=media_path($m,'source');
    $probe=json_decode(run_process([cfg('ffprobe'),'-v','error','-protocol_whitelist','file,pipe','-show_streams','-of','json',$source],40),true);
    $v=null;$a=null;foreach($probe['streams']??[]as $s){if($s['codec_type']==='video'&&!$v)$v=$s;if($s['codec_type']==='audio'&&!$a)$a=$s;}
    $rate=explode('/',(string)($v['avg_frame_rate']??'25/1'));$fps=(float)$rate[0]/max(1,(float)($rate[1]??1));if($fps<1||$fps>120)$fps=25;
    $filters=[];if($o['repair_playback'])$filters[]='fps=fps='.number_format($fps,6,'.','').':start_time=0';
    if($o['reduce_flicker'])$filters[]='deflicker=size=5:mode=am';
    $filters[]='pad=ceil(iw/2)*2:ceil(ih/2)*2';$filters[]='setsar=1';
    $args=[cfg('ffmpeg'),'-hide_banner','-loglevel','error','-nostdin','-y'];
    if($o['repair_playback'])$args=array_merge($args,['-fflags','+genpts+discardcorrupt','-err_detect','ignore_err']);
    $args=array_merge($args,['-protocol_whitelist','file,pipe','-i',$source,'-map','0:v:0','-vf',implode(',',$filters),'-c:v','libx264','-preset','fast','-crf','14','-pix_fmt','yuv420p','-threads',(string)max(1,min(16,(int)setting('worker_threads',4)))]);
    if($a&&$o['audio']!=='mute') {
        $args=array_merge($args,['-map','0:a:0','-c:a','aac','-b:a','192k']);$audio=[];
        if($o['audio_offset_ms'])$audio[]='asetpts=PTS+('.($o['audio_offset_ms']/1000).')/TB';
        if($o['repair_audio']||$o['audio_offset_ms'])$audio[]='aresample=async=1000:first_pts=0';
        if(!empty($o['audio_denoise']))$audio[]='afftdn=nf=-25:nr=8:tn=1';
        if(!empty($o['audio_normalize']))$audio[]='loudnorm=I=-16:TP=-1.5:LRA=11';
        $audio[]='alimiter=limit=0.95:level=false';$audio[]='apad';$args=array_merge($args,['-af',implode(',',$audio)]);
    }else $args[]='-an';
    $args=array_merge($args,['-t',(string)($until>0?min($until,(float)$m['duration']):(float)$m['duration'])]);
    if($progress)$args=array_merge($args,['-progress',$progress]);
    $args=array_merge($args,['-movflags','+faststart',$target]);run_process($args,43200,$tick);
}
