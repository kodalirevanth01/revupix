<?php
declare(strict_types=1);
require_once __DIR__.'/suite.php';
require_once __DIR__.'/schema-indexes.php';

function workspaces_schema_ready(bool $refresh=false): bool {
    static $ready=null;
    if ($refresh) $ready=null;
    if ($ready!==null) return $ready;
    if ((int)setting('workspace_schema_version',0)!==1) return $ready=false;
    $required=['users.workspace_type','users.display_name','users.timezone','users.onboarding_completed_at','users.org_role',
        'organizations.starter_seats','organizations.legal_name','organizations.website','organizations.industry','organizations.country','organizations.timezone','organizations.description','organizations.billing_email','organizations.updated_at',
        'invitations.role','invitations.invited_by','invitations.revoked_at','invitations.accepted_by','invitations.team_id','invitations.team_role','invitations.last_sent_at',
        'brand_teams.org_id','brand_teams.description','brand_teams.is_default','brand_teams.archived_at','brand_teams.created_at','brand_team_publications.revoked_at'];
    $columns=sql("SELECT CONCAT(TABLE_NAME,'.',COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','organizations','invitations','brand_teams','brand_team_publications')")->fetchAll(PDO::FETCH_COLUMN);
    return $ready=!array_diff($required,$columns)&&schema_stage_indexes_ready(db(),'workspaces');
}

function workspaces_require_schema(): void {
    if (!workspaces_schema_ready()) json_response(['error'=>'An administrator must apply the workspace database update.','upgrade_required'=>true,'upgrade_url'=>'upgrade.php'],409);
}

function workspace_transaction(callable $work): mixed {
    $owns = !db()->inTransaction();
    if ($owns) db()->beginTransaction();
    try { $result=$work(); if ($owns) db()->commit(); return $result; }
    catch (Throwable $e) { if ($owns && db()->inTransaction()) db()->rollBack(); throw $e; }
}

function workspace_timezone(mixed $value): string {
    $zone=trim((string)$value);
    if ($zone==='' || strlen($zone)>64) fail('Choose a valid time zone.');
    try { new DateTimeZone($zone); } catch (Throwable) { fail('Choose a valid time zone.'); }
    return $zone;
}

function workspace_profile(int $uid): array {
    $u=sql('SELECT id,name,display_name,workspace_type,timezone,onboarding_completed_at,org_id,org_role FROM users WHERE id=?',[$uid])->fetch();
    if (!$u) fail('Account not found.',404);
    return ['full_name'=>$u['name'],'display_name'=>$u['display_name']?:$u['name'],
        'workspace_type'=>$u['org_id']?'organization':$u['workspace_type'],'timezone'=>$u['timezone'],
        'onboarding_completed'=>(bool)$u['onboarding_completed_at'],'onboarding_completed_at'=>$u['onboarding_completed_at']];
}

function workspace_summary(int $uid): array {
    $profile=workspace_profile($uid);
    $org=sql('SELECT o.id,o.name,o.owner_id,u.org_role FROM users u JOIN organizations o ON o.id=u.org_id WHERE u.id=?',[$uid])->fetch();
    if ($org) { $org['current_role']=(int)$org['owner_id']===$uid?'owner':$org['org_role']; unset($org['org_role']); }
    return ['profile'=>$profile,'organization'=>$org?:null,'needs_setup'=>!$profile['onboarding_completed']];
}

function workspace_save_profile(int $uid, array $d, string $type='creator'): array {
    if (!in_array($type,['creator','organization'],true)) fail('Choose creator or organization.');
    return workspace_transaction(function() use ($uid,$d,$type): array {
        $u=sql('SELECT * FROM users WHERE id=? AND active=1 FOR UPDATE',[$uid])->fetch();
        if (!$u) fail('Account unavailable.',401);
        if ($type==='creator' && $u['org_id']) fail('Leave your organization before switching to a personal creator workspace.',409);
        $name=clean_name((string)($d['full_name']??$u['name']),100);
        $display=clean_name((string)($d['display_name']??($u['display_name']?:$name)),100);
        if ($name==='' || $display==='') fail('Enter your name and workspace name.');
        $timezone=workspace_timezone($d['timezone']??$u['timezone']);
        sql('UPDATE users SET name=?,display_name=?,timezone=?,workspace_type=?,onboarding_completed_at=COALESCE(onboarding_completed_at,UTC_TIMESTAMP()) WHERE id=?',[$name,$display,$timezone,$type,$uid]);
        sql('UPDATE brand_users b JOIN suite_accounts s ON s.brand_user_id=b.id SET b.name=? WHERE s.user_id=?',[$name,$uid]);
        audit('workspace.profile_saved',['type'=>$type],$uid);
        return ['ok'=>true,'profile'=>workspace_profile($uid)];
    });
}

