<?php
declare(strict_types=1);

// A blank override inherits the product setting. Zero is a valid daily allowance.
function account_limit_input(array $values, string $key, ?int $previous, int $min, int $max): ?int {
    if (!array_key_exists($key, $values)) return $previous;
    if ($values[$key] === null || $values[$key] === '') return null;
    $value = filter_var($values[$key], FILTER_VALIDATE_INT);
    if (is_bool($values[$key]) || $value === false || $value < $min || $value > $max) {
        fail("Enter a whole number between $min and $max.");
    }
    return $value;
}

function save_account_limits(array $row, array $values): void {
    $id = (int)$row['id'];
    $daily = !empty($values['unlimited_daily']) ? -1 :
        account_limit_input($values, 'video_limit', $row['video_limit'] === null ? null : (int)$row['video_limit'], 0, 2147483647);
    $saved = account_limit_input($values, 'retained_videos_override', $row['retained_videos_override'], 0, 2147483647);
    $previousGB = $row['storage_limit'] === null ? null : (int)($row['storage_limit'] / 1073741824);
    $gb = account_limit_input($values, 'storage_gb', $previousGB, 1, 1000000);
    $storage = array_key_exists('storage_gb', $values) ? ($gb === null ? null : $gb * 1073741824) : $row['storage_limit'];
    $ignoreIP = (int)($values['free_ip_exempt'] ?? $row['free_ip_exempt']);
    $active = (int)($values['active'] ?? $row['active']);
    $verified = $values['verified'] ?? (bool)$row['email_verified_at'];
    sql('UPDATE users SET video_limit=?,retained_videos_override=?,free_ip_exempt=?,storage_limit=?,
        email_verified_at=?,active=?,session_version=session_version+? WHERE id=?',
        [$daily,$saved,$ignoreIP ? 1 : 0,$storage,$verified ? ($row['email_verified_at'] ?: gmdate('Y-m-d H:i:s')) : null,
         $active ? 1 : 0,(int)$row['active'] !== $active ? 1 : 0,$id]);
    // Prompt the normal scheduler to re-evaluate an existing batch after a grant.
    if ($daily !== ($row['video_limit'] === null ? null : (int)$row['video_limit']) || $ignoreIP !== (int)$row['free_ip_exempt']) {
        sql("UPDATE media m JOIN batches b ON b.id=m.batch_id SET m.processing_json=JSON_SET(m.processing_json,'$.next_check',0)
            WHERE b.user_id=? AND JSON_UNQUOTE(JSON_EXTRACT(m.processing_json,'$.stage'))='waiting_allowance'", [$id]);
    }
    if ($active && $row['role'] !== 'admin') {
        $plan = account_plan($id);
        if (!$plan['paid']) {
            $oldDaily = (int)($row['video_limit'] ?? setting('free_videos', 10));
            notify_account_limit_reduction($id, 'daily', $oldDaily === -1 ? null : $oldDaily, $plan['limit']);
            $defaultKeep = (int)setting('retained_videos', 10);
            $oldKeep = (int)($row['retained_videos_override'] ?? $defaultKeep);
            $newKeep = $saved ?? $defaultKeep;
            notify_account_limit_reduction($id, 'saved', $oldKeep ?: null, $newKeep ?: null);
        }
    }
    audit('admin.user_updated',['user'=>$id,'daily_free'=>$daily,'saved_free'=>$saved,'free_ip_exempt'=>(bool)$ignoreIP]);
}
