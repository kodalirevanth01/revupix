<?php
declare(strict_types=1);
function premium_team_schema(): void {
    static $checked=false;
    if ($checked) return;
    if ((int)platform_setting('workspace_schema_version',0)<1) fail('An administrator must apply the workspace database update from the main studio.',409);
    $checked=true;
}
function premium_team(int $id,int $uid,array $roles=['manager','editor','reviewer']):array {
    premium_team_schema();
    $team=one('SELECT t.*,m.role FROM teams t JOIN team_members m ON m.team_id=t.id WHERE t.id=? AND m.user_id=? AND t.archived_at IS NULL',[$id,$uid])??fail('Team not found or archived.',404);
    if(!empty($team['org_id'])&&!platform_query('SELECT u.id FROM users u JOIN suite_accounts s ON s.user_id=u.id WHERE s.brand_user_id=? AND u.org_id=? AND u.active=1',[$uid,$team['org_id']])->fetch())fail('Your organization membership no longer allows this team.',403);
    if(!in_array($team['role'],$roles,true))fail('Your team role does not allow this action.',403);
    return $team;
}
function premium_publication(int $id,int $uid,array $roles=['manager','editor','reviewer']):array {
    premium_team_schema();
    $p=one('SELECT * FROM team_publications WHERE id=? AND revoked_at IS NULL',[$id])??fail('Publication not found.',404);
    $team=premium_team((int)$p['team_id'],$uid,$roles);
    if(!empty($team['org_id'])&&!platform_query('SELECT u.id FROM users u JOIN suite_accounts s ON s.user_id=u.id JOIN brand_team_members m ON m.user_id=s.brand_user_id WHERE s.brand_user_id=? AND u.org_id=? AND u.active=1 AND m.team_id=?',[$p['publisher_id'],$team['org_id'],$team['id']])->fetch())fail('This publication is no longer shared by an active organization member.',404);
    $p['definition']=json_decode($p['definition'],true);$p['role']=$team['role'];return $p;
}
function premium_publish(array $b,int $uid):int {
    $team=premium_team((int)($b['team_id']??0),$uid,['manager','editor']);$kind=$b['kind']??'project';$id=(int)($b['source_id']??0);
    if($kind==='project'){$src=own('projects',$id,$uid);$d=['name'=>$src['name'],'asset_id'=>(int)$src['asset_id'],'layers'=>json_decode($src['layers'],true),'settings'=>json_decode($src['settings']??'{}',true)??[]];$ids=array_merge([$d['asset_id']],array_column($d['layers'],'asset_id'),[$d['settings']['intro_id']??0,$d['settings']['outro_id']??0]);}
    elseif($kind==='batch'){$src=batch_own('batch_workspaces',$id,$uid);$d=['name'=>$src['name'],'definition'=>json_decode($src['definition'],true)];$def=batch_definition($d['definition'],$uid);$ids=$def['asset_ids'];foreach($def['layouts'] as $ls)$ids=array_merge($ids,array_column($ls,'asset_id'));foreach($def['advanced']['clips'] as $clips)$ids=array_merge($ids,array_values($clips));}
    elseif($kind==='brand'){$src=one('SELECT * FROM brand_kits WHERE id=? AND user_id=?',[$id,$uid])??fail('Brand kit not found.',404);$d=['name'=>$src['name'],'definition'=>json_decode($src['definition'],true)];$def=$d['definition'];$ids=array_merge($def['logo_ids']??[],array_column($def['layers']??[],'asset_id'),[$def['intro_id']??0,$def['outro_id']??0]);}
    else fail('Choose a project, batch or brand kit.');
    $ids=array_values(array_unique(array_filter(array_map('intval',$ids))));foreach($ids as $aid)own('assets',$aid,$uid);$d['asset_ids']=$ids;
    $folder=clean_name($b['folder']??'General',100);$locked=$team['role']==='manager'&&!empty($b['locked'])?1:0;
    if(!empty($b['id'])){$old=premium_publication((int)$b['id'],$uid,['manager','editor']);if((int)$old['team_id']!==(int)$team['id'])fail('Publication belongs to another team.');if($old['locked']&&$team['role']!=='manager')fail('This brand publication is locked by a manager.',403);$s=query('UPDATE team_publications SET publisher_id=?,folder=?,name=?,kind=?,definition=?,version=version+1,locked=? WHERE id=? AND version=?',[$uid,$folder,$src['name'],$kind,json_encode($d),$team['role']==='manager'?$locked:$old['locked'],$old['id'],(int)($b['version']??0)]);if(!$s->rowCount())fail('A teammate published a newer version. Refresh before publishing.',409);return (int)$old['id'];}
    query('INSERT INTO team_publications(team_id,publisher_id,folder,name,kind,definition,locked) VALUES(?,?,?,?,?,?,?)',[$team['id'],$uid,$folder,$src['name'],$kind,json_encode($d),$locked]);return (int)db()->lastInsertId();
}
function premium_checkout(int $id,int $uid):array {
    $p=premium_publication($id,$uid,['manager','editor']);$d=$p['definition'];$map=[];$created=[];$total=0;
    foreach($d['asset_ids'] as $aid){$a=own('assets',(int)$aid,(int)$p['publisher_id']);$total+=(int)$a['bytes'];}premium_quota($uid,$total);
    db()->beginTransaction();try{foreach($d['asset_ids'] as $aid){$a=own('assets',(int)$aid,(int)$p['publisher_id']);$path='uploads/'.bin2hex(random_bytes(20)).'.'.pathinfo($a['path'],PATHINFO_EXTENSION);if(!copy(storage($a['path']),storage($path)))throw new RuntimeException('Could not copy shared media.');$created[]=$path;$copy=register_asset($path,$a['name'],$a['kind'],$uid,$a['mime']);$created=array_merge($created,array_filter([$copy['thumb'],$copy['render_path'],json_decode($copy['metadata'],true)['animated_path']??null]));$map[(int)$aid]=(int)$copy['id'];$meta=json_decode($copy['metadata'],true);$old=json_decode($a['metadata'],true);if(isset($old['generator']))$meta['generator']=$old['generator'];query('UPDATE assets SET metadata=? WHERE id=?',[json_encode($meta),$copy['id']]);}
        $remapLayers=function(array $layers)use($map){foreach($layers as &$l)$l['asset_id']=$map[(int)$l['asset_id']];return $layers;};$remapClips=function(array $s)use($map){foreach(['intro_id','outro_id'] as $key)if(!empty($s[$key]))$s[$key]=$map[(int)$s[$key]];return $s;};
        if($p['kind']==='project'){$settings=$remapClips($d['settings']);if(str_starts_with($settings['font']??'','Custom '))$settings['font']='Segoe UI';query('INSERT INTO projects(user_id,asset_id,name,layers,settings) VALUES(?,?,?,?,?)',[$uid,$map[$d['asset_id']],mb_substr($p['name'],0,130).' (team copy)',json_encode($remapLayers($d['layers'])),json_encode($settings)]);}
        elseif($p['kind']==='batch'){$def=$d['definition'];$oldIds=$def['asset_ids'];$def['asset_ids']=array_map(fn($n)=>$map[$n],$oldIds);foreach($def['layouts'] as &$layers)$layers=$remapLayers($layers);unset($layers);foreach($def['advanced']['clips']??[] as $f=>$clips)$def['advanced']['clips'][$f]=$remapClips($clips);$captions=[];foreach($def['advanced']['captions']??[] as $aid=>$srt)$captions[$map[(int)$aid]]=$srt;$def['advanced']['captions']=$captions;query('INSERT INTO batch_workspaces(user_id,name,definition) VALUES(?,?,?)',[$uid,mb_substr($p['name'],0,130).' (team copy)',json_encode(batch_definition($def,$uid))]);}
        else{$def=$remapClips($d['definition']);if(str_starts_with($def['font']??'','Custom '))$def['font']='Segoe UI';$def['layers']=$remapLayers($def['layers']??[]);$def['logo_ids']=array_map(fn($n)=>$map[$n],$def['logo_ids']);query('INSERT INTO brand_kits(user_id,name,definition) VALUES(?,?,?)',[$uid,mb_substr($p['name'],0,80).' (team copy)',json_encode($def)]);}
        $newId=(int)db()->lastInsertId();db()->commit();return ['id'=>$newId,'kind'=>$p['kind'],'publication_id'=>$p['id'],'version'=>$p['version']];
    }catch(Throwable $e){db()->rollBack();foreach(array_unique($created) as $path)@unlink(storage($path));throw $e;}
}
