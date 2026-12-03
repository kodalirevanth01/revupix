<?php
declare(strict_types=1);
require_once __DIR__.'/suite.php';
require_once __DIR__.'/workflows-v9.php';
function workflow_attach(int $uid,int $mid):void{
 $m=own_media($mid,$uid);if($m['kind']!=='video')return;
 $w=sql('SELECT w.* FROM workflows w JOIN users u ON u.workflow_id=w.id AND u.id=w.user_id WHERE u.id=?',[$uid])->fetch();if(!$w)return;
 sql('INSERT IGNORE INTO workflow_runs(user_id,media_id,workflow_id,definition) VALUES(?,?,?,?)',[$uid,$mid,$w['id'],$w['definition']]);
 $d=json_decode($w['definition'],true);$o=effective_options(load_media($mid));$o['audio_denoise']=(bool)$d['audio_denoise'];$o['audio_normalize']=(bool)$d['audio_normalize'];sql('UPDATE media SET options_json=? WHERE id=?',[json_encode($o),$mid]);
}
function workflow_tick():void{
 foreach(sql("SELECT r.*,m.status AS media_status FROM workflow_runs r JOIN media m ON m.id=r.media_id WHERE m.status IN ('done','failed','canceled','expired') AND r.status NOT IN ('done','failed','cancelled') AND (r.available_at IS NULL OR r.available_at<=UTC_TIMESTAMP()) ORDER BY COALESCE(r.available_at,'1970-01-01'),r.id LIMIT 10")->fetchAll()as $r){
  if(in_array($r['media_status'],['failed','canceled','expired'],true)){sql("UPDATE workflow_runs SET status='failed',error='Source processing failed or expired.' WHERE id=? AND status NOT IN ('done','failed','cancelled')",[$r['id']]);continue;}if($r['media_status']!=='done')continue;
  try{if(!$r['project_id']){$transfer=suite_transfer((int)$r['user_id'],(int)$r['media_id']);$pid=(int)substr($transfer['url'],strrpos($transfer['url'],'/')+1);sql('UPDATE workflow_runs SET project_id=? WHERE id=? AND project_id IS NULL',[$pid,$r['id']]);}
   run_process([cfg('php')?:PHP_BINARY,ROOT.'/modules/brand/bin/workflow.php',(string)$r['id']],90);
   sql("UPDATE workflow_runs SET available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 SECOND) WHERE id=? AND status IN ('captions','exporting')",[$r['id']]);
  }catch(Throwable $e){workflow_failure($r,$e);}
 }
}
function workflow_save(int $uid,array $d):array{
 $name=trim((string)($d['name']??''));if(!$name||mb_strlen($name)>150)fail('Name your workflow (up to 150 characters).');$brand=suite_profile($uid);$template=(int)($d['project_id']??0);$layers=[];$settings=[];
 if($template){$p=sql('SELECT layers,settings FROM brand_projects WHERE id=? AND user_id=?',[$template,$brand])->fetch();if(!$p)fail('Choose your own branding project.',404);$layers=json_decode($p['layers'],true);$settings=json_decode($p['settings']??'{}',true)?:[];foreach(['trim_start','trim_end','intro_id','outro_id']as $k)$settings[$k]=0;$settings['captions']=[];}
 $formats=array_values(array_unique($d['formats']??['source']));if(!$formats||array_diff($formats,['source','landscape','portrait','square']))fail('Choose supported export formats.');
 if(!empty($d['captions'])&&!is_file(ROOT.'/modules/brand/tools/whisper-tiny/model.bin'))fail('The local caption model must be installed before enabling automatic captions.');
 $definition=['layers'=>$layers,'settings'=>$settings,'captions'=>(bool)($d['captions']??false),'formats'=>$formats,'audio_denoise'=>(bool)($d['audio_denoise']??false),'audio_normalize'=>(bool)($d['audio_normalize']??true)];
 sql('INSERT INTO workflows(user_id,name,definition) VALUES(?,?,?)',[$uid,$name,json_encode($definition)]);$id=(int)db()->lastInsertId();if(!empty($d['default']))sql('UPDATE users SET workflow_id=? WHERE id=?',[$id,$uid]);return ['id'=>$id];
}
