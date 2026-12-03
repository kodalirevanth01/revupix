<?php
declare(strict_types=1);
function export_options(mixed $input,?array $source=null): array {
    if($input===null)$input=[];
    if(!is_array($input))fail('Invalid export settings.');
    $profile=$input['profile']??'high';$audio=$input['audio']??'preserve';
    if(!in_array($profile,['compact','high','maximum'],true))fail('Choose a valid quality profile.');
    if(!in_array($audio,['preserve','encode','mute'],true))fail('Choose a valid audio mode.');
    $preview=(bool)($input['preview']??false);$start=$input['preview_start']??0;
    if(!is_numeric($start)||!is_finite((float)$start)||(float)$start<0)fail('Invalid preview start time.');
    if($preview&&$source&&($source['kind']!=='video'||(float)$start>=(float)$source['duration']))fail('Choose a preview start within the source video.');
    $encoder=$input['encoder']??'auto';if(!in_array($encoder,['auto','cpu','nvenc','qsv','amf'],true))fail('Invalid encoder.');
    return ['encoder'=>$encoder,'profile'=>$profile,'audio'=>$audio,'preview'=>$preview,'preview_start'=>$preview?round((float)$start,3):0,'preview_duration'=>$preview?min(5,max(.04,(float)($source['duration']??86400)-(float)$start)):0];
}
function job_duration(array $job,array $source): float {
    $o=json_decode($job['options']??'null',true)?:[];
    if(!empty($o['preview']))return (float)($o['preview_duration']??5);
    $s=$o['edit']??[];$duration=(float)(($s['trim_end']??0)?:$source['duration'])-(float)($s['trim_start']??0);
    foreach(['intro_id','outro_id'] as $k)if(!empty($s[$k]))$duration+=(float)own('assets',(int)$s[$k],(int)$job['user_id'])['duration'];return $duration;
}