function workspace_personal_billing(int $uid): bool {
    return (bool)sql("SELECT id FROM subscriptions WHERE user_id=? AND org_id IS NULL AND provider IN ('stripe','razorpay') AND status NOT IN ('cancelled','canceled','completed','expired','failed','incomplete_expired') LIMIT 1",[$uid])->fetch();
}

function organization_billing_ack(int $uid,array $d): void {
    if (workspace_personal_billing($uid) && !filter_var($d['acknowledge_personal_billing']??false,FILTER_VALIDATE_BOOLEAN)) {
        fail('Your personal subscription is not cancelled automatically. Review it in Plans & usage and acknowledge this before joining an organization.',409);
    }
}

function organization_fields(array $d, ?array $old=null): array {
    $fields=[];
    foreach (['name'=>150,'legal_name'=>150,'website'=>255,'industry'=>80,'country'=>80,'description'=>1000,'billing_email'=>190] as $key=>$limit) {
        $value=trim((string)($d[$key]??$old[$key]??''));
        if (mb_strlen($value)>$limit) fail(ucfirst(str_replace('_',' ',$key)).' is too long.');
        $fields[$key]=$key==='description'?preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u','',$value):clean_name($value,$limit);
        // Website paths must not be altered by the filename sanitizer.
        if ($key==='website') $fields[$key]=$value;
    }
    if ($fields['name']==='') fail('Enter an organization name.');
    if ($fields['website']!=='' && (!filter_var($fields['website'],FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($fields['website'],PHP_URL_SCHEME)),['http','https'],true) || parse_url($fields['website'],PHP_URL_USER) || parse_url($fields['website'],PHP_URL_PASS))) fail('Use a complete website URL starting with https:// or http://.');
    $fields['billing_email']=strtolower($fields['billing_email']);
    if ($fields['billing_email']!=='' && !filter_var($fields['billing_email'],FILTER_VALIDATE_EMAIL)) fail('Enter a valid billing email address.');
    $fields['timezone']=workspace_timezone($d['timezone']??$old['timezone']??'Asia/Kolkata');
    return $fields;
}

/** All organization mutations lock this row before checking membership/capacity. */
function organization_context(int $uid,bool $lock=false): array {
    $orgId=(int)sql('SELECT org_id FROM users WHERE id=?',[$uid])->fetchColumn();
    $org=$orgId?sql('SELECT * FROM organizations WHERE id=?'.($lock?' FOR UPDATE':''),[$orgId])->fetch():false;
    if (!$org) fail('Organization not found.',404);
    $member=sql('SELECT id,name,email,active,org_role FROM users WHERE id=? AND org_id=?'.($lock?' FOR UPDATE':''),[$uid,$orgId])->fetch();
    if (!$member || !$member['active']) fail('Organization membership is no longer available.',403);
    $role=(int)$org['owner_id']===$uid?'owner':$member['org_role'];
    return ['organization'=>$org,'member'=>$member,'role'=>$role,'manage'=>in_array($role,['owner','admin'],true)];
}

function organization_manager(array $context,bool $owner=false): void {
    if (!$context['manage'] || ($owner && $context['role']!=='owner')) fail($owner?'Only the organization owner can do this.':'Organization owner or administrator access is required.',403);
}

