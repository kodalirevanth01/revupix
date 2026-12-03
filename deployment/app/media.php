<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
/** Execute argument arrays directly; user filenames never enter a shell. */
function run_process(array $args, int $timeout = 120, ?callable $tick = null): string {
    $key = bin2hex(random_bytes(12)); $out = ROOT . '/storage/tmp/'.$key.'.out'; $err = ROOT.'/storage/tmp/'.$key.'.err';
    $proc = proc_open($args,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',$out,'wb'],2=>['file',$err,'wb']],$pipes,ROOT,null,['bypass_shell'=>true]);
    if (!is_resource($proc)) throw new RuntimeException('Could not start the media engine.');
    $start=microtime(true); $exit=-1;
    try {
        while (true) {
            $state=proc_get_status($proc);
            if (!$state['running']) { $exit=$state['exitcode']; break; }
            if (microtime(true)-$start>$timeout) throw new RuntimeException('Processing timed out.');
            if ($tick) $tick();
            usleep(200000);
        }
        if ($exit!==0) {
            $detail = is_file($err) ? file_get_contents($err) : '';
            error_log('Media engine: '.substr($detail,-6000));
            if(preg_match('/resource temporarily unavailable|resource busy|sharing violation|cannot allocate memory|out of memory|allocation failed/i',$detail))throw new AppError('Temporary processing resource shortage. The job can be retried.',503);
            throw new RuntimeException('The media engine could not process this file. Retry it or report the problem from the studio.');
        }
        return is_file($out)?file_get_contents($out):'';
    } finally {
        $state=proc_get_status($proc); if ($state['running']) proc_terminate($proc);
        proc_close($proc); @unlink($out); @unlink($err);
    }
}
function probe_media(string $path): array {
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
    $image=in_array($mime,['image/png','image/jpeg','image/webp'],true);
    if (!$image && !in_array($mime,['video/mp4','video/quicktime','video/webm','video/x-matroska','video/x-msvideo','application/octet-stream'],true)) fail('Use PNG, JPEG, WebP, MP4, MOV, WebM, MKV or AVI.');
    $probe=json_decode(run_process([cfg('ffprobe'),'-v','error','-show_streams','-show_format','-of','json',$path],40),true);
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
function thumbnail(array $m): void {
    run_process([cfg('ffmpeg'),'-hide_banner','-loglevel','error','-y','-i',media_path($m,'source'),'-frames:v','1','-vf',"scale=720:720:force_original_aspect_ratio=decrease,setsar=1",'-update','1',media_path($m,'thumb')],60);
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
