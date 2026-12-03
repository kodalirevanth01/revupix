<?php
declare(strict_types=1);
// Run only against a separately installed disposable copy. Never target the hosted database.
if (PHP_SAPI!=='cli' || getenv('WORKSPACE_TEST_ALLOW')!=='1') {
    exit("Set WORKSPACE_TEST_ALLOW=1 and configure a disposable revupix_workspace_test_<8 hex> database.\n");
}
require_once __DIR__.'/../app/billing.php';
require_once __DIR__.'/../app/experience.php';
require_once __DIR__.'/../app/organizations.php';
require_once __DIR__.'/../app/ownership-v9.php';
$database=(string)sql('SELECT DATABASE()')->fetchColumn();
if (!preg_match('/^revupix_workspace_test_[0-9a-f]{8}$/D',$database)) throw new RuntimeException('Refusing to mutate a non-disposable workspace test database.');
require __DIR__.'/../bin/migrate-workspaces.php';
$before=(int)sql('SELECT COUNT(*) FROM users')->fetchColumn();
require __DIR__.'/../bin/migrate-workspaces.php';
if ((int)sql('SELECT COUNT(*) FROM users')->fetchColumn()!==$before) throw new RuntimeException('Migration changed existing account count.');

$checks=0;$tag=bin2hex(random_bytes(5));$fixtureUsers=[];
function workspace_check(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    $checks++; echo 'PASS '.$label."\n";
}
function workspace_denied(callable $action,string $label,?int $code=null): void {
    try { $action(); } catch (AppError $e) { workspace_check($code===null || $e->getCode()===$code,$label); return; }
    throw new RuntimeException('FAIL: '.$label.' was allowed');
}
function workspace_fixture(string $name): int {
    global $tag,$fixtureUsers;
    sql("INSERT INTO users(name,email,password,role,email_verified_at) VALUES(?,?,?,'user',UTC_TIMESTAMP())",[$name,$name.'-'.$tag.'@example.test',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT)]);
    $id=(int)db()->lastInsertId();$fixtureUsers[]=$id;return $id;
}
function workspace_fixture_email(int $id): string { return (string)sql('SELECT email FROM users WHERE id=?',[$id])->fetchColumn(); }
function workspace_invite_token(array $invite): string { return substr((string)parse_url($invite['url'],PHP_URL_FRAGMENT),strlen('invite/')); }