function organization_seats(array $org): array {
    $members=(int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$org['id']])->fetchColumn();
    $pending=(int)sql('SELECT COUNT(DISTINCT LOWER(email)) FROM invitations WHERE org_id=? AND used_at IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()',[$org['id']])->fetchColumn();
    $limit=max(1,organization_capacity($org));
    return ['limit'=>$limit,'members'=>$members,'pending'=>$pending,'available'=>max(0,$limit-$members-$pending),'over_limit'=>$members+$pending>$limit];
}

function organization_team_rows(int $uid,array $context): array {
    $org=$context['organization'];
    $brand=(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$uid])->fetchColumn();
    $rows=sql('SELECT t.*,a.user_id AS owner_user_id,m.role AS current_role FROM brand_teams t LEFT JOIN suite_accounts a ON a.brand_user_id=t.owner_id LEFT JOIN brand_team_members m ON m.team_id=t.id AND m.user_id=? WHERE t.org_id=?'.($context['manage']?'':' AND m.user_id IS NOT NULL AND t.archived_at IS NULL').' ORDER BY t.archived_at IS NOT NULL,t.is_default DESC,t.name,t.id',[$brand,$org['id']])->fetchAll();
    foreach ($rows as &$team) {
        $team['owner_id']=(int)$team['owner_user_id']; unset($team['owner_user_id']);
        $team['can_manage']=$context['manage'] || $team['current_role']==='manager';
        $team['members']=sql('SELECT u.id,u.name,u.email,u.active,m.role FROM brand_team_members m JOIN suite_accounts s ON s.brand_user_id=m.user_id JOIN users u ON u.id=s.user_id WHERE m.team_id=? AND u.org_id=? ORDER BY u.name,u.id',[$team['id'],$org['id']])->fetchAll();
        $team['publication_count']=(int)sql('SELECT COUNT(*) FROM brand_team_publications WHERE team_id=? AND revoked_at IS NULL',[$team['id']])->fetchColumn();
    }
    unset($team);
    return $rows;
}

function organization_state(int $uid): array {
    $profile=workspace_profile($uid);
    $result=['profile'=>$profile,'organization'=>null,'members'=>[],'invitations'=>[],'teams'=>[],'activity'=>[],
        'permissions'=>['manage'=>false,'owner'=>false,'billing'=>false,'manage_roles'=>false],
        'seats'=>null,'mail_enabled'=>setting('mail_mode')==='smtp',
        'setup'=>['personal_billing_active'=>workspace_personal_billing($uid),'initial_seats'=>5,'needs_setup'=>!$profile['onboarding_completed'],
            'brand_kits'=>(int)sql('SELECT COUNT(*) FROM brand_brand_kits b JOIN suite_accounts s ON s.brand_user_id=b.user_id WHERE s.user_id=?',[$uid])->fetchColumn()]];
    if (!(int)sql('SELECT org_id FROM users WHERE id=?',[$uid])->fetchColumn()) return $result;
    $context=organization_context($uid); $org=$context['organization'];
    $result['organization']=public_organization($org);
    if ($context['manage']) $result['organization']['billing_email']=$org['billing_email'];
    $result['organization']['current_role']=$context['role'];
    $result['current_role']=$context['role'];
    $result['permissions']=['manage'=>$context['manage'],'owner'=>$context['role']==='owner','billing'=>$context['role']==='owner','manage_roles'=>$context['role']==='owner'];
    if (!$context['manage']) unset($result['organization']['billing_email']);
    $result['members']=sql("SELECT id,name,email,active,CASE WHEN id=? THEN 'owner' ELSE org_role END AS role,created_at FROM users WHERE org_id=? ORDER BY id=? DESC,name,id",[$org['owner_id'],$org['id'],$org['owner_id']])->fetchAll();
    $result['seats']=organization_seats($org);
    $result['teams']=organization_team_rows($uid,$context);
    if ($context['manage']) {
        $result['invitations']=sql("SELECT id,email,role,team_id,team_role,expires_at,used_at,revoked_at,created_at,last_sent_at,CASE WHEN used_at IS NOT NULL THEN 'accepted' WHEN revoked_at IS NOT NULL THEN 'revoked' WHEN expires_at<=UTC_TIMESTAMP() THEN 'expired' ELSE 'pending' END AS status FROM invitations WHERE org_id=? ORDER BY id DESC LIMIT 200",[$org['id']])->fetchAll();
        $result['activity']=sql("SELECT a.id,a.event,a.created_at,u.name AS actor,a.detail_json FROM audit_log a LEFT JOIN users u ON u.id=a.user_id WHERE a.event LIKE 'organization.%' AND JSON_UNQUOTE(JSON_EXTRACT(a.detail_json,'$.organization'))=? ORDER BY a.id DESC LIMIT 30",[(string)$org['id']])->fetchAll();
        foreach ($result['activity'] as &$event) { $event['detail']=json_decode($event['detail_json'],true); unset($event['detail_json']); } unset($event);
    }
    return $result;
}

