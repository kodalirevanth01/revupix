<?php
declare(strict_types=1);require_once __DIR__.'/automatic.php';
function quality_inspect(array $m,array $areas,bool $supported,?callable $tick):array{
 $config=ROOT.'/storage/tmp/'.$m['token'].'.quality.config.json';$result=ROOT.'/storage/tmp/'.$m['token'].'.quality.json';
 $track=effective_options($m)['tracking']?json_decode($m['track_json']??'null',true):null;
 try{file_put_contents($config,json_encode(['areas'=>$areas,'track'=>$track,'supported'=>$supported,'threads'=>(int)setting('worker_threads',4)]));run_process([cfg('python'),ROOT.'/bin/visual_quality.py',media_path($m,'source'),media_path($m,'output'),$m['kind'],$config,$result],1800,$tick);return json_decode(file_get_contents($result),true,512,JSON_THROW_ON_ERROR);}finally{@unlink($config);@unlink($result);}
}
function expanded_quality_area(array $area):array{
 $pad=min(.004,min($area['w'],$area['h'])*.08);
 $x=max(0,$area['x']-$pad);$y=max(0,$area['y']-$pad);
 return array_merge($area,['x'=>$x,'y'=>$y,'w'=>min(1-$x,$area['w']+2*$pad),'h'=>min(1-$y,$area['h']+2*$pad)]);
}
function visual_quality(array $m,bool $automatic,?callable $tick=null):array{
 $m=load_media((int)$m['id']);$report=['status'=>'not_assessed','issues'=>['Visual checks are disabled by the administrator.'],'sample_count'=>0];
 if(setting('quality_checks',true)){
  processing_state($m,['stage'=>'quality','frame'=>0,'total'=>0]);$areas=$automatic?json_decode($m['areas_json']??'[]',true):effective_areas($m);$auto=json_decode($m['automation_json']??'{}',true);$supported=$automatic&&($auto['watermark']??'')==='detected';
  try{$report=quality_inspect($m,$areas,$supported,$tick);
   if($supported&&!empty($report['retry_recommended'])&&setting('quality_retry',true)){
    $original=media_path($m,'output');$candidate=ROOT.'/storage/tmp/'.$m['token'].'.candidate.'.($m['kind']==='video'?'mp4':'png');$first=$report;
    if(!copy($original,$candidate))throw new RuntimeException('Cannot preserve first cleanup result.');
    try{$expanded=array_map('expanded_quality_area',$areas);$retryMedia=$m;
     if(effective_options($m)['tracking']&&!empty($m['track_json'])){
        $retryTrack=json_decode($m['track_json'],true,512,JSON_THROW_ON_ERROR);
        foreach($retryTrack['points'] as $index=>$point)$retryTrack['points'][$index]['areas']=array_map('expanded_quality_area',$point['areas']);
        $retryMedia['track_json']=json_encode($retryTrack,JSON_THROW_ON_ERROR);
     }
     processing_state($m,['stage'=>'refining','frame'=>0,'total'=>0]);render_v2($retryMedia,$tick,false,['areas'=>$expanded]);$next=quality_inspect($retryMedia,$expanded,true,$tick);
     // Only adopt a refinement if visual assessment completed and cleared the result.
     if(($next['status']??'')==='clear'&&!$next['retry_recommended']&&($next['sample_count']??0)>0){$report=$next;$report['retry']='improved';sql('UPDATE media SET areas_json=?,track_json=? WHERE id=?',[json_encode($expanded),$retryMedia['track_json']??null,$m['id']]);}else{if(!copy($candidate,$original))throw new RuntimeException('Cannot recover first cleanup result.');$report=$first;$report['retry']='original_kept';}
    }catch(Throwable $e){if(!copy($candidate,$original))throw new RuntimeException('Cannot recover first cleanup result.');if($e instanceof AppError&&$e->getCode()===499)throw $e;$report=$first;$report['retry']='original_kept';}finally{@unlink($candidate);}
   }
  }catch(Throwable $e){if($e instanceof AppError&&$e->getCode()===499)throw $e;$report=['status'=>'not_assessed','sample_count'=>0,'issues'=>['The visual check could not finish. Compare the result before using it.']];error_log('Visual check failed for media '.$m['id'].': '.$e->getMessage());}
 }
 sql('UPDATE media SET quality_json=? WHERE id=?',[json_encode($report),$m['id']]);return $report;
}
function verify_result(array $m,?callable $tick=null):void{
 processing_state($m,['stage'=>'verifying','frame'=>0,'total'=>0]);if($m['kind']==='video')run_process([cfg('ffmpeg'),'-hide_banner','-v','error','-xerror','-nostdin','-protocol_whitelist','file,pipe','-i',media_path($m,'output'),'-map','0:v:0','-map','0:a:0?','-f','null','-'],43200,$tick);
 $thumb=media_path($m,'clean_thumb');try{run_process([cfg('ffmpeg'),'-v','error','-nostdin','-y','-protocol_whitelist','file,pipe','-i',media_path($m,'output'),'-frames:v','1','-vf','scale=480:-2','-update','1',$thumb],120,$tick);sql('UPDATE media SET clean_thumb_at=UTC_TIMESTAMP() WHERE id=?',[$m['id']]);}catch(Throwable $e){if($e instanceof AppError&&$e->getCode()===499)throw $e;@unlink($thumb);sql('UPDATE media SET clean_thumb_at=NULL WHERE id=?',[$m['id']]);}
 processing_state($m,['stage'=>'complete','frame'=>0,'total'=>0]);
}
