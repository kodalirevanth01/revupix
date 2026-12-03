<?php
declare(strict_types=1);
function premium_media_types():array {return ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif','video/mp4'=>'mp4','video/quicktime'=>'mov','video/webm'=>'webm','video/x-matroska'=>'mkv','video/x-msvideo'=>'avi'];}
function premium_brand_upload(int $uid):array {
    $f=$_FILES['file']??[];if(($f['error']??1)!==UPLOAD_ERR_OK||($f['size']??0)>20*1048576)fail('Choose an SVG or font file up to 20 MB.');premium_quota($uid,(int)$f['size']);$ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));if(!in_array($ext,['svg','ttf','otf'],true))fail('Choose SVG, TTF or OTF.');
    $rel='uploads/'.bin2hex(random_bytes(20)).'.'.$ext;if(!move_uploaded_file($f['tmp_name'],storage($rel)))fail('Could not store the file.');
    try{if($ext==='svg'){$dest='uploads/'.bin2hex(random_bytes(20)).'.png';try{premium_python(['action'=>'svg','source'=>storage($rel),'output'=>storage($dest)]);$a=register_asset($dest,pathinfo($f['name'],PATHINFO_FILENAME).'.png','logo',$uid,'image/png');}catch(Throwable $e){@unlink(storage($dest));error_log('SVG preparation: '.$e->getMessage());fail('SVG could not be safely rasterized. Use a self-contained SVG without scripts, linked files or external resources.');}@unlink(storage($rel));unset($a['path'],$a['render_path'],$a['thumb']);$a['metadata']=json_decode($a['metadata'],true);return ['asset'=>$a];}
        $r=premium_python(['action'=>'font','source'=>storage($rel)]);$name=clean_name($r['family'],100);query("INSERT INTO premium_items(user_id,kind,name,definition) VALUES(?,'font',?,?)",[$uid,$name,json_encode(['path'=>$rel,'family'=>$name,'bytes'=>filesize(storage($rel)),'glyphs'=>$r['glyphs']])]);return ['font_id'=>(int)db()->lastInsertId(),'family'=>$name];
    }catch(Throwable $e){@unlink(storage($rel));throw $e;}
}
function premium_fonts(int $uid):array {
    if(!$uid||setting('schema_version')!=='5')return [];$fonts=[];foreach(query("SELECT id,name,definition FROM premium_items WHERE user_id=? AND kind='font'",[$uid])->fetchAll() as $r){$d=json_decode($r['definition'],true);$fonts['Custom '.$r['id'].' - '.$r['name']]=storage($d['path']);}return $fonts;
}
function premium_font_family(string $key,int $uid):string {
    if(preg_match('/^Custom (\d+) - /',$key,$m))return premium_own((int)$m[1],$uid,'font')['definition']['family'];
    $families=cfg('font_families',PHP_OS_FAMILY==='Windows'?[]:['Segoe UI'=>'DejaVu Sans','Arial'=>'DejaVu Sans','Georgia'=>'DejaVu Serif']);return $families[$key]??$key;
}