/** Caller may own a registration transaction; this routine never commits someone else's work. */
function organization_create(int $uid,array $d): array {
    $fields=organization_fields($d);
    organization_billing_ack($uid,$d);
    return workspace_transaction(function() use ($uid,$d,$fields): array {
        $u=sql('SELECT * FROM users WHERE id=? AND active=1 FOR UPDATE',[$uid])->fetch();
        if (!$u) fail('Account unavailable.',401);
        if ($u['org_id']) fail('You already belong to an organization.',409);
        sql('INSERT INTO organizations(name,owner_id,legal_name,website,industry,country,timezone,description,billing_email,seat_limit,starter_seats,updated_at) VALUES(?,?,?,?,?,?,?,?,?,5,5,UTC_TIMESTAMP())',[$fields['name'],$uid,$fields['legal_name'],$fields['website'],$fields['industry'],$fields['country'],$fields['timezone'],$fields['description'],$fields['billing_email']?:$u['email']]);
        $org=(int)db()->lastInsertId();
        sql("UPDATE users SET org_id=?,org_role='admin',workspace_type='organization',timezone=?,onboarding_completed_at=COALESCE(onboarding_completed_at,UTC_TIMESTAMP()) WHERE id=?",[$org,$fields['timezone'],$uid]);
        if (isset($d['full_name']) || isset($d['display_name'])) workspace_save_profile($uid,$d,'organization');
        $brand=suite_profile($uid);
        sql("INSERT INTO brand_teams(owner_id,name,org_id,description,is_default) VALUES(?,'General',?,'The shared creative team for this organization.',1)",[$brand,$org]);
        $team=(int)db()->lastInsertId();
        sql("INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,'manager')",[$team,$brand]);
        audit('organization.created',['organization'=>$org,'name'=>$fields['name'],'team'=>$team],$uid);
        return ['ok'=>true,'id'=>$org,'team_id'=>$team,'profile'=>workspace_profile($uid)];
    });
}

