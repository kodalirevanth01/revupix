<?php
declare(strict_types=1);

function retention_grace_days(): int {
    return max(1, min(365, (int)setting('retention_grace_days', 7)));
}

function retention_access_state(int $uid, array $account): array {
    $user = sql('SELECT role,retention_paid,retention_grace_until,retained_videos_override FROM users WHERE id=?', [$uid])->fetch();
    $paid = $account['paid'] || ($account['admin_exempt'] ?? ($user['role'] === 'admin'));
    $until = $user['retention_grace_until'];
    if ($paid) {
        if (!$user['retention_paid'] || $until !== null) {
            sql('UPDATE users SET retention_paid=1,retention_grace_until=NULL WHERE id=?', [$uid]);
        }
        $until = null;
    } elseif ($user['retention_paid']) {
        sql('UPDATE users SET retention_paid=0,retention_grace_until=TIMESTAMPADD(DAY,?,UTC_TIMESTAMP()) WHERE id=? AND retention_paid=1', [retention_grace_days(),$uid]);
        $until = sql('SELECT retention_grace_until FROM users WHERE id=?', [$uid])->fetchColumn();
    }
    $keep = $user['retained_videos_override'] === null ? max(1,(int)setting('retained_videos',10)) : (int)$user['retained_videos_override'];
    return [
        'paid_access' => $paid,
        'keep' => $paid || $keep === 0 ? null : $keep,
        'unlimited' => $paid || $keep === 0,
        'days' => $paid ? 0 : (int)setting('retention_days',0),
        'grace_until' => $until,
        'grace_active' => $until !== null && strtotime($until.' UTC') > time(),
        'access_until' => $account['until'],
    ];
}

function remember_retention_coverage(int $uid, ?int $org): void {
    $members = $org ? sql('SELECT id FROM users WHERE org_id=? ORDER BY id', [$org])->fetchAll(PDO::FETCH_COLUMN) : [$uid];
    foreach ($members as $member) {
        video_policy((int)$member);
    }
}

function retention_access_notice(int $uid, array $policy): void {
    require_once __DIR__.'/experience.php';
    if ($policy['grace_active']) {
        $rule = $policy['keep'] === null ? 'Your free account’s age and storage settings apply after this date.' :
            'After this date your workspace keeps up to '.$policy['keep'].' completed videos, oldest upload removed first.';
        notify_user($uid, 'retention-grace:'.$policy['grace_until'], 'storage', 'Your video download window is open',
            'Paid or complimentary access ended. Download your files or renew before '.$policy['grace_until'].' UTC. '.$rule, '#downloads');
    } elseif ($policy['paid_access'] && $policy['access_until'] && strtotime($policy['access_until'].' UTC') < time()+3*86400) {
        notify_user($uid, 'retention-renewal:'.$policy['access_until'], 'billing', 'Your coverage period ends soon',
            'Your coverage period ends '.$policy['access_until'].' UTC. If access expires, you will have '.retention_grace_days().' days to download your saved videos before free retention resumes.', '#billing');
    }
}
