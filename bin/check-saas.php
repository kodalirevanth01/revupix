<?php
declare(strict_types=1);
/** Read-only checks on the configured installation; no account, settings or provider mutations. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/billing.php';
require_once __DIR__.'/../app/organizations.php';
require_once __DIR__.'/../app/saas-auth.php';
require_once __DIR__.'/../app/cloud-storage.php';
require_once __DIR__.'/../app/hosting-schema.php';
$checks=[];
$add=static function(string $label,bool $pass,string $detail,bool $optional=false)use(&$checks):void{
    $checks[]=['check'=>$label,'passed'=>$pass,'detail'=>$detail,'optional'=>$optional];
};
try{
    $version=(string)sql('SELECT VERSION()')->fetchColumn();
    preg_match('/(?:5\.5\.5-)?([0-9]+\.[0-9]+(?:\.[0-9]+)?)/',$version,$match);
    $minimum=str_contains(strtolower($version),'mariadb')?'10.3.0':'8.0.0';
    $add('Database version',isset($match[1])&&version_compare($match[1],$minimum,'>='),$version);
    $add('Complete application schema',hosting_schema_ready(),'Checks existing and additive table/column markers.');
    $add('Creator and organization schema',workspaces_schema_ready(true),'Required workspace fields and version.');
    $saas=saas_schema_ready(true);$add('SaaS owner schema',$saas,'Temporary-password controls and complimentary grants.');
    $cloud=cloud_storage_ready(true);$add('Cloud storage schema',$cloud,'Required cloud fields, unique keys and queue indexes.');
    $owners=(int)sql("SELECT COUNT(*) FROM users WHERE active=1 AND role='admin' AND is_owner=1")->fetchColumn();
    $add('Active SaaS owner',$owners===1,$owners.' active SaaS owner accounts found.');
    if($saas){
        $invalid=(int)sql("SELECT COUNT(*) FROM saas_grants WHERE target_type NOT IN ('user','organization') OR seats<1 OR concurrency_limit<1 OR concurrency_limit>16 OR storage_bytes<1 OR (unlimited=0 AND video_limit IS NULL) OR (expires_at IS NOT NULL AND expires_at<=starts_at)")->fetchColumn();
        $add('Grant data shape',$invalid===0,$invalid.' invalid grant records found.');
        $stranded=(int)sql("SELECT COUNT(*) FROM users u JOIN organizations o ON o.id=u.org_id WHERE u.org_role NOT IN ('admin','member')")->fetchColumn();
        $add('Organization role boundaries',$stranded===0,$stranded.' invalid organization roles found.');
    }
    if($cloud){
        $pending=(int)sql("SELECT COUNT(*) FROM cloud_storage_objects WHERE status IN ('failed','delete_failed')")->fetchColumn();
        $add('Cloud transfer failures',$pending===0,$pending.' failed remote operations. Review them in Owner workspace → Cloud storage.');
        $add('Cloud restore hold',!(bool)setting('cloud_storage_restore_pending',false),'After a restore, retest and activate the intended private profile before resuming cloud work.');
    }
    $health=runtime_health();
    foreach(['cleanup'=>'Cleanup engine','branding'=>'Branding engine','supervisor'=>'Supervisor']as $key=>$label)$add($label,(bool)$health[$key]['online'],$health[$key]['online']?'Current heartbeat.':'Start the unified worker and rerun this check.');
    foreach(runtime_requirements()as $check)$add($check['label'],(bool)$check['ready'],$check['ready']?'Configured. Confirm with an actual export.':'Host configuration is required.',(bool)($check['optional']??false));
    $add('SMTP configuration',setting('mail_mode')==='smtp'&&secret('smtp_password')!=='','Configuration only; this command sends no email.',true);
    $add('Public HTTPS URL',str_starts_with((string)setting('public_url'),'https://')&&(bool)setting('force_https'),'Configure the production URL and HTTPS policy from Owner workspace → Site settings.');
    if(in_array('--json',$argv,true))echo json_encode(['checked_at'=>gmdate('c'),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
    else foreach($checks as $check)echo($check['passed']?'PASS':($check['optional']?'OPTIONAL':'CHECK')).' '.$check['check'].' — '.$check['detail']."\n";
    exit(count(array_filter($checks,static fn(array $row):bool=>!$row['passed']&&!$row['optional']))?1:0);
}catch(Throwable $error){
    fwrite(STDERR,"Checks could not finish. Verify the existing database connection, PHP extensions and schema. No data was changed.\n");
    error_log('SaaS deployment check: '.get_class($error));exit(2);
}