function organization_update(int $uid,array $d): array {
    return workspace_transaction(function() use ($uid,$d): array {
        $context=organization_context($uid,true); organization_manager($context);
        $old=$context['organization']; $f=organization_fields($d,$old);
        sql('UPDATE organizations SET name=?,legal_name=?,website=?,industry=?,country=?,timezone=?,description=?,billing_email=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[$f['name'],$f['legal_name'],$f['website'],$f['industry'],$f['country'],$f['timezone'],$f['description'],$f['billing_email'],$old['id']]);
        audit('organization.updated',['organization'=>(int)$old['id'],'name'=>$f['name']],$uid);
        return ['ok'=>true];
    });
}

function organization_invite_email(string $email,string $name,string $url,bool $send): array {
    if (!$send) return ['email_sent'=>false,'email_error'=>null];
    if (setting('mail_mode')!=='smtp') return ['email_sent'=>false,'email_error'=>'Email delivery is not configured. Copy the invitation link to share it.'];
    try { account_mail($email,'Invitation to '.$name,'You have been invited to join '.$name." on Revupix. Sign in or register with this email address and open:\n\n".$url."\n\nThis invitation expires in seven days. Your personal files remain private."); return ['email_sent'=>true,'email_error'=>null]; }
    catch (Throwable $e) { error_log('Organization invitation email failed ('.get_class($e).').'); return ['email_sent'=>false,'email_error'=>'The invitation is ready, but email delivery failed. Copy the link or resend after checking email settings.']; }
}

function organization_invite(int $uid,array $d,bool $resend=false): array {
    $result=workspace_transaction(function() use ($uid,$d,$resend): array {
        $context=organization_context($uid,true); organization_manager($context); $org=$context['organization'];
        $old=null;
        if ($resend) {
            $old=sql('SELECT * FROM invitations WHERE id=? AND org_id=? FOR UPDATE',[(int)($d['id']??0),$org['id']])->fetch();
            if (!$old || $old['used_at']) fail('This invitation cannot be resent.',404);
            $email=$old['email']; $role=$old['role'];
        } else { $email=strtolower(trim((string)($d['email']??''))); $role=(string)($d['role']??'member'); }
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190) fail('Enter a valid email address.');
        if (!in_array($role,['admin','member'],true)) fail('Choose administrator or member.');
        if ($role==='admin') organization_manager($context,true);
        if (sql('SELECT id FROM users WHERE org_id=? AND LOWER(email)=? LIMIT 1',[$org['id'],strtolower($email)])->fetch()) fail('This person already belongs to your organization.',409);
        $memberCount=(int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$org['id']])->fetchColumn();
        $otherPending=(int)sql('SELECT COUNT(DISTINCT LOWER(email)) FROM invitations WHERE org_id=? AND LOWER(email)<>? AND used_at IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()',[$org['id'],strtolower($email)])->fetchColumn();
        if ($memberCount+$otherPending>=max(1,organization_capacity($org))) fail('All organization seats are occupied or reserved by pending invitations. Revoke an invitation or increase your seats.',409);
        $teamId=(int)($d['team_id']??$old['team_id']??0);
        if (!$teamId) $teamId=(int)sql('SELECT id FROM brand_teams WHERE org_id=? AND is_default=1 AND archived_at IS NULL ORDER BY id LIMIT 1',[$org['id']])->fetchColumn();
        if ($teamId && !sql('SELECT id FROM brand_teams WHERE id=? AND org_id=? AND archived_at IS NULL',[$teamId,$org['id']])->fetch()) fail('Choose an active team in this organization.');
        $teamRole=(string)($d['team_role']??$old['team_role']??($role==='admin'?'manager':'editor'));
        if (!in_array($teamRole,['manager','editor','reviewer'],true)) fail('Choose a valid creative team role.');
        $token=bin2hex(random_bytes(32));
        // One active invitation per email; every renewal invalidates earlier links.
        sql('UPDATE invitations SET revoked_at=UTC_TIMESTAMP() WHERE org_id=? AND LOWER(email)=? AND used_at IS NULL AND revoked_at IS NULL',[$org['id'],strtolower($email)]);
        sql('INSERT INTO invitations(org_id,email,token_hash,expires_at,role,invited_by,team_id,team_role) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 7 DAY),?,?,?,?)',[$org['id'],$email,hash('sha256',$token),$role,$uid,$teamId?:null,$teamRole]);
        $id=(int)db()->lastInsertId();
        $url=rtrim((string)setting('public_url'),'/').'/app.php#invite/'.$token;
        audit($resend?'organization.invitation_renewed':'organization.invited',['organization'=>(int)$org['id'],'invitation'=>$id,'email'=>$email,'role'=>$role],$uid);
        return ['ok'=>true,'id'=>$id,'url'=>$url,'expires_at'=>gmdate('Y-m-d H:i:s',time()+604800),'email'=>$email,'organization_name'=>$org['name']];
    });
    $mail=organization_invite_email($result['email'],$result['organization_name'],$result['url'],filter_var($d['send_email']??false,FILTER_VALIDATE_BOOLEAN));
    if ($mail['email_sent']) sql('UPDATE invitations SET last_sent_at=UTC_TIMESTAMP() WHERE id=?',[$result['id']]);
    unset($result['email'],$result['organization_name']);
    return $result+$mail;
}

