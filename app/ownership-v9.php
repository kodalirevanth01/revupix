<?php
declare(strict_types=1);
require_once __DIR__.'/organizations.php';
function ownership_state(int $uid):array {
    $brand=(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$uid])->fetchColumn();
    return ['organizations'=>sql('SELECT id,name FROM organizations WHERE owner_id=?',[$uid])->fetchAll(),
        'creative_teams'=>sql('SELECT id,name FROM brand_teams WHERE owner_id=?',[$brand])->fetchAll(),
        'transfers'=>sql("SELECT t.id,t.kind,t.target_id,t.from_user,t.to_user,IF(t.status='pending' AND t.expires_at<=UTC_TIMESTAMP(),'expired',t.status) AS status,t.expires_at,u.name AS from_name,v.name AS to_name FROM ownership_transfers t JOIN users u ON u.id=t.from_user JOIN users v ON v.id=t.to_user WHERE t.from_user=? OR t.to_user=? ORDER BY t.id DESC",[$uid,$uid])->fetchAll()];
}
// Call inside a transaction. Lock membership and ownership again at acceptance.
function ownership_members(string $kind,int $id,int $from,int $to):array {
    if($kind==='organization'){
        $owner=sql('SELECT owner_id FROM organizations WHERE id=? FOR UPDATE',[$id])->fetchColumn();
        if((int)$owner!==$from || !sql('SELECT id FROM users WHERE id=? AND org_id=? AND active=1 FOR UPDATE',[$to,$id])->fetch()) fail('Choose an existing, enabled member of your organization.',409);
        if(privacy_has_billing_changes() && sql("SELECT c.id FROM billing_changes c JOIN subscriptions s ON s.id=c.subscription_id WHERE s.org_id=? AND c.status NOT IN ('cancelled','applied') LIMIT 1",[$id])->fetch()) fail('Resolve the pending subscription change first.',409);
        return [$from,$to];
    }
    if($kind!=='creative')fail('Choose an organization or creative team.');
    $team=sql('SELECT * FROM brand_teams WHERE id=? FOR UPDATE',[$id])->fetch();
    $owner=$team['owner_id']??null;
    $a=(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$from])->fetchColumn();
    $b=(int)sql('SELECT a.brand_user_id FROM suite_accounts a JOIN users u ON u.id=a.user_id WHERE u.id=? AND u.active=1',[$to])->fetchColumn();
    if(!$a || !$b || (int)$owner!==$a || !sql('SELECT user_id FROM brand_team_members WHERE team_id=? AND user_id=? FOR UPDATE',[$id,$b])->fetch())fail('Choose an existing, enabled member of your creative team.',409);
    if(!empty($team['org_id']) && !sql('SELECT id FROM users WHERE id=? AND org_id=? AND active=1',[$to,$team['org_id']])->fetch())fail('The new team owner must belong to the same organization.',409);
    return [$a,$b];
}
function ownership_request(int $uid,array $d):array {
    $kind=(string)($d['kind']??'');$id=(int)($d['id']??0);
    $next=(int)sql('SELECT id FROM users WHERE LOWER(email)=? AND active=1',[strtolower(trim((string)($d['email']??'')))])->fetchColumn();
    if(!$next||$next===$uid)fail('Choose another enabled member’s account email.');
    db()->beginTransaction();
    try{
        ownership_members($kind,$id,$uid,$next);
        sql("UPDATE ownership_transfers SET status='cancelled' WHERE kind=? AND target_id=? AND status='pending'",[$kind,$id]);
        sql("INSERT INTO ownership_transfers(kind,target_id,from_user,to_user,expires_at) VALUES(?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 7 DAY))",[$kind,$id,$uid,$next]);
        $transfer=(int)db()->lastInsertId();
        notify_user($next,'ownership:'.$transfer,'account','Ownership transfer requested','Open Your data & account to review the transfer.','#privacy');
        db()->commit();return ['id'=>$transfer];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function ownership_accept(int $uid,int $id):array {
    db()->beginTransaction();
    try{
        $t=sql("SELECT * FROM ownership_transfers WHERE id=? AND to_user=? AND status='pending' AND expires_at>UTC_TIMESTAMP() FOR UPDATE",[$id,$uid])->fetch();
        if(!$t)fail('Transfer is unavailable or expired.',404);
        $target=(int)$t['target_id'];
        [$from,$to]=ownership_members($t['kind'],$target,(int)$t['from_user'],$uid);
        if($t['kind']==='organization'){
            sql('UPDATE organizations SET owner_id=? WHERE id=?',[$to,$target]);
            if(workspaces_schema_ready()){
                sql("UPDATE users SET org_role='admin' WHERE org_id=? AND id IN (?,?)",[$target,$from,$to]);
                $fromBrand=suite_profile($from);$toBrand=suite_profile($to);
                foreach(sql('SELECT id FROM brand_teams WHERE org_id=? AND owner_id=? FOR UPDATE',[$target,$fromBrand])->fetchAll(PDO::FETCH_COLUMN) as $teamId){
                    sql('UPDATE brand_teams SET owner_id=? WHERE id=?',[$toBrand,$teamId]);
                    sql("INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,'manager') ON DUPLICATE KEY UPDATE role='manager'",[$teamId,$toBrand]);
                }
            }
            sql('UPDATE subscriptions SET user_id=? WHERE org_id=?',[$to,$target]);
            if(privacy_has_billing_changes())sql('UPDATE billing_changes c JOIN subscriptions s ON s.id=c.subscription_id SET c.user_id=? WHERE s.org_id=?',[$to,$target]);
        }else{
            sql('UPDATE brand_teams SET owner_id=? WHERE id=?',[$to,$target]);
            sql("UPDATE brand_team_members SET role='manager' WHERE team_id=? AND user_id=?",[$target,$to]);
        }
        sql("UPDATE ownership_transfers SET status='accepted' WHERE id=?",[$id]);
        audit('ownership.accepted',['transfer'=>$id],$uid);
        db()->commit();return ['ok'=>true];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
