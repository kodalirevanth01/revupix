<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';require ROOT.'/app/media.php';
$checks=[];$check=function(string $name,bool $ok,string $detail='')use(&$checks){$checks[]=['check'=>$name,'status'=>$ok?'pass':'fail','detail'=>$detail];};
$check('PHP 8.3+ and 64-bit files',PHP_VERSION_ID>=80300&&PHP_INT_SIZE>=8,PHP_VERSION.' / '.PHP_OS_FAMILY);
foreach(['pdo_mysql','fileinfo','gd','mbstring','curl','sodium'] as $ext)$check('PHP '.$ext,extension_loaded($ext));
$process=true;foreach(['proc_open','proc_get_status','proc_terminate','proc_close'] as $name){$ok=function_exists($name);$process=$process&&$ok;$check($name.' allowed',$ok);}
foreach(['uploads','exports','tmp','logs'] as $dir)$check('Writable storage/'.$dir,is_dir(ROOT.'/storage/'.$dir)&&is_writable(ROOT.'/storage/'.$dir));
try{db()->beginTransaction();query('SELECT id FROM jobs WHERE id=0 FOR UPDATE SKIP LOCKED');db()->rollBack();$check('Database and queue locking',true);$check('Schema version 5',setting('schema_version')==='5');}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();$check('Database and queue locking',false,'Check credentials, imported schema and MySQL 8+ support.');}
if($process){foreach(['ffmpeg','ffprobe'] as $name){try{[$code]=run_process([cfg($name),'-version'],15);$check($name.' executes',$code===0);}catch(Throwable $e){$check($name.' executes',false,'Set an installed executable path and allow process execution.');}}
    try{[$code,$out]=run_process([cfg('ffmpeg'),'-hide_banner','-filters'],15);$check('FFmpeg subtitles and overlay filters',$code===0&&preg_match('/\bass\s+/', $out)&&str_contains($out,'overlay'));}catch(Throwable $e){$check('FFmpeg filter support',false);}
    try{[$code]=run_process([studio_python(),'-c','import sys; from pathlib import Path; r=Path(sys.argv[1]); sys.path[:0]=[str(r/"tools/premiumlib"),str(r/"tools/pythonlib")]; import cv2,PIL,fontTools,resvg_py,qrcode,faster_whisper; assert sys.maxsize>2**32',ROOT],45);$check('Python and local media libraries',$code===0,'Install both media requirements and premium dependencies for this OS.');}catch(Throwable $e){$check('Python and local media libraries',false);}
}
foreach(studio_builtin_fonts() as $name=>$path)$check('Font '.$name,is_file($path)&&is_readable($path),'Configure fonts and font_families for your server.');
foreach(['tiny','small','medium'] as $model)$check('Offline speech model '.$model,is_file(ROOT.'/tools/whisper-'.$model.'/model.bin'));
echo json_encode(['checks'=>$checks,'note'=>'These are CLI checks. Also verify the web PHP runtime, private-folder HTTP protection, HTTPS and permission to run a persistent worker or scheduled queue. This does not certify hosting-provider policy.'],JSON_PRETTY_PRINT)."\n";exit(count(array_filter($checks,fn($r)=>$r['status']==='fail'))?1:0);
