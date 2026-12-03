<?php
declare(strict_types=1);
/** Read-only post-deployment checks. This command does not install, reset or seed data. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/billing.php';
require_once __DIR__.'/../app/organizations.php';

$results = [];
try {
    $ready = workspaces_schema_ready(true);
    $results[] = ['check'=>'Workspace schema', 'passed'=>$ready, 'detail'=>$ready?'All required fields are present.':'Run the authenticated browser upgrade or bin/migrate-workspaces.php.'];
    if ($ready) {
        $queries = [
            'Organization owners belong to their organization' => 'SELECT COUNT(*) FROM organizations o LEFT JOIN users u ON u.id=o.owner_id WHERE u.id IS NULL OR u.org_id IS NULL OR u.org_id<>o.id',
            'Organization roles are valid' => "SELECT COUNT(*) FROM users WHERE org_id IS NOT NULL AND org_role NOT IN ('admin','member')",
            'Linked team members belong to the same organization' => 'SELECT COUNT(*) FROM brand_team_members m JOIN brand_teams t ON t.id=m.team_id LEFT JOIN suite_accounts s ON s.brand_user_id=m.user_id LEFT JOIN users u ON u.id=s.user_id WHERE t.org_id IS NOT NULL AND (u.id IS NULL OR u.org_id IS NULL OR u.org_id<>t.org_id)',
            'Linked team owners retain manager access' => "SELECT COUNT(*) FROM brand_teams t LEFT JOIN brand_team_members m ON m.team_id=t.id AND m.user_id=t.owner_id WHERE t.org_id IS NOT NULL AND (m.user_id IS NULL OR m.role<>'manager')",
            'Pending invitation roles are valid' => "SELECT COUNT(*) FROM invitations WHERE used_at IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() AND (role NOT IN ('admin','member') OR team_role NOT IN ('manager','editor','reviewer'))",
        ];
        foreach ($queries as $label=>$query) {
            $count = (int) sql($query)->fetchColumn();
            $results[] = ['check'=>$label, 'passed'=>$count===0, 'detail'=>$count===0?'No inconsistent records.':$count.' records need review; no data was changed.'];
        }
    }
    $health = runtime_health();
    foreach (['cleanup'=>'Cleanup engine','branding'=>'Branding engine'] as $key=>$label) {
        $results[] = ['check'=>$label, 'passed'=>$health[$key]['online'], 'detail'=>$health[$key]['online']?'Current heartbeat received.':'No current heartbeat. Start the worker and repeat the check.', 'configuration'=>true];
    }
    foreach (runtime_requirements() as $check) {
        $results[] = ['check'=>$check['label'], 'passed'=>$check['ready'], 'detail'=>$check['ready']?'Configured; verify with a real media export.':'Hosting configuration needed.', 'configuration'=>true, 'optional'=>$check['optional']??false];
    }
    if (in_array('--json',$argv,true)) echo json_encode(['checked_at'=>gmdate('c'),'checks'=>$results],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
    else foreach ($results as $result) echo ($result['passed']?'PASS':(!empty($result['optional'])?'OPTIONAL':'CHECK')).' '.$result['check'].' — '.$result['detail']."\n";
    exit(count(array_filter($results,static fn(array $row):bool=>!$row['passed']&&empty($row['optional']))) ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR,"The check could not finish. Verify PHP extensions, the existing database connection and installed schema. No data was changed.\n");
    error_log('Workspace deployment check: '.get_class($error));
    exit(2);
}
