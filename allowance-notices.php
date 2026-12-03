<?php
declare(strict_types=1);

/** Called in the transaction that first converts a video reservation into a charge. */
function notify_video_charge(int $uid, array $chargedKeys): void {
    if (!$chargedKeys) return;
    $plan = account_plan($uid);
    $limit = $plan['limit'];
    if ($limit === null || $limit < 1) return;
    // A prior day's reservation, an IP counter or a previous subscription is not today's account balance.
    foreach ($chargedKeys as $key) {
        if (!str_starts_with($key, 'ip:') && array_key_exists($key, $plan['keys'])) {
            $scope = $key;
            break;
        }
    }
    if (!isset($scope)) return;
    $used = (int)sql('SELECT used FROM usage_counters WHERE scope_key=? FOR UPDATE', [$scope])->fetchColumn();
    $empty = $used >= $limit;
    $threshold = max(0, min(99, (int)setting('usage_warning_percent', 80)));
    if (!$empty && (!$threshold || $used < ceil($limit * $threshold / 100))) return;
    $period = $plan['paid'] ? 'billing period' : 'day';
    require_once __DIR__.'/brand-settings.php';
    $copy = brand_config(true)['copy'];
    $title = $copy[$empty ? 'credits_empty_title' : 'credits_low_title'];
    $body = strtr($copy['credits_usage_body'], ['{used}'=>number_format($used), '{limit}'=>number_format($limit), '{period}'=>$period]);
    require_once __DIR__.'/experience.php';
    notify_user($uid, 'credits:'.hash('sha256', $scope).($empty ? ':empty' : ':low'), 'usage', $title, $body, '#billing');
}

function free_limit_reduction(?int $before, ?int $after): bool {
    return $after !== null && ($before === null || $after < $before);
}

function limit_reduction_copy(string $type, ?int $old, int $new): array {
    require_once __DIR__.'/brand-settings.php';
    $copy = brand_config(true)['copy'];
    $prefix = $type === 'saved' ? 'credits_saved_' : 'credits_daily_';
    $body = strtr($copy[$prefix.'body'], ['{old}'=>$old === null ? 'unlimited' : number_format($old), '{new}'=>number_format($new)]);
    return [mb_substr($copy[$prefix.'title'], 0, 160), $body, $type === 'saved' ? '#downloads' : '#billing'];
}

function notify_account_limit_reduction(int $uid, string $type, ?int $old, ?int $new): void {
    if (!free_limit_reduction($old, $new)) return;
    [$title, $body, $link] = limit_reduction_copy($type, $old, $new);
    require_once __DIR__.'/experience.php';
    notify_user($uid, 'limit:'.$type.':'.bin2hex(random_bytes(12)), 'usage', $title, $body, $link);
}

/** Enqueue once per affected account as part of the site settings transaction. */
function notify_default_limit_reduction(string $type, int $old, int $new): void {
    if ($new >= $old) return;
    $column = $type === 'saved' ? 'retained_videos_override' : 'video_limit';
    [$title, $body, $link] = limit_reduction_copy($type, $old, $new);
    $key = 'default-limit:'.$type.':'.bin2hex(random_bytes(12));
    // Entitlement belongs to the organization when the customer is a member.
    sql("INSERT INTO notifications(user_id,event_key,kind,title,body,link,email_state)
        SELECT u.id,?,'usage',?,?,?,IF(u.notify_email=1 AND u.email_verified_at IS NOT NULL,'pending','off')
        FROM users u LEFT JOIN organizations o ON o.id=u.org_id
        WHERE u.active=1 AND u.role<>'admin' AND u.$column IS NULL
          AND NOT EXISTS (SELECT 1 FROM plans p WHERE
            (p.id=IF(o.id IS NULL,u.plan_id,o.plan_id) AND IF(o.id IS NULL,u.plan_until,o.plan_until)>UTC_TIMESTAMP())
            OR (p.id=IF(o.id IS NULL,u.manual_plan_id,o.manual_plan_id) AND IF(o.id IS NULL,u.manual_granted_at,o.manual_granted_at) IS NOT NULL
                AND (IF(o.id IS NULL,u.manual_plan_until,o.manual_plan_until) IS NULL OR IF(o.id IS NULL,u.manual_plan_until,o.manual_plan_until)>UTC_TIMESTAMP())))",
        [$key, $title, $body, $link]);
}