function organization_revoke_invitation(int $uid,array $d): array {
    return workspace_transaction(function() use ($uid,$d): array {
        $context=organization_context($uid,true); organization_manager($context); $org=$context['organization'];
        $invite=sql('SELECT * FROM invitations WHERE id=? AND org_id=? FOR UPDATE',[(int)($d['id']??0),$org['id']])->fetch();
        if (!$invite || $invite['used_at']) fail('Pending invitation not found.',404);
        if ($invite['role']==='admin') organization_manager($context,true);
        sql('UPDATE invitations SET revoked_at=COALESCE(revoked_at,UTC_TIMESTAMP()) WHERE id=?',[$invite['id']]);
        audit('organization.invitation_revoked',['organization'=>(int)$org['id'],'invitation'=>(int)$invite['id']],$uid);
        return ['ok'=>true];
    });
}

function organization_invitation(int $uid,string $token,bool $lock=false): array {
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)) fail('This invitation is invalid or expired.',404);
    $row=sql('SELECT * FROM invitations WHERE token_hash=? AND used_at IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()'.($lock?' FOR UPDATE':''),[hash('sha256',$token)])->fetch();
    $email=(string)sql('SELECT email FROM users WHERE id=? AND active=1',[$uid])->fetchColumn();
    if (!$row || strcasecmp($row['email'],$email)!==0) fail('This invitation is invalid, expired, or belongs to another email address. Sign in with the invited email.',400);
    return $row;
}

function organization_invitation_preview(int $uid,string $token): array {
    $invite=organization_invitation($uid,$token);
    $org=sql('SELECT id,name,description FROM organizations WHERE id=?',[$invite['org_id']])->fetch();
    if (!$org) fail('This organization is unavailable.',404);
    return ['organization'=>$org,'invitation'=>['id'=>$invite['id'],'email'=>$invite['email'],'role'=>$invite['role'],'expires_at'=>$invite['expires_at']],
        'personal_billing_active'=>workspace_personal_billing($uid),'already_in_organization'=>(bool)sql('SELECT org_id FROM users WHERE id=?',[$uid])->fetchColumn()];
}

function organization_accept_invitation(int $uid,array $d): array {
    $token=(string)($d['token']??''); $hint=organization_invitation($uid,$token);
    organization_billing_ack($uid,$d);
    return workspace_transaction(function() use ($uid,$token,$hint): array {
        $org=sql('SELECT * FROM organizations WHERE id=? FOR UPDATE',[$hint['org_id']])->fetch();
        if (!$org) fail('Organization unavailable.',404);
        $invite=organization_invitation($uid,$token,true);
        $u=sql('SELECT * FROM users WHERE id=? AND active=1 FOR UPDATE',[$uid])->fetch();
        if (!$u) fail('Account unavailable.',401);
        if ($u['org_id']) fail('Leave your current organization before accepting another invitation.',409);
        if ((int)sql('SELECT COUNT(*) FROM users WHERE org_id=?',[$org['id']])->fetchColumn()>=max(1,organization_capacity($org))) fail('This organization has no available seats. Ask its owner to increase the seat count.',409);
        sql("UPDATE users SET org_id=?,org_role=?,workspace_type='organization',onboarding_completed_at=COALESCE(onboarding_completed_at,UTC_TIMESTAMP()) WHERE id=?",[$org['id'],$invite['role'],$uid]);
        sql('UPDATE invitations SET used_at=UTC_TIMESTAMP(),accepted_by=? WHERE id=?',[$uid,$invite['id']]);
        sql('UPDATE invitations SET revoked_at=UTC_TIMESTAMP() WHERE org_id=? AND LOWER(email)=? AND id<>? AND used_at IS NULL AND revoked_at IS NULL',[$org['id'],strtolower($u['email']),$invite['id']]);
        $teamId=(int)$invite['team_id'];
        if (!$teamId) $teamId=(int)sql('SELECT id FROM brand_teams WHERE org_id=? AND is_default=1 AND archived_at IS NULL ORDER BY id LIMIT 1',[$org['id']])->fetchColumn();
        if ($teamId && sql('SELECT id FROM brand_teams WHERE id=? AND org_id=? AND archived_at IS NULL',[$teamId,$org['id']])->fetch()) {
            $brand=suite_profile($uid);
            sql('INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,?) ON DUPLICATE KEY UPDATE role=VALUES(role)',[$teamId,$brand,$invite['team_role']]);
        }
        audit('organization.joined',['organization'=>(int)$org['id'],'member'=>$uid,'name'=>$u['name'],'role'=>$invite['role']],$uid);
        notify_user((int)$org['owner_id'],'org-joined:'.$invite['id'],'account','A teammate joined your organization',$u['name'].' accepted their invitation.','#team');
        return ['ok'=>true,'organization_id'=>(int)$org['id'],'profile'=>workspace_profile($uid)];
    });
}