// One outer transaction makes the domain fixtures fully reversible. Migration checks above run before it.
db()->beginTransaction();
try {
    $owner=workspace_fixture('owner');$member=workspace_fixture('member');$other=workspace_fixture('other');$outsider=workspace_fixture('outsider');$second=workspace_fixture('second');
    workspace_check(workspaces_schema_ready(true),'The full workspace schema is ready after two migration runs');
    workspace_save_profile($owner,['full_name'=>'Studio Owner','display_name'=>'Personal Studio','timezone'=>'Asia/Kolkata']);
    workspace_check(workspace_profile($owner)['onboarding_completed'] && workspace_profile($owner)['display_name']==='Personal Studio','Creator setup persists identity, timezone and completion');
    workspace_denied(fn()=>workspace_save_profile($member,['timezone'=>'Not/AZone']),'Unknown timezone is rejected',400);
    $created=organization_create($owner,['name'=>'Creative House '.$tag,'legal_name'=>'Creative House Pvt Ltd','website'=>'https://example.test/about','country'=>'India','timezone'=>'Asia/Kolkata','billing_email'=>'billing@example.test']);
    $org=$created['id'];$general=$created['team_id'];
    $state=organization_state($owner);
    workspace_check($state['organization']['current_role']==='owner' && $state['seats']['limit']===5 && $state['seats']['available']===4,'Organization has an owner and five collaboration seats');
    workspace_check(count($state['teams'])===1 && $state['teams'][0]['name']==='General' && count($state['teams'][0]['members'])===1,'Organization creation includes a real shared General team');
    workspace_check(!account_plan($owner)['paid'],'Free organization setup does not grant paid rendering entitlement');
    refresh_entitlement($owner,$org);
    workspace_check(organization_state($owner)['seats']['limit']===5,'New starter seats survive entitlement reconciliation without paid coverage');
    workspace_check(!array_key_exists('billing_email',public_account($owner)['organization']),'Common account projections do not expose private organization billing contact');
    workspace_denied(fn()=>organization_create($owner,['name'=>'Duplicate']),'A current member cannot create a second organization',409);
    workspace_denied(fn()=>workspace_save_profile($owner,['display_name'=>'Personal']),'An organization owner cannot silently become a creator',409);
    organization_update($owner,['name'=>'Renamed '.$tag,'description'=>'A production studio']);
    workspace_check(organization_state($owner)['organization']['name']==='Renamed '.$tag,'Organization profile can be updated');
    workspace_denied(fn()=>organization_update($outsider,['name'=>'Bad']),'An unrelated account cannot edit an organization',404);
    workspace_denied(fn()=>organization_invite($owner,['email'=>'not-an-email']),'Malformed invitation email is rejected',400);

    $invite=organization_invite($owner,['email'=>workspace_fixture_email($member),'role'=>'member']);
    $oldToken=workspace_invite_token($invite);
    $renewed=organization_invite($owner,['id'=>$invite['id']],true);
    $token=workspace_invite_token($renewed);
    workspace_check(organization_state($owner)['seats']['pending']===1,'Renewing an invitation reserves one seat and invalidates the old link');
    workspace_denied(fn()=>organization_accept_invitation($member,['token'=>$oldToken]),'A replaced invitation token cannot be used',400);
    workspace_denied(fn()=>organization_accept_invitation($outsider,['token'=>$token]),'An invitation can only be accepted by the invited email',400);
    workspace_check(organization_invitation_preview($member,$token)['organization']['id']==$org,'Invitation preview identifies the intended organization');
    organization_accept_invitation($member,['token'=>$token]);
    $state=organization_state($member);
    workspace_check($state['current_role']==='member' && !$state['permissions']['manage'] && $state['invitations']===[],'Ordinary members cannot inspect invitation administration');
    workspace_check($state['teams'][0]['current_role']==='editor','An accepted teammate joins the General creative team as editor');
    workspace_denied(fn()=>organization_invite($member,['email'=>workspace_fixture_email($other)]),'Members cannot invite others',403);
    workspace_denied(fn()=>organization_remove_member($owner,['id'=>$owner]),'The organization owner cannot be removed',409);
    workspace_denied(fn()=>organization_remove_member($owner,[],true),'The organization owner cannot leave without transferring ownership',409);
    organization_member_role($owner,['id'=>$member,'role'=>'admin']);
    workspace_check(organization_state($member)['permissions']['manage'],'Owners can grant organization administrator role');
    workspace_denied(fn()=>organization_invite($member,['email'=>workspace_fixture_email($other),'role'=>'admin']),'Administrators cannot grant more administrator roles',403);
    $invite2=organization_invite($member,['email'=>workspace_fixture_email($other)]);
    organization_revoke_invitation($member,['id'=>$invite2['id']]);
    workspace_denied(fn()=>organization_accept_invitation($other,['token'=>workspace_invite_token($invite2)]),'Revoked invitations cannot be accepted',400);
    workspace_check(organization_state($owner)['seats']['pending']===0,'Revoking invitations releases their reserved seats');

    // Pending invitations count towards the future subscription seat capacity too.
    sql('UPDATE organizations SET seat_limit=3 WHERE id=?',[$org]);
    $reserved=organization_invite($owner,['email'=>workspace_fixture_email($other)]);
    workspace_denied(fn()=>organization_invite($owner,['email'=>workspace_fixture_email($outsider)]),'Pending invitations prevent overbooking the final seat',409);
    organization_accept_invitation($other,['token'=>workspace_invite_token($reserved)]);
    workspace_check(organization_state($owner)['seats']['available']===0,'Accepting a reserved seat keeps capacity consistent');
    organization_member_role($owner,['id'=>$member,'role'=>'member']);
    $team=organization_team($owner,['name'=>'Editing '.$tag,'description'=>'Editors only'],'create')['id'];
    organization_team($owner,['team_id'=>$team,'user_id'=>$member,'role'=>'reviewer'],'member');
    workspace_denied(fn()=>organization_team($member,['id'=>$team,'name'=>'Nope'],'update'),'Reviewers cannot edit team settings',403);
    organization_team($owner,['team_id'=>$team,'user_id'=>$member,'role'=>'manager'],'member');
    organization_team($member,['id'=>$team,'name'=>'Review Team '.$tag],'update');
    workspace_denied(fn()=>organization_team($member,['id'=>$team],'archive'),'Creative managers cannot archive organization teams without organization admin role',403);
    organization_team($owner,['id'=>$team],'archive');
    workspace_denied(fn()=>organization_team($owner,['team_id'=>$team,'user_id'=>$member,'role'=>'editor'],'member'),'Archived team membership cannot be edited',409);
    organization_team($owner,['id'=>$team],'restore');
    workspace_check(!array_values(array_filter(organization_state($owner)['teams'],fn($t)=>(int)$t['id']===$team))[0]['archived_at'],'Archived teams can be restored without deleting records');

    $another=organization_create($second,['name'=>'Other Company '.$tag]);
    workspace_denied(fn()=>organization_team($owner,['team_id'=>$another['team_id'],'user_id'=>$member,'role'=>'editor'],'member'),'Cross-organization team ids cannot be managed',404);
    workspace_denied(fn()=>organization_team($owner,['team_id'=>$team,'user_id'=>$second,'role'=>'editor'],'member'),'Users from another organization cannot be added to a team',404);

    $memberBrand=suite_profile($member);$ownerBrand=suite_profile($owner);
    sql('INSERT INTO brand_teams(owner_id,name) VALUES(?,?)',[$ownerBrand,'Independent '.$tag]);$independent=(int)db()->lastInsertId();
    sql("INSERT INTO brand_team_members(team_id,user_id,role) VALUES(?,?,'editor')",[$independent,$memberBrand]);
    sql("INSERT INTO brand_team_publications(team_id,publisher_id,folder,name,kind,definition) VALUES(?,?,'General','Shared fixture','brand','{}')",[$general,$memberBrand]);$publication=(int)db()->lastInsertId();
    organization_remove_member($owner,['id'=>$member]);
    workspace_check(organization_state($member)['organization']===null && workspace_profile($member)['workspace_type']==='creator','Removing a teammate restores their personal workspace');
    workspace_check((bool)sql('SELECT user_id FROM brand_team_members WHERE team_id=? AND user_id=?',[$independent,$memberBrand])->fetch(),'Organization removal preserves independent creative memberships');
    workspace_check(!sql('SELECT m.user_id FROM brand_team_members m JOIN brand_teams t ON t.id=m.team_id WHERE t.org_id=? AND m.user_id=?',[$org,$memberBrand])->fetch(),'Organization removal revokes access to all linked creative teams');
    workspace_check((bool)sql('SELECT revoked_at FROM brand_team_publications WHERE id=?',[$publication])->fetchColumn(),'Departed member publications are unpublished without deleting their records');
    workspace_check((bool)sql('SELECT id FROM users WHERE id=?',[$member])->fetch(),'Removing membership preserves the user account');

    $personalPlan=(int)sql("SELECT id FROM plans WHERE kind='personal' LIMIT 1")->fetchColumn();
    sql("INSERT INTO subscriptions(user_id,plan_id,provider,provider_id,status) VALUES(?,?,'stripe',?,'active')",[$member,$personalPlan,'sub_workspace_'.$tag]);
    $paidInvite=organization_invite($owner,['email'=>workspace_fixture_email($member)]);
    workspace_denied(fn()=>organization_accept_invitation($member,['token'=>workspace_invite_token($paidInvite)]),'Joining with personal billing requires explicit acknowledgement',409);
    organization_accept_invitation($member,['token'=>workspace_invite_token($paidInvite),'acknowledge_personal_billing'=>true]);
    workspace_check((int)sql('SELECT org_id FROM users WHERE id=?',[$member])->fetchColumn()===$org,'Acknowledged personal billing permits membership without cancelling billing');

    // Low-level ownership acceptance owns its own transaction, so verify the role invariants in a committed fixture in a separate run.
    workspace_check(count(organization_state($owner)['activity'])>0,'Organization lifecycle changes produce audit activity');
    echo "ALL $checks WORKSPACE DOMAIN CHECKS PASSED\n";
} finally {
    if (db()->inTransaction()) db()->rollBack();
}
