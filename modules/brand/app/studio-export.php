<?php
declare(strict_types=1);
function studio_queue_export(array $b,int $uid,bool $csv):array {
    $p=own('projects',(int)($b['project_id']??0),$uid);$layers=validate_layers(json_decode($p['layers'],true),$uid);if(!array_filter($layers,fn($l)=>$l['visible']&&$l['opacity']>0))fail('Add a visible watermark before exporting.');
    $mode=$b['mode']??'quality';if(!in_array($mode,['quality','lossless'],true))fail('Invalid export mode.');$rows=[];
    if($csv){$raw=(string)($b['csv']??'');if(strlen($raw)>100000)fail('CSV is too large.');$f=fopen('php://temp','r+');fwrite($f,$raw);rewind($f);$headers=fgetcsv($f,0,',','"','');if(!$headers)fail('CSV is empty.');$headers=array_map(fn($v)=>trim($v,"\xEF\xBB\xBF \r\n"),$headers);if(count(array_unique($headers))!==count($headers))fail('CSV headers must be unique.');foreach($headers as $h)if(!preg_match('/^[a-zA-Z0-9_]{1,40}$/D',$h))fail('Use simple CSV column names such as name, text, qr or website.');while(($row=fgetcsv($f,0,',','"',''))!==false){if($row===[null])continue;if(count($row)!==count($headers))fail('Every CSV row must match its header.');$rows[]=array_combine($headers,$row);if(count($rows)>50)fail('Use up to 50 CSV rows.');}fclose($f);if(!$rows)fail('CSV has no data rows.');}
    else{$ids=array_values(array_unique(array_map('intval',$b['asset_ids']??[$p['asset_id']])));if(count($ids)<1||count($ids)>50)fail('Choose 1–50 media files.');foreach($ids as $id)$rows[]=['asset_id'=>$id];}
    $prepared=[];$generated=[];
    try{foreach($rows as $row){$a=own('assets',(int)($row['asset_id']??$p['asset_id']),$uid);if($a['kind']==='logo')fail('Choose image or video sources.');$edit=json_decode($p['settings']??'null',true)?:[];if($a['kind']!=='video'){$edit['trim_start']=0;$edit['trim_end']=0;$edit['captions']=[];$edit['intro_id']=0;$edit['outro_id']=0;}$opts=export_options($b['options']??[],$a);$opts['edit']=studio_settings($edit,$a,$uid);$start=$opts['preview']?$opts['preview_start']:$opts['edit']['trim_start'];$end=$opts['edit']['trim_end']?:$a['duration'];
        if($a['kind']==='video'){if($start<$opts['edit']['trim_start']||$start>=$end)fail('Preview must start inside the trimmed range.');if($opts['preview'])$opts['preview_duration']=min(5,$end-$start);if(!array_filter($layers,fn($l)=>$l['visible']&&$l['opacity']>0&&$l['start']<($opts['preview']?$start+$opts['preview_duration']:$end)&&(!$l['end']||$l['end']>$start)))fail('No watermark overlaps the selected time range.');}
        if($opts['preview']&&count($rows)>1)fail('Preview one source at a time.');$outLayers=$layers;
        if($csv){foreach($outLayers as &$l){$logo=own('assets',(int)$l['asset_id'],$uid);$spec=json_decode($logo['metadata']??'null',true)['generator']??null;if($spec&&str_contains($spec['text'],'{{')){$gen=generated_asset($spec,$uid,$row);$generated[]=$gen['id'];$l['asset_id']=$gen['id'];}}unset($l);}
        $name=$csv?clean_name($row['output_name']??$row['name']??('Variant '.(count($prepared)+1)),200):pathinfo($a['name'],PATHINFO_FILENAME);$prepared[]=['asset'=>$a,'layers'=>$outLayers,'options'=>$opts,'name'=>$name.($opts['preview']?' — preview':' — watermarked')];
    }
    db()->beginTransaction();$ids=[];try{foreach($prepared as $v){query('INSERT INTO jobs(user_id,project_id,asset_id,name,layers,mode,options) VALUES(?,?,?,?,?,?,?)',[$uid,$p['id'],$v['asset']['id'],$v['name'],json_encode($v['layers']),$v['options']['preview']?'quality':$mode,json_encode($v['options'])]);$ids[]=(int)db()->lastInsertId();}db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
    }catch(Throwable $e){foreach($generated as $id){$a=own('assets',(int)$id,$uid);query('DELETE FROM assets WHERE id=?',[$id]);foreach(array_filter([$a['path'],$a['thumb'],$a['render_path']]) as $path)@unlink(storage($path));}throw $e;}
    audit('export.queued',count($ids).' files');return ['ids'=>$ids];
}
function animation_expr(array $frames,string $key,float $fallback):string {
    if(!$frames)return (string)$fallback;$last=end($frames);$expr=(string)$last[$key];
    for($i=count($frames)-2;$i>=0;$i--){$a=$frames[$i];$b=$frames[$i+1];$diff=$b[$key]-$a[$key];$span=$b['t']-$a['t'];$expr="if(lt(t,{$b['t']}),{$a[$key]}+($diff)*(t-{$a['t']})/$span,$expr)";}
    $first=$frames[0];return "if(lt(t,{$first['t']}),{$first[$key]},$expr)";
}
function ass_time(float $seconds):string {$cs=(int)round($seconds*100);return sprintf('%d:%02d:%02d.%02d',intdiv($cs,360000),intdiv($cs%360000,6000),intdiv($cs%6000,100),$cs%100);}
function caption_ass(array $s,int $w,int $h,int $jobId):string {
    $rgb=fn($c)=>'&H00'.substr($c,5,2).substr($c,3,2).substr($c,1,2);$font=premium_font_family($s['font'],(int)($GLOBALS['render_uid']??0));$size=max(12,(int)round($h*$s['caption_size']/100));$color=$rgb($s['caption_color']);$bg=$rgb($s['caption_background']);$margin=(int)round($h*.12);
    $out="[Script Info]\nScriptType: v4.00+\nPlayResX: $w\nPlayResY: $h\nWrapStyle: 0\n[V4+ Styles]\nFormat: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\nStyle: Default,$font,$size,$color,$color,$bg,$bg,0,0,0,0,100,100,0,0,3,3,0,2,30,30,$margin,1\n[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n";
    foreach($s['captions'] as $c){$text=str_replace(['\\','{','}',"\r","\n"],['＼','（','）','','\\N'],$c['text']);$out.='Dialogue: 0,'.ass_time($c['start']).','.ass_time($c['end']).',Default,,0,0,0,,'.$text."\n";}
    $rel='tmp/captions-'.$jobId.'.ass';file_put_contents(storage($rel),$out);return 'storage/'.$rel;
}
require_once __DIR__.'/r02-brand-care.php';
function studio_export_command(array $job,array $source,string $target):array {
    $GLOBALS['render_uid']=(int)$job['user_id'];
    $raw=json_decode($job['options']??'null',true)?:[];$options=export_options($raw,$source);$s=studio_settings($raw['edit']??null,$source,(int)$job['user_id']);[$w,$h]=studio_dimensions($s,$source);$video=$source['kind']==='video';$metadata=json_decode($source['metadata']??'null',true)?:probe(storage($source['path']))['metadata'];$fps=max(1,min(120,(float)($metadata['fps']?:25)));
    $args=[cfg('ffmpeg'),'-hide_banner','-loglevel','error','-nostdin','-y','-progress','pipe:1',...($video?r02_brand_video_input_flags():[]),'-i',storage($source['path'])];$layers=array_values(array_filter(json_decode($job['layers'],true),fn($l)=>$l['visible']&&$l['opacity']>0));$logos=[];
    foreach($layers as $l){$logo=own('assets',(int)$l['asset_id'],(int)$job['user_id']);$logos[]=$logo;$lm=json_decode($logo['metadata'],true);$animated=!empty($lm['animated']);if($video){if($animated)array_push($args,'-stream_loop','-1');else array_push($args,'-loop','1','-framerate',(string)$fps);}array_push($args,'-i',storage($lm['animated_path']??($animated&&str_starts_with($logo['mime'],'video/')?$logo['path']:($logo['render_path']??$logo['path']))));}
    $cw=max(1,(int)floor($source['width']*$s['crop_w']));$ch=max(1,(int)floor($source['height']*$s['crop_h']));$cx=(int)floor($source['width']*$s['crop_x']);$cy=(int)floor($source['height']*$s['crop_y']);
    $care=$video?r02_brand_video_filter($job,(int)$source['id'],$fps):'';
    $filters=["[0:v]setpts=PTS-STARTPTS,{$care}setsar=1,crop=$cw:$ch:$cx:$cy:exact=1,scale=$w:$h:force_original_aspect_ratio=decrease:flags=lanczos,pad=$w:$h:(ow-iw)/2:(oh-ih)/2:color=black[base]"];$last='base';
    foreach($layers as $i=>$l){$index=$i+1;$lw=max(1,(int)round($w*$l['width']));$lh=max(1,(int)round($lw*$logos[$i]['height']/$logos[$i]['width']));$rad=round($l['rotation']*M_PI/180,7);$alpha=(float)$l['opacity'];$frames=$video?($l['keyframes']??[]):[];$zoom=animation_expr($frames,'scale',1);
        $rate=$video?"fps=$fps,":'';
        $filters[]="[$index:v]{$rate}scale=$lw:$lh:flags=lanczos,format=rgba,setpts=PTS-STARTPTS[raw$i]";$flat='raw'.$i;
        if(($l['plate']??'none')!=='none'){$pad=(int)round($lw*($l['padding']??.025));$pw=$lw+2*$pad;$ph=$lh+2*$pad;$color=$l['plate'];$pa=(float)($l['plate_opacity']??.92);$filters[]="color=c=$color@$pa:s={$pw}x{$ph}:r=$fps,format=rgba[plate$i]";$filters[]="[plate$i][raw$i]overlay=x=$pad:y=$pad:format=auto:shortest=1[flat$i]";$flat='flat'.$i;}
        $fade='';if($video){$ls=(float)$l['start'];$le=$l['end']>0?min((float)$l['end'],(float)$source['duration']):(float)$source['duration'];$span=max(0,$le-$ls);$fi=min((float)($l['fade_in']??0),$span/2);$fo=min((float)($l['fade_out']??0),$span/2);if($fi>0)$fade.=",fade=t=in:st=$ls:d=$fi:alpha=1";if($fo>0){$fs=$le-$fo;$fade.=",fade=t=out:st=$fs:d=$fo:alpha=1";}}
        $scale=$frames?",scale=w='max(1,iw*($zoom))':h='max(1,ih*($zoom))':eval=frame":'';
        $filters[]="[{$flat}]colorchannelmixer=aa=$alpha,rotate=$rad:ow=rotw($rad):oh=roth($rad):c=none{$fade}{$scale}[logo$i]";
        $tile=(int)($l['tile']??1);$n=$tile*$tile;$timing='';if($video){$start=(float)$l['start'];$end=$l['end']>0?(float)$l['end']:(float)$source['duration']+1;$timing=":enable='between(t,$start,$end)'";}
        if($n>1)$filters[]="[logo$i]split=$n".implode('',array_map(fn($k)=>"[tile{$i}_$k]",range(0,$n-1)));
        for($k=0;$k<$n;$k++){$x=$n>1?(string)($w*(($k%$tile)+.5)/$tile):"$w*(".animation_expr($frames,'x',(float)$l['x']).')';$y=$n>1?(string)($h*(intdiv($k,$tile)+.5)/$tile):"$h*(".animation_expr($frames,'y',(float)$l['y']).')';$mark=$n>1?"tile{$i}_$k":"logo$i";$out="v{$i}_$k";$filters[]="[$last][$mark]overlay=x='$x-overlay_w/2':y='$y-overlay_h/2':format=auto:eval=frame{$timing}[$out]";$last=$out;}
    }
    if($video&&$s['captions']){$ass=caption_ass($s,$w,$h,(int)$job['id']);$filters[]="[$last]ass=filename='$ass':fontsdir='storage/uploads'[captioned]";$last='captioned';}
    $concat=$video&&!$options['preview']&&($s['intro_id']||$s['outro_id']);$start=$options['preview']?$options['preview_start']:$s['trim_start'];$end=$s['trim_end']?:$source['duration'];$duration=$end-$start;$audioMap=null;
    if($concat){$clips=[];$next=count($layers)+1;foreach(['intro_id','outro_id'] as $key)if($s[$key]){$a=own('assets',$s[$key],(int)$job['user_id']);$a['index']=$next++;$clips[$key]=$a;array_push($args,...r02_brand_video_input_flags());array_push($args,'-i',storage($a['path']));}
        $filters[]="[$last]trim=start=$start:end=$end,setpts=PTS-STARTPTS,fps=$fps,setsar=1,format=yuv444p[mainclip]";$pieces=[];$audio=$options['audio']!=='mute';
        foreach(['intro_id','main','outro_id'] as $key){if($key!=='main'&&!isset($clips[$key]))continue;if($key==='main'){$label='mainclip';$idx=0;$d=$duration;$st=$start;$hasAudio=count($metadata['audio'])>0;}else{$a=$clips[$key];$idx=$a['index'];$d=(float)$a['duration'];$st=0;$label=$key;$m=json_decode($a['metadata']??'null',true)?:probe(storage($a['path']))['metadata'];$hasAudio=count($m['audio'])>0;$clipCare=r02_brand_video_filter($job,(int)$a['id'],$fps);$filters[]="[$idx:v]setpts=PTS-STARTPTS,{$clipCare}scale=$w:$h:force_original_aspect_ratio=decrease,pad=$w:$h:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1,fps=$fps,format=yuv444p[$label]";}
            $pieces[]="[$label]";if($audio){$al='a'.$key;if($hasAudio){$ae=$st+$d;$filters[]="[$idx:a:0]atrim=start=$st:end=$ae,asetpts=PTS-STARTPTS,".r02_brand_audio_filter(true).",aformat=sample_fmts=fltp:channel_layouts=stereo,apad,atrim=duration={$d}[$al]";}else{$filters[]="anullsrc=r=48000:cl=stereo,atrim=duration={$d}[$al]";}$pieces[]="[$al]";}}
        $count=1+count($clips);$filters[]=implode('',$pieces)."concat=n=$count:v=1:a=".($audio?'1[final][audioout]':'0[final]');$last='final';if($audio)$audioMap='[audioout]';
    }
    array_push($args,'-filter_complex_threads','1','-filter_complex',implode(';',$filters),'-map',"[$last]",'-map_metadata','0');
    if(!$video)array_push($args,'-frames:v','1','-c:v','png','-pix_fmt','rgba','-compression_level','6');
    else{if($job['mode']==='lossless')array_push($args,'-c:v','ffv1','-level','3','-pix_fmt','bgra');else{$crf=['compact'=>23,'high'=>18,'maximum'=>14][$options['profile']];array_push($args,...premium_codec_args($options['encoder'],$w,$h,$crf));array_push($args,'-pix_fmt',($w%2||$h%2)?'yuv444p':'yuv420p','-movflags','+faststart');}
        if($options['audio']==='mute')array_push($args,'-an');elseif($concat)array_push($args,'-map',$audioMap,'-c:a','aac','-b:a','320k');else{array_push($args,'-map','0:a?');foreach($metadata['audio']??[] as $i=>$a){array_push($args,"-c:a:$i",'aac',"-b:a:$i",'320k',"-filter:a:$i",r02_brand_audio_filter());}}
        if(!$concat&&$start>0)array_push($args,'-ss',(string)$start);array_push($args,'-t',(string)job_duration($job,$source));}
    array_push($args,'-threads','2',$target);return $args;
}
