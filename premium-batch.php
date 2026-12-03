<?php
declare(strict_types=1);
function premium_batch_options(array $b,int $uid,array $ids):array {
    $formats=$b['outputs']??['original'];if(!is_array($formats)||!$formats||count($formats)>4||array_diff($formats,['original','portrait','landscape','square']))fail('Choose original, portrait, landscape or square outputs.');
    $fit=$b['fit']??'contain';if(!in_array($fit,['contain','crop','smart'],true))fail('Choose a valid format fit.');
    $motion=$b['motion']??'none';if(!in_array($motion,['none','slide','zoom'],true))fail('Choose a valid animation.');
    $s=['outputs'=>array_values(array_unique($formats)),'fit'=>$fit,'motion'=>$motion,'relative_timing'=>(bool)($b['relative_timing']??false),
        'start_percent'=>numeric_value($b['start_percent']??0,0,99,'start percent'),'end_percent'=>numeric_value($b['end_percent']??100,1,100,'end percent'),
        'fade'=>numeric_value($b['fade']??0,0,5,'fade duration'),'clips'=>[],'captions'=>[],'smart_placement'=>(bool)($b['smart_placement']??false)];
    if($s['end_percent']<=$s['start_percent'])fail('End percentage must follow start.');
    foreach(['portrait','landscape','square'] as $format){$s['clips'][$format]=[];foreach(['intro_id','outro_id'] as $key){$id=(int)($b['clips'][$format][$key]??0);if($id){$a=own('assets',$id,$uid);if($a['kind']!=='video'||$a['duration']>60)fail('Intro/outro must be videos up to 60 seconds.');}$s['clips'][$format][$key]=$id;}}
    $captions=$b['captions']??[];if(is_array($captions))$captions=array_filter($captions,fn($v)=>$v!==null&&$v!=='');if(!is_array($captions)||count($captions)>50)fail('Use captions for up to 50 sources.');foreach($captions as $id=>$srt){if(!in_array((int)$id,$ids,true))continue;$a=own('assets',(int)$id,$uid);parse_srt((string)$srt,(float)$a['duration']);$s['captions'][(string)$id]=(string)$srt;}
    return $s;
}
function premium_batch_prepare(array $d,int $uid,bool $preview=false):array {
    if(!$d['asset_ids'])fail('Add at least one video.');$out=[];$seen=[];$advanced=$d['advanced'];
    foreach($d['asset_ids'] as $id){$a=own('assets',$id,$uid);foreach($advanced['outputs'] as $output){$format=$output==='original'?batch_format($a):$output;if($preview&&isset($seen[$format]))continue;$seen[$format]=true;
        $dimensions=['portrait'=>[1080,1920],'landscape'=>[1920,1080],'square'=>[1080,1080]];
        [$w,$h]=$output==='original'?[$a['width'],$a['height']]:$dimensions[$format];$edit=['output_width'=>$w,'output_height'=>$h]+$advanced['clips'][$format];
        $analysis=json_decode(one('SELECT result FROM media_analysis WHERE asset_id=?',[$id])['result']??'{}',true);
        if($advanced['fit']!=='contain'&&$output!=='original'){
            $ratio=$w/$h;$cropW=min(1,$ratio*$a['height']/$a['width']);$cropH=min(1,$a['width']/$a['height']/$ratio);$cx=.5;$cy=.5;
            if($advanced['fit']==='smart'&&!empty($analysis['track'])){$cx=array_sum(array_column($analysis['track'],'x'))/count($analysis['track']);$cy=array_sum(array_column($analysis['track'],'y'))/count($analysis['track']);}
            $edit+=['crop_w'=>$cropW,'crop_h'=>$cropH,'crop_x'=>max(0,min(1-$cropW,$cx-$cropW/2)),'crop_y'=>max(0,min(1-$cropH,$cy-$cropH/2))];
        }
        if(!empty($advanced['captions'][(string)$id]))$edit['captions']=parse_srt($advanced['captions'][(string)$id],(float)$a['duration']);
        $layers=[];foreach($d['layouts'][$format] as $i=>$l){
            if($advanced['relative_timing']){$l['start']=$a['duration']*$advanced['start_percent']/100;$l['end']=$a['duration']*$advanced['end_percent']/100;}
            if($advanced['fade']){$l['fade_in']=$advanced['fade'];$l['fade_out']=$advanced['fade'];}
            if($advanced['smart_placement']&&!empty($analysis['ranking'])){$suggest=$analysis['ranking'][$i%4];$l['x']=str_ends_with($suggest['corner'],'l')?.18:.82;$l['y']=str_starts_with($suggest['corner'],'t')?.14:.78;$l['plate']=$suggest['plate'];}
            $l=batch_fit($l,own('assets',(int)$l['asset_id'],$uid),['width'=>$w,'height'=>$h]);
            if($advanced['motion']!=='none'){$end=$l['end']?:$a['duration'];$span=max(.04,min(1,$end-$l['start']));$l['keyframes']=[['t'=>$l['start'],'x'=>$advanced['motion']==='slide'?.5:$l['x'],'y'=>$l['y'],'scale'=>$advanced['motion']==='zoom'?.4:1],['t'=>$l['start']+$span,'x'=>$l['x'],'y'=>$l['y'],'scale'=>1]];$l['tile']=1;}
            $layers[]=$l;
        }
        if(!array_filter($layers,fn($l)=>$l['visible']&&$l['opacity']>0&&$l['start']<$a['duration']))fail('Add a visible watermark within the '.$format.' video duration.');
        $opts=export_options($d['options'],$a);$opts['edit']=studio_settings($edit,$a,$uid);$opts['premium']=['format'=>$format,'fit'=>$advanced['fit'],'placement'=>$advanced['smart_placement']?'sampled suggestion':'manual','crop_subject'=>$analysis['subject']??'center fallback'];
        if($preview){$opts['preview']=true;$opts['preview_start']=min(max(0,min(array_column($layers,'start'))),max(0,$a['duration']-.04));$opts['preview_duration']=min(5,$a['duration']-$opts['preview_start']);}
        $out[]=['asset'=>$a,'format'=>$format,'layers'=>$layers,'options'=>$opts];
    }}if(count($out)>150)fail('Choose at most 150 output variants per batch.');return $out;
}
function premium_queue_prepared(array $items,int $uid,string $name,int $workspace=0,?string $key=null):int {
    query('INSERT INTO batch_runs(user_id,workspace_id,name,request_key,total) VALUES(?,?,?,?,?)',[$uid,$workspace?:null,$name,$key??substr(bin2hex(random_bytes(18)),0,36),count($items)]);$id=(int)db()->lastInsertId();
    foreach($items as $item){$a=$item['asset'];query('INSERT INTO jobs(user_id,asset_id,name,layers,mode,options) VALUES(?,?,?,?,?,?)',[$uid,$a['id'],mb_substr(pathinfo($a['name'],PATHINFO_FILENAME),0,160).' - '.$item['format'].(!empty($item['options']['preview'])?' preview':' watermarked'),json_encode($item['layers']),'quality',json_encode($item['options'])]);query('INSERT INTO batch_items(run_id,job_id,format) VALUES(?,?,?)',[$id,(int)db()->lastInsertId(),$item['format']]);}return $id;
}
