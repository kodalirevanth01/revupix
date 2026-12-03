<?php
declare(strict_types=1);
require_once __DIR__.'/processing.php';

function processing_state(array $m,array $state):void {
    sql('UPDATE media SET processing_json=? WHERE id=?',[json_encode($state,JSON_THROW_ON_ERROR),$m['id']]);
}

/** A successful upload can be retried without scheduling the same media twice. */
function automatic_upload(int $uid,int $mid):array {
    $m=own_media($mid,$uid);
    if(in_array($m['status'],['queued','processing','done'],true))return ['queued'=>true,'status'=>$m['status']];
    try{require_once __DIR__.'/workflows-v8.php';workflow_attach($uid,$mid);queue_files($uid,(int)$m['batch_id'],[$mid],false,true);return ['queued'=>true,'status'=>'queued'];}
    catch(AppError $e){$latest=own_media($mid,$uid);if(in_array($latest['status'],['queued','processing','done'],true))return ['queued'=>true,'status'=>$latest['status']];
        if(defer_auto_quota($uid,$mid,$e))return ['queued'=>false,'waiting'=>true,'status'=>'ready','auto_wait_until'=>$e->resetAt];
        sql('UPDATE media SET error=? WHERE id=?',[mb_substr($e->getMessage(),0,500),$mid]);return ['queued'=>false,'status'=>'ready','attention'=>$e->getMessage(),'reason'=>$e->getCode()];}
}

function automatic_plan(array $m,?callable $tick=null):array {
    processing_state($m,['stage'=>'detecting','frame'=>0,'total'=>0]);
    $out=ROOT.'/storage/tmp/'.$m['token'].'.auto.json';
    try{run_process([cfg('python'),ROOT.'/bin/auto_detect.py',media_path($m,'source'),$m['kind'],$out],1800,$tick);$d=json_decode(file_get_contents($out),true,512,JSON_THROW_ON_ERROR);}finally{@unlink($out);}
    $track=$d['track']??null;
    unset($d['track']);
    sql('UPDATE media SET detection_json=?,track_json=? WHERE id=?',[json_encode($d),$track?json_encode($track):null,$m['id']]);
    $health=[];if($m['kind']==='video'){
        processing_state($m,['stage'=>'checking','frame'=>0,'total'=>0]);
        try{$health=inspect_video($m,$tick);}catch(Throwable $e){if($e instanceof AppError&&$e->getCode()===499)throw $e;$health=['incomplete'=>true,'findings'=>['Detailed health scan unavailable; baseline timing repair will still run.']];}
        sql('UPDATE media SET health_json=? WHERE id=?',[json_encode($health),$m['id']]);
    }
    $areas=$d['areas']??[];$o=effective_options($m);$workflow=json_decode(sql('SELECT definition FROM workflow_runs WHERE media_id=?',[$m['id']])->fetchColumn()?:'null',true);
    $o=array_merge($o,['mode'=>'enhanced','tracking'=>$track!==null,'repair_playback'=>$m['kind']==='video','audio_normalize'=>$m['kind']==='video'&&($workflow['audio_normalize']??true),'repair_audio'=>$m['kind']==='video','audio_offset_ms'=>0,'stabilize_cleanup'=>$m['kind']==='video'&&count($areas)>0&&$track===null,'reduce_flicker'=>!empty($health['brightness_flicker'])]);
    $report=['automatic'=>true,'watermark'=>count($areas)>0?'detected':'not_detected','confidence'=>$d['confidence']??0,'sample_count'=>$d['sample_count']??1,'actions'=>$m['kind']==='video'?['Frame timing normalized','Audio timestamps repaired','Audio loudness normalized and output peaks limited']:[],'notes'=>[]];
    if(isset($health['has_audio'])&&!$health['has_audio']){
        $report['actions']=array_values(array_filter($report['actions'],fn($action)=>!str_starts_with($action,'Audio ')));
    }elseif(!$o['audio_normalize'])$report['actions']=array_values(array_filter($report['actions'],fn($a)=>$a!=='Audio loudness normalized and output peaks limited'));if($o['audio_denoise']&&($health['has_audio']??true))$report['actions'][]='Gentle audio noise reduction applied';
    if($areas)$report['actions'][]='Detected watermark cleaned';else $report['notes'][]='No reliable supported watermark was found. No area was erased. Fine-tune is available if a visible mark remains.';
    if($track)$report['actions'][]='Moving watermark followed across frames';
    if($o['stabilize_cleanup'])$report['actions'][]='Static cleanup shimmer reduced';if($o['reduce_flicker'])$report['actions'][]='Detected brightness flicker reduced';
    if(!empty($health['possible_freezes']))$report['notes'][]='Possible frozen or still sections were found. Missing motion cannot be recreated.';
    if(!empty($health['incomplete']))$report['notes'][]='The detailed health check was incomplete.';
    sql('UPDATE media SET automation_json=?,areas_json=?,options_json=? WHERE id=?',[json_encode($report),$areas?json_encode($areas):null,json_encode($o),$m['id']]);
    return ['areas'=>$areas,'options'=>$o,'report'=>$report,'track'=>$track];
}

function automatic_render(array $m,?callable $tick=null):void {
    $plan=automatic_plan($m,$tick);$m['options_json']=json_encode($plan['options']);$m['track_json']=$plan['track']?json_encode($plan['track']):null;
    processing_state($m,['stage'=>'preparing','frame'=>0,'total'=>0]);
    $repair=render_v2($m,$tick,false,['automatic'=>true,'areas'=>$plan['areas']]);
    if(isset($repair['blank_frames_restored'])){
        $report=$plan['report'];
        $count=(int)$repair['blank_frames_restored'];
        $report['blank_frames_restored']=$count;
        if($count>0)$report['actions'][]=sprintf('%d isolated blank %s repaired using neighboring frames',$count,$count===1?'frame':'frames');
        sql('UPDATE media SET automation_json=? WHERE id=?',[json_encode($report),$m['id']]);
    }
}
