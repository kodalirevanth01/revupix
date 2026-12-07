<?php
declare(strict_types=1);
/** Automatic cleanup already runs this detector; manual and preview paths must
 * enforce the same baseline. Existing advanced options are retained. */
function r02_cleanup_video_care(array $m,array $o,?callable $tick,array $payload): array {
    if(($m['kind']??'')!=='video')return $o;
    $o['repair_playback']=true;$o['repair_audio']=true;
    $health=json_decode($m['health_json']??'null',true);
    // Automatic jobs just scanned the source and passed their detected flag in options.
    if(empty($payload['automatic'])){
        if(!is_array($health)||!array_key_exists('brightness_flicker',$health)){
            try{$health=inspect_video($m,$tick);}catch(Throwable $e){if($e instanceof AppError&&$e->getCode()===499)throw $e;$health=['incomplete'=>true,'findings'=>['Detailed health scan unavailable; baseline timing repair will still run.']];}
            sql('UPDATE media SET health_json=? WHERE id=?',[json_encode($health,JSON_THROW_ON_ERROR),$m['id']]);
        }
        $o['reduce_flicker']=!empty($o['reduce_flicker'])||!empty($health['brightness_flicker']);
    }
    return $o;
}
