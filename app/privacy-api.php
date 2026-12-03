<?php
declare(strict_types=1);
require_once __DIR__.'/privacy-v9.php';
require_once __DIR__.'/ownership-v9.php';

function personal_account_records(int $uid,int $brand):array {
    // Specify exportable columns. Connection definitions, private paths, access tokens and authentication hashes stay private.
    $records=[
        'notifications'=>sql('SELECT kind,title,body,created_at FROM notifications WHERE user_id=? ORDER BY id',[$uid])->fetchAll(),
        'support_tickets'=>sql('SELECT id,category,subject,status,created_at,updated_at FROM support_tickets WHERE user_id=? ORDER BY id',[$uid])->fetchAll(),
        'support_messages'=>sql('SELECT m.ticket_id,m.body,m.created_at FROM support_messages m JOIN support_tickets t ON t.id=m.ticket_id WHERE t.user_id=? OR m.author_id=? ORDER BY m.id',[$uid,$uid])->fetchAll(),
        'reviews'=>sql('SELECT id,job_id,status,created_at FROM brand_reviews WHERE owner_id=? OR reviewer_id=?',[$brand,$brand])->fetchAll(),
        'review_comments'=>sql('SELECT c.review_id,c.at_seconds,c.body,c.created_at FROM brand_review_comments c JOIN brand_reviews r ON r.id=c.review_id WHERE r.owner_id=? OR r.reviewer_id=? OR c.user_id=? ORDER BY c.id',[$brand,$brand,$brand])->fetchAll(),
        'client_comments'=>sql('SELECT c.link_id,c.name,c.at_seconds,c.body,c.created_at FROM brand_client_comments c JOIN brand_client_links l ON l.id=c.link_id WHERE l.user_id=? ORDER BY c.id',[$brand])->fetchAll(),
        'brand_library'=>sql('SELECT id,name,kind,width,height,duration,bytes,created_at FROM brand_assets WHERE user_id=?',[$brand])->fetchAll(),
        'subscriptions'=>sql('SELECT provider,plan_id,seats,status,period_end,cancel_at_end,created_at FROM subscriptions WHERE user_id=?',[$uid])->fetchAll(),
        'connected_devices'=>sql('SELECT name,last_used_at,expires_at FROM api_tokens WHERE user_id=?',[$uid])->fetchAll(),
        'editor_notifications'=>sql('SELECT message,read_at,created_at FROM brand_notifications WHERE user_id=?',[$brand])->fetchAll(),
        'ownership_transfers'=>sql('SELECT kind,target_id,status,expires_at,created_at FROM ownership_transfers WHERE from_user=? OR to_user=?',[$uid,$uid])->fetchAll(),
        'saved_presets'=>sql('SELECT name,areas_json,options_json FROM presets WHERE user_id=?',[$uid])->fetchAll()
    ];
    if(privacy_has_billing_changes())$records['billing_changes']=sql('SELECT plan_id,seats,status,created_at,updated_at FROM billing_changes WHERE user_id=?',[$uid])->fetchAll();
    if (function_exists('workspaces_schema_ready') && workspaces_schema_ready()) {
        $records['workspace_profile']=sql('SELECT display_name,workspace_type,timezone,onboarding_completed_at FROM users WHERE id=?',[$uid])->fetch();
        $records['organization_membership']=sql("SELECT o.id,o.name,CASE WHEN o.owner_id=u.id THEN 'owner' ELSE u.org_role END AS role FROM users u JOIN organizations o ON o.id=u.org_id WHERE u.id=?",[$uid])->fetch()?:null;
        $records['creative_memberships']=sql('SELECT t.id,t.name,t.org_id,t.archived_at,m.role FROM brand_team_members m JOIN brand_teams t ON t.id=m.team_id WHERE m.user_id=? ORDER BY t.id',[$brand])->fetchAll();
        // Export only invitations addressed to this account; never export tokens or other invitees.
        $records['organization_invitations']=sql('SELECT i.org_id,o.name AS organization,i.role,i.team_role,i.created_at,i.expires_at,i.used_at,i.revoked_at FROM invitations i JOIN organizations o ON o.id=i.org_id JOIN users u ON LOWER(u.email)=LOWER(i.email) WHERE u.id=? ORDER BY i.id',[$uid])->fetchAll();
    }
    if((int)setting('saas_schema_version',0)>=1){
        $records['complimentary_access']=sql("SELECT unlimited,video_limit,seats,concurrency_limit,storage_bytes,max_video_seconds,max_video_dimension,starts_at,expires_at,revoked_at,created_at FROM saas_grants WHERE target_type='user' AND target_id=? ORDER BY id",[$uid])->fetchAll();
    }
    if((int)setting('cloud_storage_schema_version',0)>=1){
        $records['cloud_copies']=sql('SELECT engine,resource_id,variant,bytes,mime,status,synced_at,created_at FROM cloud_storage_objects WHERE user_id=? ORDER BY id',[$uid])->fetchAll();
    }
    return $records;
}

if($action==='ownership.state')json_response(ownership_state($uid));
if($action==='ownership.request'){$d=input();require_password($d);json_response(ownership_request($uid,$d));}
if($action==='ownership.accept'){$d=input();require_password($d);json_response(ownership_accept($uid,(int)($d['id']??0)));}
if($action==='ownership.cancel'){
    $d=input();require_password($d);
    if(!sql("UPDATE ownership_transfers SET status='cancelled' WHERE id=? AND (from_user=? OR to_user=?) AND status='pending'",[(int)($d['id']??0),$uid,$uid])->rowCount())fail('Pending transfer unavailable.',404);
    json_response(['ok'=>true]);
}
if($action==='admin.erasure-preflight'){
    admin();$r=sql("SELECT user_id FROM account_requests WHERE id=? AND kind='deletion' AND status IN ('pending','reviewing','needs_action')",[(int)($_GET['id']??0)])->fetch();
    if(!$r||!$r['user_id'])fail('Current request unavailable.',404);
    $issues=erasure_blockers((int)$r['user_id']);if((int)$r['user_id']===$uid)$issues[]='Another administrator must fulfill your request.';
    json_response(['blockers'=>$issues]);
}
if($action==='admin.erasure'){
    admin();$d=input();require_password($d);
    if(($d['confirmation']??'')!=='ERASE'||!filter_var($d['backup_ack']??false,FILTER_VALIDATE_BOOLEAN))fail('Type ERASE and acknowledge the backup policy.');
    json_response(erasure_enqueue((int)($d['id']??0),$uid));
}
if($action==='admin.erasure-refresh-billing'){
    admin();$d=input();require_password($d);
    $request=sql("SELECT user_id FROM account_requests WHERE id=? AND kind='deletion' AND status IN ('pending','reviewing','needs_action')",[(int)($d['id']??0)])->fetch();
    if(!$request||!$request['user_id'])fail('Current request unavailable.',404);
    refresh_erasure_billing((int)$request['user_id']);
    json_response(['ok'=>true]);
}
if($action==='admin.erasure-jobs'){
    admin();
    json_response(['jobs'=>sql('SELECT request_id,status,error,created_at,completed_at FROM erasure_jobs ORDER BY id DESC LIMIT 200')->fetchAll()]);
}
