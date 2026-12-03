<?php
declare(strict_types=1);
function numeric_value(mixed $v,float $min,float $max,string $name):float {if(!is_numeric($v)||!is_finite((float)$v)||$v<$min||$v>$max)fail('Invalid '.$name.'.');return (float)$v;}
function studio_builtin_fonts():array {
    $defaults=PHP_OS_FAMILY==='Windows'?['Segoe UI'=>'C:/Windows/Fonts/segoeui.ttf','Arial'=>'C:/Windows/Fonts/arial.ttf','Georgia'=>'C:/Windows/Fonts/georgia.ttf']:['Segoe UI'=>'/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf','Arial'=>'/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf','Georgia'=>'/usr/share/fonts/truetype/dejavu/DejaVuSerif.ttf'];
    return array_replace($defaults,cfg('fonts',[]));
}
function studio_fonts(?int $uid=null):array {return studio_builtin_fonts()+premium_fonts($uid??(int)($GLOBALS['render_uid']??(current_user()['id']??0)));}
function studio_settings(mixed $b,array $source,int $uid):array {
    if($b===null)$b=[];if(!is_array($b))fail('Invalid project settings.');$video=$source['kind']==='video';$duration=(float)$source['duration'];
    $s=['trim_start'=>numeric_value($b['trim_start']??0,0,$video?max(0,$duration-.04):0,'trim start'),'trim_end'=>numeric_value($b['trim_end']??0,0,$duration,'trim end')];
    if($s['trim_end']&&$s['trim_end']<=$s['trim_start'])fail('Trim end must follow trim start.');
    foreach(['crop_x'=>0,'crop_y'=>0,'crop_w'=>1,'crop_h'=>1] as $k=>$d)$s[$k]=numeric_value($b[$k]??$d,in_array($k,['crop_w','crop_h'])?.05:0,1,$k);
    if($s['crop_x']+$s['crop_w']>1.00001||$s['crop_y']+$s['crop_h']>1.00001)fail('The crop must stay inside the source.');
    foreach(['output_width','output_height'] as $k)$s[$k]=(int)numeric_value($b[$k]??0,0,7680,$k);
    if((!$s['output_width'])!==(!$s['output_height'])||($s['output_width']&&min($s['output_width'],$s['output_height'])<64)||$s['output_width']*$s['output_height']>33000000)fail('Choose both output dimensions, between 64 and 7680 pixels and at most 33 megapixels.');
    $s['guides']=(bool)($b['guides']??true);$s['caption_safe']=(bool)($b['caption_safe']??true);
    $s['caption_size']=(int)numeric_value($b['caption_size']??4,1,10,'caption size');$s['caption_color']=studio_color($b['caption_color']??'#ffffff');$s['caption_background']=studio_color($b['caption_background']??'#111111');
    $s['font']=$b['font']??'Segoe UI';if(!isset(studio_fonts($uid)[$s['font']]))fail('Choose an installed studio font.');
    $s['captions']=[];$cues=$b['captions']??[];if(!is_array($cues)||count($cues)>3000)fail('Use up to 3000 caption cues.');
    foreach($cues as $cue){$start=numeric_value($cue['start']??-1,0,$duration,'caption start');$end=numeric_value($cue['end']??-1,0,$duration,'caption end');if($end<=$start)fail('Caption end must follow start.');$text=clean_name($cue['text']??'',500);$s['captions'][]=['start'=>$start,'end'=>$end,'text'=>$text];}
    usort($s['captions'],fn($a,$b)=>$a['start']<=>$b['start']);
    foreach(['intro_id','outro_id'] as $k){$id=(int)($b[$k]??0);$s[$k]=$id;if($id){$a=own('assets',$id,$uid);if(!$video||$a['kind']!=='video'||$a['duration']>60)fail('Intro/outro must be videos of 60 seconds or less.');}}
    return $s;
}
function studio_dimensions(array $s,array $a):array {return [$s['output_width']?:max(1,(int)floor($a['width']*$s['crop_w'])),$s['output_height']?:max(1,(int)floor($a['height']*$s['crop_h']))];}
function studio_color(mixed $s):string {if(!is_string($s)||!preg_match('/^#[0-9a-fA-F]{6}$/D',$s))fail('Use a six-digit colour.');return strtolower($s);}
function studio_python():string {return cfg('python',PHP_OS_FAMILY==='Windows'?'C:/laragon/bin/watermark-studio-python/Scripts/python.exe':'python3');}
function studio_python_request(array $request,int $timeout=120):array {
    $tmp=storage('tmp/'.bin2hex(random_bytes(16)).'.json');file_put_contents($tmp,json_encode($request,JSON_UNESCAPED_UNICODE));
    try{[$exit,$out,$error]=run_process([studio_python(),ROOT.'/bin/studio-media.py',$tmp],$timeout,PHP_SAPI==='cli'?function(){set_setting('worker_heartbeat',(string)time());if(isset($GLOBALS['premium_task_id']))query('UPDATE studio_tasks SET heartbeat_at=UTC_TIMESTAMP() WHERE id=?',[$GLOBALS['premium_task_id']]);}:null);if($exit!==0){error_log('Local media helper: '.$error);$message=match($request['action']){'unpack'=>str_contains($error,'Unexpected backup entry')?'Unexpected backup entry. Choose an unmodified Watermark Studio backup.':'Backup validation failed. Choose an unmodified Watermark Studio backup.','qr'=>'QR generation failed. Try shorter content and confirm the local media tools are installed.',default=>'Local transcription could not finish. Check the application log and available memory, then try again.'};throw new RuntimeException($message);}$r=json_decode($out,true);if(!is_array($r))throw new RuntimeException('Local media helper returned invalid data.');return $r;}finally{@unlink($tmp);}
}
function generator_spec(array $b):array {
    $type=$b['type']??'text';if(!in_array($type,['text','qr'],true))fail('Choose text or QR.');$text=clean_name($b['text']??'',500);$font=$b['font']??'Segoe UI';if(!isset(studio_fonts()[$font]))fail('Invalid font.');
    return ['type'=>$type,'text'=>$text,'font'=>$font,'color'=>studio_color($b['color']??'#ffffff'),'background'=>($b['background']??'transparent')==='transparent'?'transparent':studio_color($b['background'])];
}
function expand_template(string $text,array $values):string {
    return preg_replace_callback('/\{\{([a-zA-Z0-9_]+)\}\}/',function($m)use($values){if(!array_key_exists($m[1],$values))fail('Missing CSV field: '.$m[1]);return (string)$values[$m[1]];},$text);
}
function generated_asset(array $spec,int $uid,?array $values=null):array {
    $spec=generator_spec($spec);$user=one('SELECT name,email FROM users WHERE id=?',[$uid]);$defaults=['name'=>$user['name'],'username'=>$user['email'],'date'=>date('Y-m-d')];
    if($values===null){$defaults+=['website'=>'https://example.com','text'=>'Your text','qr'=>'https://example.com'];preg_match_all('/\{\{([a-zA-Z0-9_]+)\}\}/',$spec['text'],$tokens);foreach($tokens[1] as $token)if(!isset($defaults[$token]))$defaults[$token]='['.$token.']';}
    $values=array_merge($defaults,$values??[]);
    $text=expand_template($spec['text'],$values);if(mb_strlen($text)>1000||trim($text)==='')fail('Generated content must contain 1–1000 characters.');
    $relative='uploads/'.bin2hex(random_bytes(20)).'.png';$path=storage($relative);
    try{
        if($spec['type']==='qr')studio_python_request(['action'=>'qr','text'=>$text,'output'=>$path]);
        else{
            $font=studio_fonts()[$spec['font']];$lines=explode("\n",str_replace("\r",'',$text));if(count($lines)>8)fail('Text watermarks support up to eight lines.');$size=56;$width=1;
            foreach($lines as $line){$box=imagettfbbox($size,0,$font,$line);$width=max($width,$box[2]-$box[0]);}if($width>8000)fail('Text watermark is too wide. Add line breaks.');
            $im=imagecreatetruecolor($width+40,count($lines)*85+25);imagealphablending($im,false);imagesavealpha($im,true);
            $color=fn($hex,$alpha=0)=>imagecolorallocatealpha($im,hexdec(substr($hex,1,2)),hexdec(substr($hex,3,2)),hexdec(substr($hex,5,2)),$alpha);
            imagefill($im,0,0,$spec['background']==='transparent'?$color('#000000',127):$color($spec['background']));imagealphablending($im,true);
            foreach($lines as $i=>$line)imagettftext($im,$size,0,20,70+$i*85,$color($spec['color']),$font,$line);imagepng($im,$path);imagedestroy($im);
        }
        $a=register_asset($relative,mb_substr(($spec['type']==='qr'?'QR · ':'Text · ').$text,0,200).'.png','logo',$uid,'image/png');$meta=json_decode($a['metadata'],true);$meta['generator']=$spec;query('UPDATE assets SET metadata=? WHERE id=?',[json_encode($meta),$a['id']]);$a['metadata']=$meta;unset($a['path'],$a['render_path'],$a['thumb']);return $a;
    }catch(Throwable $e){@unlink($path);throw $e;}
}
function parse_srt(string $srt,float $duration):array {
    if(strlen($srt)>1000000)fail('Caption file is too large.');$srt=str_replace(["\r\n","\r"],"\n",trim($srt,"\xEF\xBB\xBF \n\r\t"));$cues=[];
    foreach(preg_split('/\n\s*\n/',$srt) as $block){if(!trim($block))continue;if(!preg_match('/(?:^|\n)(\d{1,3}):(\d{2}):(\d{2})[,.](\d{3})\s*-->\s*(\d{1,3}):(\d{2}):(\d{2})[,.](\d{3})[^\n]*\n([\s\S]+)/',$block,$m))fail('Invalid SRT cue.');$start=$m[1]*3600+$m[2]*60+$m[3]+$m[4]/1000;$end=$m[5]*3600+$m[6]*60+$m[7]+$m[8]/1000;if($end<=$start||$start>=$duration)fail('Caption times are outside this video.');$cues[]=['start'=>$start,'end'=>min($end,$duration),'text'=>strip_tags(trim($m[9]))];}return $cues;
}
function studio_revision(array $p):void {query('INSERT INTO project_revisions(project_id,version,snapshot) VALUES(?,?,?)',[$p['id'],$p['version'],json_encode(['name'=>$p['name'],'asset_id'=>$p['asset_id'],'layers'=>is_array($p['layers'])?$p['layers']:json_decode($p['layers'],true),'settings'=>is_array($p['settings']??null)?$p['settings']:json_decode($p['settings']??'null',true)])]);}
function studio_review(int $id,int $uid):array {return one('SELECT r.*,j.name,j.asset_id,j.mode,j.output_metadata,j.output_path,j.status AS job_status FROM reviews r JOIN jobs j ON j.id=r.job_id WHERE r.id=? AND (r.owner_id=? OR r.reviewer_id=?)',[$id,$uid,$uid])??fail('Review not found.',404);}
function studio_in_use(int $id,int $uid):void {
    batch_in_use($id,$uid);
    premium_in_use($id,$uid);
    foreach(query('SELECT definition FROM brand_kits WHERE user_id=?',[$uid])->fetchAll() as $r){$d=json_decode($r['definition'],true);if(in_array($id,array_map('intval',array_merge($d['logo_ids']??[],array_column($d['layers']??[],'asset_id'),[$d['intro_id']??0,$d['outro_id']??0])),true))fail('This media belongs to a brand kit.',409);}
    foreach(query("SELECT kind,input FROM studio_tasks WHERE user_id=? AND status IN ('queued','processing')",[$uid])->fetchAll() as $task){$input=json_decode($task['input'],true);if($task['kind']==='backup'||(int)($input['asset_id']??0)===$id)fail('Wait for the active studio task to finish before deleting this media.',409);}
    foreach(['projects'=>'settings','jobs'=>'options'] as $table=>$column)foreach(query("SELECT $column FROM $table WHERE user_id=?",[$uid])->fetchAll() as $r){$d=json_decode($r[$column]??'null',true)?:[];if($table==='jobs')$d=$d['edit']??[];if(in_array($id,[(int)($d['intro_id']??0),(int)($d['outro_id']??0)],true))fail('This media is used as an intro or outro.',409);}
    foreach(query('SELECT snapshot FROM project_revisions r JOIN projects p ON p.id=r.project_id WHERE p.user_id=?',[$uid])->fetchAll() as $r){$d=json_decode($r['snapshot'],true);if((int)$d['asset_id']===$id)fail('This media is used by project revision history.',409);foreach($d['layers'] as $l)if((int)$l['asset_id']===$id)fail('This logo is used by project revision history.',409);foreach(['intro_id','outro_id'] as $k)if((int)($d['settings'][$k]??0)===$id)fail('This media is used by project revision history.',409);}
}
