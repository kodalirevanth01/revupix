<?php
declare(strict_types=1);

// These data-only operations also run within the existing restore transaction.
// The migration scripts own their DDL. Restores must never implicitly commit.
function backfill_retention_cutover(): void {
    sql("INSERT IGNORE INTO settings(name,value_json) VALUES ('retention_grace_days','7')");
    if (setting('retention_grace_initialized',false)) return;
    foreach (sql('SELECT id,org_id,plan_id,manual_granted_at FROM users ORDER BY id')->fetchAll() as $u) {
        $uid = (int)$u['id'];
        $plan = account_plan($uid);
        if ($plan['paid'] || $u['manual_granted_at'] || $u['plan_id']) {
            sql('UPDATE users SET retention_paid=1 WHERE id=? AND retention_grace_until IS NULL',[$uid]);
        } else {
            $org = (int)$u['org_id'];
            $historical = sql("SELECT EXISTS(SELECT 1 FROM organizations WHERE id=? AND (manual_granted_at IS NOT NULL OR plan_id IS NOT NULL))
                OR EXISTS(SELECT 1 FROM subscriptions WHERE (user_id=? OR org_id=?) AND period_end IS NOT NULL)
                OR EXISTS(SELECT 1 FROM audit_log WHERE event IN ('owner.complimentary_granted','owner.complimentary_revoked')
                    AND ((JSON_UNQUOTE(JSON_EXTRACT(detail_json,'$.target'))='user' AND JSON_EXTRACT(detail_json,'$.id')=CAST(? AS UNSIGNED))
                      OR (JSON_UNQUOTE(JSON_EXTRACT(detail_json,'$.target'))='organization' AND JSON_EXTRACT(detail_json,'$.id')=CAST(? AS UNSIGNED))))",
                [$org,$uid,$org,$uid,$org])->fetchColumn();
            if ($historical) sql('UPDATE users SET retention_paid=1 WHERE id=? AND retention_grace_until IS NULL',[$uid]);
        }
        retention_access_state($uid,$plan);
    }
    put_setting('retention_grace_initialized',true);
}
function backfill_billing_invoice_plans(): void {
    sql('UPDATE billing_invoices i JOIN subscriptions s ON s.id=i.subscription_id SET i.plan_id=s.plan_id,i.seats=s.seats WHERE i.plan_id IS NULL AND i.period_end IS NOT NULL');
}