function organization_member_role(int $uid,array $d): array {
    return workspace_transaction(function() use ($uid,$d): array {
        $context=organization_context($uid,true); organization_manager($context,true); $org=$context['organization'];
        $target=(int)($d['id']??0); $role=(string)($d['role']??'');
        if (!in_array($role,['admin','member'],true)) fail('Choose administrator or member.');
        if ($target===(int)$org['owner_id']) fail('Transfer ownership to change the owner’s role.',409);
        if (!sql('SELECT id FROM users WHERE id=? AND org_id=? FOR UPDATE',[$target,$org['id']])->fetch()) fail('Member not found.',404);
        sql('UPDATE users SET org_role=? WHERE id=?',[$role,$target]);
        audit('organization.member_role_changed',['organization'=>(int)$org['id'],'member'=>$target,'role'=>$role],$uid);
        return ['ok'=>true];
    });
}

function organization_remove_member(int $uid,array $d,bool $leave=false): array {
    return workspace_transaction(function() use ($uid,$d,$leave): array {
        $context=organization_context($uid,true); $org=$context['organization'];
        if (!$leave) organization_manager($context);
        $target=$leave?$uid:(int)($d['id']??0);
        if ($target===(int)$org['owner_id']) fail('The owner must transfer organization ownership before leaving.',409);
        $member=sql('SELECT id,name,org_role FROM users WHERE id=? AND org_id=? FOR UPDATE',[$target,$org['id']])->fetch();
        if (!$member) fail('Member not found.',404);
        if (!$leave && $member['org_role']==='admin') organization_manager($context,true);
        $brand=(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$target])->fetchColumn();
        if ($brand) {
            // Organization work stays with the organization. Personal originals and independent teams stay private.
            $ownerBrand=suite_profile((int)$org['owner_id']);
            $owned=sql('SELECT id FROM brand_teams WHERE org_id=? AND owner_id=? FOR UPDATE',[$org['id'],$brand])->fetchAll(PDO::FETCH_COLUMN);
            foreach ($owned as $team) {
                sql('UPDATE brand_teams SET owner_id=? WHERE id=?',[$ownerBrand,$team]);
                sql("INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,'manager') ON DUPLICATE KEY UPDATE role='manager'",[$team,$ownerBrand]);
            }
            sql('UPDATE brand_team_publications p JOIN brand_teams t ON t.id=p.team_id SET p.revoked_at=COALESCE(p.revoked_at,UTC_TIMESTAMP()) WHERE t.org_id=? AND p.publisher_id=?',[$org['id'],$brand]);
            sql('DELETE m FROM brand_team_members m JOIN brand_teams t ON t.id=m.team_id WHERE t.org_id=? AND m.user_id=?',[$org['id'],$brand]);
        }
        sql("UPDATE ownership_transfers SET status='cancelled' WHERE status='pending' AND ((kind='organization' AND target_id=? AND (from_user=? OR to_user=?)) OR (kind='creative' AND target_id IN (SELECT id FROM brand_teams WHERE org_id=?) AND (from_user=? OR to_user=?)))",[$org['id'],$target,$target,$org['id'],$target,$target]);
        sql("UPDATE users SET org_id=NULL,org_role='member',workspace_type='creator' WHERE id=?",[$target]);
        audit($leave?'organization.left':'organization.member_removed',['organization'=>(int)$org['id'],'member'=>$target,'name'=>$member['name']],$uid);
        return ['ok'=>true];
    });
}

