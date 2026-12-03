<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
/** Only fixed tool names reach users; executable paths and process output stay in the private log. */
function media_process_label(mixed $executable): string {
    $name=is_string($executable)?strtolower(basename(str_replace('\\','/',$executable))):'';
    return match(true) {
        (bool)preg_match('/^ffprobe(?:\.exe)?$/D',$name)=>'FFprobe',
        (bool)preg_match('/^ffmpeg(?:\.exe)?$/D',$name)=>'FFmpeg',
        (bool)preg_match('/^python(?:[0-9.]+)?(?:\.exe)?$/D',$name)=>'Python',
        (bool)preg_match('/^php(?:[0-9.]+)?(?:\.exe)?$/D',$name)=>'PHP',
        default=>'The media executable',
    };
}
/** Validate the effective configured path; never substitute another executable here. */
function media_process_preflight(array $args): string {
    $binary=$args[0]??null;$label=media_process_label($binary);
    $absolute=is_string($binary)&&(str_starts_with($binary,'/')
        ||(PHP_OS_FAMILY==='Windows'&&(preg_match('~^[a-zA-Z]:[\\\\/]~',$binary)||str_starts_with($binary,'\\\\'))));
    foreach(['proc_open','proc_get_status','proc_terminate','proc_close'] as $function) {
        if(!function_exists($function)) {
            error_log('Media process unavailable: PHP function '.$function.' is disabled or missing.');
            fail('Media processing is unavailable in this server\'s PHP runtime. Ask the product owner or hosting provider to enable process execution.',503);
        }
    }
    if(!$absolute||!is_string($binary)||$binary===''||str_contains($binary,"\0")||!is_file($binary)
        ||(PHP_OS_FAMILY!=='Windows'&&(!function_exists('is_executable')||!is_executable($binary)))) {
        error_log('Media executable unavailable: '.(is_string($binary)?json_encode($binary):get_debug_type($binary)));
        fail($label.' is unavailable on this server. Ask the product owner to check the installed executable in Owner workspace > Processing setup.',503);
    }
    $temporary=ROOT.'/storage/tmp';
    if(!is_dir($temporary)||!is_writable($temporary)) {
        error_log('Media temporary storage is unavailable: '.$temporary);
        fail('The server cannot write media temporary files. Ask the product owner to check storage permissions and free disk space.',503);
    }
    return $label;
}
/** Execute argument arrays directly; user filenames never enter a shell. */
function run_process(array $args, int $timeout = 120, ?callable $tick = null): string {
    $label=media_process_preflight($args);
    $key = bin2hex(random_bytes(12)); $out = ROOT . '/storage/tmp/'.$key.'.out'; $err = ROOT.'/storage/tmp/'.$key.'.err';
    $proc=null;$outStream=null;$errStream=null;$start=microtime(true);$exit=-1;
    try {
        $outStream=@fopen($out,'x+b');$errStream=@fopen($err,'x+b');
        if(!is_resource($outStream)||!is_resource($errStream)) {
            error_log('Media temporary file creation failed in '.ROOT.'/storage/tmp');
            fail('The server could not create media temporary files. Ask the product owner to check storage permissions and free disk space.',503);
        }
        try {
            $proc=proc_open($args,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>$outStream,2=>$errStream],$pipes,ROOT,null,['bypass_shell'=>true]);
        } catch(Throwable $launchError) {
            error_log('Media process launch failed for '.json_encode($args[0]).': '.$launchError);
            fail($label.' could not start on this server. Ask the product owner to check processing setup and the hosting process permissions.',503);
        }
        if(!is_resource($proc)) {
            error_log('Media process did not start: '.json_encode($args[0]));
            fail($label.' could not start on this server. Ask the product owner to check processing setup and the hosting process permissions.',503);
        }
        while (true) {
            $state=proc_get_status($proc);
            if (!$state['running']) { $exit=$state['exitcode']; break; }
            if (microtime(true)-$start>$timeout) fail('Media processing timed out. Retry the file or ask the product owner to check server capacity.',504);
            if ($tick) $tick();
            usleep(200000);
        }
        if ($exit!==0) {
            $detail = is_file($err) ? (string)@file_get_contents($err) : '';
            error_log('Media engine '.json_encode($args[0]).' exited '.$exit.': '.substr($detail,-6000));
            if(in_array($exit,[126,127],true))fail($label.' could not execute on this server. Ask the product owner to check the executable, its required libraries and hosting permissions.',503);
            if(preg_match('/resource temporarily unavailable|resource busy|sharing violation|cannot allocate memory|out of memory|allocation failed/i',$detail))throw new AppError('Temporary processing resource shortage. The job can be retried.',503);
            fail($label.' could not process this file. Confirm that the original file plays correctly, or report the problem from the studio so the server log can be checked.',422);
        }
        $output=is_file($out)?@file_get_contents($out):false;
        if(!is_string($output))fail('The server could not read the media inspection result. Ask the product owner to check temporary storage permissions.',503);
        return $output;
    } finally {
        if(is_resource($proc)) {
            try{$state=proc_get_status($proc);if($state['running'])proc_terminate($proc);proc_close($proc);}
            catch(Throwable $closeError){error_log('Media process cleanup failed: '.$closeError->getMessage());}
        }
        if(is_resource($outStream))fclose($outStream);if(is_resource($errStream))fclose($errStream);
        @unlink($out); @unlink($err);
    }
}
function probe_media(string $path): array {
    if(!class_exists('finfo'))fail('Media inspection is unavailable on this server. Ask the product owner to enable the PHP fileinfo extension.',503);
    if(!is_file($path)||!is_readable($path))fail('The uploaded file cannot be read. Ask the product owner to check media storage permissions.',503);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
    if(!is_string($mime))fail('The uploaded file could not be inspected. Ask the product owner to check media storage permissions.',503);
    $image=in_array($mime,['image/png','image/jpeg','image/webp'],true);
    if (!$image && !in_array($mime,['video/mp4','video/quicktime','video/webm','video/x-matroska','video/x-msvideo','application/octet-stream'],true)) fail('Use PNG, JPEG, WebP, MP4, MOV, WebM, MKV or AVI.');
    $probe=json_decode(run_process([cfg('ffprobe'),'-v','error','-show_streams','-show_format','-of','json',$path],40),true);
    if(!is_array($probe))fail('FFprobe returned an invalid inspection result. Ask the product owner to check the installed FFprobe executable in Owner workspace > Processing setup.',503);
    $v=null; foreach ($probe['streams']??[] as $s) if (($s['codec_type']??'')==='video' && empty($s['disposition']['attached_pic'])) { $v=$s; break; }
    if (!$v) fail('No readable image or video stream was found.');
    if (!$image && !preg_match('/(?:mov|mp4|matroska|webm|avi)/',$probe['format']['format_name']??'')) fail('Unsupported video container.');
    $w=(int)$v['width'];$h=(int)$v['height'];
    $rot=(int)($v['tags']['rotate']??0);
    foreach ($v['side_data_list']??[] as $side) if (isset($side['rotation'])) $rot=(int)$side['rotation'];
    if (abs($rot)%180===90) [$w,$h]=[$h,$w];
    // Images are normalized through FFmpeg first, including EXIF orientation.
    if ($w<16 || $h<16 || $w*$h>cfg('max_pixels')) fail('Media must be at least 16 × 16 and no larger than 50 megapixels.');
    $duration=$image?0:(float)($probe['format']['duration']??0);
    if (!$image && ($duration<=0 || $duration>cfg('max_duration'))) fail('Video duration must be between zero and six hours.');
    if ($image && (int)($v['nb_frames']??1)>1) fail('Animated images are not supported; upload a video instead.');
    return ['kind'=>$image?'image':'video','mime'=>$mime,'width'=>$w,'height'=>$h,'duration'=>$duration];
}
function thumbnail(array $m,?string $source=null,?string $target=null): void {
    run_process([cfg('ffmpeg'),'-hide_banner','-loglevel','error','-nostdin','-y','-protocol_whitelist','file,pipe','-i',$source??media_path($m,'source'),'-frames:v','1','-vf',"scale=720:720:force_original_aspect_ratio=decrease,setsar=1",'-update','1',$target??media_path($m,'thumb')],60);
}
function pixel_mask(array $mask, int $w, int $h): array {
    $x=max(1,min($w-4,(int)floor($mask['x']*$w))); $y=max(1,min($h-4,(int)floor($mask['y']*$h)));
    $rw=max(2,min($w-$x-2,(int)ceil($mask['w']*$w))); $rh=max(2,min($h-$y-2,(int)ceil($mask['h']*$h)));
    return [$x,$y,$rw,$rh];
}
function process_media(array $m, ?callable $tick = null): void {
    $mask=valid_mask(json_decode($m['mask_json']?:$m['batch_mask'],true));
    [$x,$y,$w,$h]=pixel_mask($mask,(int)$m['width'],(int)$m['height']);
    $source=media_path($m,'source');$out=media_path($m,'output');
    if ($m['kind']==='image') {
        $normalized=ROOT.'/storage/tmp/'.$m['token'].'.png';
        try {
            run_process([cfg('ffmpeg'),'-hide_banner','-loglevel','error','-y','-i',$source,'-frames:v','1','-update','1',$normalized],120,$tick);
            run_process([cfg('python'),ROOT.'/bin/media_tools.py','inpaint',$normalized,$out,json_encode($mask)],300,$tick);
        } finally { @unlink($normalized); }
    } else {
        $progress=ROOT.'/storage/tmp/'.$m['token'].'.progress';
        $poll=function()use($tick,$progress){if($tick)$tick($progress);};
        try {
            run_process([cfg('ffmpeg'),'-hide_banner','-loglevel','error','-nostdin','-y','-i',$source,
                '-map','0:v:0','-map','0:a:0?','-vf',"delogo=x=$x:y=$y:w=$w:h=$h,pad=ceil(iw/2)*2:ceil(ih/2)*2,setsar=1",
                '-c:v','libx264','-preset','medium','-crf','18','-pix_fmt','yuv420p','-threads','4',
                '-c:a','aac','-b:a','192k','-movflags','+faststart','-progress',$progress,$out],43200,$poll);
        } finally { @unlink($progress); }
    }
    clearstatcache(true,$out); if (!is_file($out)||filesize($out)<1) throw new RuntimeException('The engine did not produce an output file.');
}
