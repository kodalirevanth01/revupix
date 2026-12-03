<?php
declare(strict_types=1);

// A completed automatic pass at this revision is final even for unmarked footage.
const AUTO_FINISH_REVISION = 1;

function auto_finish_eligible(array $media): bool {
    if (!$media['kind'] || $media['expired_at']) return false;
    if (in_array($media['status'], ['ready', 'failed', 'canceled'], true)) return true;
    if ($media['status'] !== 'done') return false;
    if (!is_file(media_path($media,'output'))) return true;
    $automatic = json_decode($media['automation_json'] ?? 'null', true);
    if (empty($automatic['automatic'])) return true;
    if ((int)($automatic['finish_revision'] ?? 0) >= AUTO_FINISH_REVISION) return false;
    $quality = json_decode($media['quality_json'] ?? 'null', true);
    return ($automatic['watermark'] ?? '') !== 'detected' || ($quality['status'] ?? '') !== 'clear';
}

function public_batch_media(array $media): array {
    $media['auto_finish_eligible'] = auto_finish_eligible($media);
    return public_media($media);
}

// Call with the user, batch and media locked in the caller's transaction.
function insert_render_job(int $uid, array $batch, array $media, bool $automatic, ?string $requestIpHash=null): void {
    if (!$automatic) {
        effective_areas($media + ['batch_mask'=>$batch['mask_json'], 'batch_areas'=>$batch['areas_json']]);
    }
    reserve_video($media, $uid, $requestIpHash);
    $payload = ['automatic'=>$automatic];
    // Keep the previous downloadable result and its settings until the new one passes verification.
    if ($media['status'] === 'done' && is_file(media_path($media,'output'))) {
        $fields = ['areas_json','options_json','detection_json','health_json','quality_json',
            'automation_json','processing_json','completed_at','clean_thumb_at','output_bytes'];
        $payload['previous_result'] = array_intersect_key($media, array_flip($fields));
    }
    sql("INSERT INTO jobs(user_id,media_id,type,payload_json,priority,max_attempts)
        VALUES(?,?,'render',?,?,?)", [$uid, $media['id'], json_encode($payload, JSON_THROW_ON_ERROR),
            $batch['priority'], max(1,min(5,(int)setting('job_retry_limit',2)))]);
    sql("UPDATE media SET status='queued',progress=0,cancel_requested=0,error=NULL,processing_json=NULL WHERE id=?", [$media['id']]);
}

function batch_autofinish(int $uid, int $batchId): array {
    $result = ['queued'=>0, 'already_active'=>0, 'already_done'=>0, 'waiting'=>0, 'blocked'=>[], 'skipped'=>0];
    db()->beginTransaction();
    try {
        sql('SELECT id FROM users WHERE id=? FOR UPDATE', [$uid]);
        $batch = sql('SELECT * FROM batches WHERE id=? AND user_id=? FOR UPDATE', [$batchId,$uid])->fetch();
        if (!$batch) fail('Batch not found.',404);
        $rows = sql('SELECT * FROM media WHERE batch_id=? ORDER BY id FOR UPDATE', [$batchId])->fetchAll();
        $active = sql("SELECT DISTINCT j.media_id FROM jobs j JOIN media m ON m.id=j.media_id
            WHERE m.batch_id=? AND j.user_id=? AND j.type='render' AND j.status IN ('queued','running')",
            [$batchId,$uid])->fetchAll(PDO::FETCH_COLUMN);
        $active = array_fill_keys($active,true);
        foreach ($rows as $media) {
            $id = (int)$media['id'];
            if ($media['expired_at'] || !$media['kind'] || in_array($media['status'],['uploading','expired'],true)) {
                $result['skipped']++;
                continue;
            }
            if (isset($active[$id]) || in_array($media['status'],['queued','processing'],true)) {
                $result['already_active']++;
                continue;
            }
            if (!auto_finish_eligible($media)) {
                $result[$media['status']==='done'?'already_done':'skipped']++;
                continue;
            }
            if (!is_file(media_path($media,'source'))) {
                $result['blocked'][] = ['id'=>$id,'reason'=>'The uploaded source is missing. Upload this file again.'];
                continue;
            }
            sql('SAVEPOINT finish_source');
            try {
                insert_render_job($uid,$batch,$media,true);
                clear_auto_wait($id);
                $result['queued']++;
            } catch (AppError $error) {
                // A blocked file must release its own tentative credit/IP counters only.
                sql('ROLLBACK TO SAVEPOINT finish_source');
                if (defer_auto_quota($uid,$id,$error)) $result['waiting']++;
                else $result['blocked'][] = ['id'=>$id,'reason'=>$error->getMessage()];
            }
            sql('RELEASE SAVEPOINT finish_source');
        }
        if ($result['queued']) sql('UPDATE batches SET run_version=run_version+1 WHERE id=?',[$batchId]);
        db()->commit();
    } catch (Throwable $error) {
        if (db()->inTransaction()) db()->rollBack();
        throw $error;
    }
    if ($result['queued']) audit('batch.autofinish',['batch'=>$batchId,'queued'=>$result['queued'],'waiting'=>$result['waiting']],$uid);
    return $result;
}

function saved_result_files(array $media, int $jobId): array {
    $base = ROOT.'/storage/tmp/'.$media['token'].'.candidate.previous-'.$jobId;
    return [
        media_path($media,'output') => $base.($media['kind']==='video'?'.mp4':'.png'),
        media_path($media,'clean_thumb') => $base.'.jpg',
    ];
}

function protect_saved_result(array $media, array $job): void {
    foreach (saved_result_files($media,(int)$job['id']) as $current=>$saved) {
        if (is_file($current) && !is_file($saved) && !rename($current,$saved)) {
            throw new RuntimeException('Could not protect the existing result. Try again later.');
        }
    }
}

function discard_saved_result(array $media, array $job): void {
    foreach (saved_result_files($media,(int)$job['id']) as $path) {
        if (is_file($path)) @unlink($path);
    }
}

function restore_saved_result(array $job, ?string $notice=null): bool {
    $previous = json_decode($job['payload_json'] ?? '{}',true)['previous_result'] ?? null;
    if (!$previous || !$job['media_id']) return false;
    $media = load_media((int)$job['media_id']);
    foreach (saved_result_files($media,(int)$job['id']) as $current=>$saved) {
        if (is_file($saved) && !rename($saved,$current)) {
            throw new RuntimeException('The previous result is preserved but its file is busy. Retry after closing the download.');
        }
    }
    sql("UPDATE media SET status='done',progress=100,cancel_requested=0,error=?,areas_json=?,options_json=?,
        detection_json=?,health_json=?,quality_json=?,automation_json=?,processing_json=?,completed_at=?,
        clean_thumb_at=?,output_bytes=? WHERE id=?",[$notice,$previous['areas_json'],$previous['options_json'],
        $previous['detection_json'],$previous['health_json'],$previous['quality_json'],$previous['automation_json'],
        $previous['processing_json'],$previous['completed_at'],$previous['clean_thumb_at'],$previous['output_bytes'],$media['id']]);
    return true;
}