function organization_team(int $uid,array $d,string $action): array {
    return workspace_transaction(function() use ($uid,$d,$action): array {
        $context=organization_context($uid,true); $org=$context['organization'];
        $id=(int)($d['team_id']??$d['id']??0); $team=null;
        if ($action==='create') organization_manager($context);
        else {
            $team=sql('SELECT * FROM brand_teams WHERE id=? AND org_id=? FOR UPDATE',[$id,$org['id']])->fetch();
            if (!$team) fail('Team not found in this organization.',404);
            $brand=(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$uid])->fetchColumn();
            $role=$brand?sql('SELECT role FROM brand_team_members WHERE team_id=? AND user_id=?',[$id,$brand])->fetchColumn():null;
            if (!$context['manage'] && $role!=='manager') fail('Team manager access is required.',403);
            if ($team['archived_at'] && !in_array($action,['archive','restore'],true)) fail('Restore this team before editing it.',409);
        }
        if (in_array($action,['create','update'],true)) {
            $name=clean_name((string)($d['name']??$team['name']??''),100);
            $description=trim((string)($d['description']??$team['description']??''));
            if ($name==='' || mb_strlen($description)>500) fail('Enter a team name and a description up to 500 characters.');
            if (sql('SELECT id FROM brand_teams WHERE org_id=? AND name=? AND id<>? AND archived_at IS NULL LIMIT 1',[$org['id'],$name,$id])->fetch()) fail('An active team with this name already exists.',409);
            if ($action==='create') {
                if ((int)sql('SELECT COUNT(*) FROM brand_teams WHERE org_id=?',[$org['id']])->fetchColumn()>=100) fail('This organization has reached the 100-team limit.');
                $brand=suite_profile($uid);
                sql('INSERT INTO brand_teams(owner_id,name,description,org_id) VALUES(?,?,?,?)',[$brand,$name,$description,$org['id']]);
                $id=(int)db()->lastInsertId();
                sql("INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,'manager')",[$id,$brand]);
            } else sql('UPDATE brand_teams SET name=?,description=? WHERE id=?',[$name,$description,$id]);
        } elseif (in_array($action,['archive','restore'],true)) {
            organization_manager($context);
            $archive=$action==='restore'?false:filter_var($d['archived']??true,FILTER_VALIDATE_BOOLEAN);
            if (!$archive && sql('SELECT id FROM brand_teams WHERE org_id=? AND name=? AND id<>? AND archived_at IS NULL LIMIT 1',[$org['id'],$team['name'],$id])->fetch()) fail('Rename the active team with the same name before restoring this team.',409);
            sql('UPDATE brand_teams SET archived_at=? WHERE id=?',[$archive?gmdate('Y-m-d H:i:s'):null,$id]);
            $action=$archive?'archived':'restored';
        } elseif ($action==='member') {
            $target=(int)($d['user_id']??0); $role=(string)($d['role']??'');
            if (!in_array($role,['manager','editor','reviewer','remove'],true)) fail('Choose manager, editor, reviewer or remove.');
            if (!sql('SELECT id FROM users WHERE id=? AND org_id=?'.($role==='remove'?'':' AND active=1').' FOR UPDATE',[$target,$org['id']])->fetch()) fail('Choose a member of this organization; new team assignments require an active account.',404);
            $brand=$role==='remove'?(int)sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$target])->fetchColumn():suite_profile($target);
            if (!$brand) fail('This person has no creative team membership.',404);
            if ((int)$team['owner_id']===$brand && $role!=='manager') fail('The team owner must remain a manager. Transfer team ownership first.',409);
            if ($role==='remove') {
                sql('DELETE FROM brand_team_members WHERE team_id=? AND user_id=?',[$id,$brand]);
                sql('UPDATE brand_team_publications SET revoked_at=COALESCE(revoked_at,UTC_TIMESTAMP()) WHERE team_id=? AND publisher_id=?',[$id,$brand]);
            } else sql('INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,?) ON DUPLICATE KEY UPDATE role=VALUES(role)',[$id,$brand,$role]);
        } else fail('Unknown team action.',404);
        audit('organization.team_'.$action,['organization'=>(int)$org['id'],'team'=>$id,'member'=>(int)($d['user_id']??0)],$uid);
        return ['ok'=>true,'id'=>$id];
    });
}
