<?php
declare(strict_types=1);

/** Only a renewable allowance is eligible for unattended scheduling. */
final class AutoAllowanceExhausted extends AppError {
    public function __construct(string $message, public readonly string $resetAt,
        public readonly string $requestIpHash, public readonly int $allowance) {
        parent::__construct($message, 402);
    }
}

function defer_auto_quota(int $uid, int $mid, AppError $error): bool {
    if (!$error instanceof AutoAllowanceExhausted || $error->allowance <= 0) return false;
    $nextCheck = min(time() + 300, max(time() + 5, strtotime($error->resetAt.' UTC')));
    $state = ['stage' => 'waiting_allowance', 'until' => $error->resetAt,
        'next_check' => $nextCheck, 'ip_scope' => $error->requestIpHash];
    sql("UPDATE media m JOIN batches b ON b.id=m.batch_id SET m.processing_json=?,m.error=NULL
        WHERE m.id=? AND b.user_id=? AND m.status IN ('ready','failed','canceled','done') AND m.expired_at IS NULL",
        [json_encode($state, JSON_THROW_ON_ERROR), $mid, $uid]);
    return true;
}

function clear_auto_wait(int $mid): void {
    sql("UPDATE media SET processing_json=NULL WHERE id=? AND JSON_UNQUOTE(JSON_EXTRACT(processing_json,'$.stage'))='waiting_allowance'", [$mid]);
}

function cancel_auto_waits(int $uid, int $bid, array $ids): void {
    $params = [$uid,$bid];
    $subset = '';
    if ($ids) {
        $subset = ' AND m.id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
        array_push($params,...$ids);
    }
    sql("UPDATE media m JOIN batches b ON b.id=m.batch_id SET m.processing_json=NULL,
        m.status=IF(m.status='done','done','canceled'), m.error=NULL
        WHERE b.user_id=? AND b.id=? AND JSON_UNQUOTE(JSON_EXTRACT(m.processing_json,'$.stage'))='waiting_allowance'".$subset, $params);
}

/** A queued intent outlives the browser and restarts. Reuse the same request identity and quota checks as upload. */
function resume_auto_waits(): void {
    $candidates = sql("SELECT m.id,m.batch_id,b.user_id FROM media m JOIN batches b ON b.id=m.batch_id
        JOIN users u ON u.id=b.user_id WHERE u.active=1 AND m.expired_at IS NULL
        AND m.status IN ('ready','failed','canceled','done') AND JSON_UNQUOTE(JSON_EXTRACT(m.processing_json,'$.stage'))='waiting_allowance'
        AND CAST(JSON_UNQUOTE(JSON_EXTRACT(m.processing_json,'$.next_check')) AS UNSIGNED)<=UNIX_TIMESTAMP()
        ORDER BY CAST(JSON_UNQUOTE(JSON_EXTRACT(m.processing_json,'$.next_check')) AS UNSIGNED),m.id LIMIT 40")->fetchAll();
    foreach ($candidates as $row) {
        $uid=(int)$row['user_id']; $mid=(int)$row['id'];
        try { $lock=customer_lock($uid,0); } catch (AppError $busy) { continue; }
        try {
            $m=own_media($mid,$uid);
            $saved=json_decode($m['processing_json']??'null',true);
            if (($saved['stage']??'')!=='waiting_allowance' || $saved['next_check']>time()) continue;
            if (!is_file(media_path($m,'source')) || $m['expired_at']) {
                clear_auto_wait($mid);
                sql('UPDATE media SET error=? WHERE id=?',['Source unavailable. Upload the file again to process it.',$mid]);
                continue;
            }
            if (sql("SELECT id FROM jobs WHERE media_id=? AND status IN ('queued','running') LIMIT 1",[$mid])->fetchColumn()) continue;
            try {
                queue_files($uid,(int)$row['batch_id'],[$mid],true,true,$saved['ip_scope']);
            } catch (AppError $reason) {
                if (!defer_auto_quota($uid,$mid,$reason)) {
                    clear_auto_wait($mid);
                    sql('UPDATE media SET error=? WHERE id=?',[mb_substr($reason->getMessage(),0,500),$mid]);
                }
            }
        } finally { customer_unlock($lock); }
    }
}
