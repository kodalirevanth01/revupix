<?php
declare(strict_types=1);
/** The shared health detector scans the first 30 seconds, without altering originals.
 * Encoding still performs baseline timing repair if advisory scanning is unavailable. */
function r02_brand_care_scan(array $asset,callable $heartbeat): array {
    if(($asset['kind']??'')!=='video')return ['scan_completed'=>false,'brightness_flicker'=>false,'reason'=>'not_video'];
    $path=storage($asset['path']);$report=storage('tmp/r02-health-'.bin2hex(random_bytes(12)).'.json');
    try{
        [$exit]=run_process([cfg('python'),dirname(ROOT,2).'/bin/video_health.py',cfg('ffmpeg'),cfg('ffprobe'),$path,$report],600,$heartbeat);
        if($exit!==0||!is_file($report))return ['scan_completed'=>false,'brightness_flicker'=>false,'reason'=>'scan_unavailable'];
        $r=json_decode(file_get_contents($report),true,512,JSON_THROW_ON_ERROR);
        return ['scan_completed'=>true,'brightness_flicker'=>!empty($r['brightness_flicker']),'scan_seconds'=>(float)($r['scan_seconds']??0),'decode_warnings'=>(int)($r['decode_warnings']??0),'uneven_intervals'=>(int)($r['uneven_intervals']??0)];
    }catch(Throwable $e){if($e instanceof AppError&&$e->getCode()===499)throw $e;error_log('Brand video-care advisory scan unavailable.');return ['scan_completed'=>false,'brightness_flicker'=>false,'reason'=>'scan_unavailable'];}
    finally{@unlink($report);}
}
function r02_brand_job_care(array $job,array $source,callable $heartbeat): array {
    if(($source['kind']??'')!=='video')return [];
    $result=[(int)$source['id']=>r02_brand_care_scan($source,$heartbeat)];
    $o=json_decode($job['options']??'{}',true)?:[];
    if(empty($o['preview']))foreach(['intro_id','outro_id'] as $key){$id=(int)($o['edit'][$key]??0);if($id&&!isset($result[$id])){$a=own('assets',$id,(int)$job['user_id']);$result[$id]=r02_brand_care_scan($a,$heartbeat);}}
    return $result;
}
function r02_brand_video_input_flags(): array {return ['-fflags','+genpts+discardcorrupt','-err_detect','ignore_err'];}
function r02_brand_fps(float $fps): string {return number_format(max(1,min(120,is_finite($fps)?$fps:25)),6,'.','');}
function r02_brand_video_filter(array $job,int $assetId,float $fps): string {
    return 'fps=fps='.r02_brand_fps($fps).':start_time=0,'.(!empty($job['_r02_care'][$assetId]['brightness_flicker'])?'deflicker=size=5:mode=am,':'');
}
function r02_brand_audio_filter(bool $concat=false): string {
    return ($concat?'aresample=48000:async=1000:first_pts=0':'aresample=async=1000:first_pts=0').',alimiter=limit=0.95:level=false:latency=true';
}
