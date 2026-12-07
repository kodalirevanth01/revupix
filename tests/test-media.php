<?php
declare(strict_types=1);
// CLI-only isolated smoke tests. Does not load application config or connect to DB.
function fail(string $m,int $c=400):never{throw new RuntimeException($m,$c);}
function storage(string $r):string{return $GLOBALS['temp'].'/'.$r;}
function cfg(string $k,mixed $d=null):mixed{return $GLOBALS['bins'][$k]??$d;}
$GLOBALS['temp']=sys_get_temp_dir().'/revupix-r01-media-'.bin2hex(random_bytes(8));
mkdir($GLOBALS['temp']);mkdir(storage('tmp'));
$root=$argv[1]??null;if(!$root)throw new RuntimeException('Supply a patched media.php file.');
$GLOBALS['bins']=['ffmpeg'=>$argv[2]??'/usr/bin/ffmpeg','ffprobe'=>$argv[3]??'/usr/bin/ffprobe'];
require $root;
require __DIR__.'/../brand-upload.php';
$n=0;function check(bool $pass,string $m):void{if(!$pass)throw new RuntimeException('Failed: '.$m);$GLOBALS['n']++;}
try{
    [$status]=run_process([cfg('ffmpeg'),'-v','error','-f','lavfi','-i','color=c=blue:s=320x240:r=12','-t','1','-c:v','libx264','-pix_fmt','yuv420p',storage('tmp/smoke.mp4')]);check($status===0,'FFmpeg fixture');
    $p=probe(storage('tmp/smoke.mp4'));check($p['width']===320&&$p['height']===240,'FFprobe dimensions');check($p['duration']>0,'FFprobe duration');
    [$status]=run_process([cfg('ffmpeg'),'-v','error','-i',storage('tmp/smoke.mp4'),'-frames:v','1',storage('tmp/smoke.jpg')]);check($status===0&&filesize(storage('tmp/smoke.jpg'))>0,'thumbnail');
    try{run_process([storage('tmp/missing')]);throw new Exception('expected failure');}catch(RuntimeException $e){check($e->getCode()===503,'missing executable yields 503');}
    try{r01_upload_id('../secret');throw new Exception('expected failure');}catch(RuntimeException $e){check($e->getCode()===400,'invalid ID rejected');}
    check(r01_upload_id(str_repeat('a',40))===str_repeat('a',40),'valid ID');
    $asset=r01_upload_asset(['id'=>4,'path'=>'private','thumb'=>'private','render_path'=>'private','metadata'=>'{"animated_path":"private","codec":"h264"}']);check(!isset($asset['path'],$asset['thumb'],$asset['render_path'],$asset['metadata']['animated_path'])&&$asset['metadata']['codec']==='h264','private paths removed');
    echo "$n isolated PHP/media checks passed.\n";
}finally{foreach(glob(storage('tmp/*'))?:[] as $p)unlink($p);rmdir(storage('tmp'));rmdir($GLOBALS['temp']);}
