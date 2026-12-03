<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/unified-db.php';
require_once __DIR__.'/schema-indexes.php';
final class HostingSchemaError extends RuntimeException {}

// The four original signatures distinguish Revupix from another application's users/media tables.
function hosting_schema_groups(): array {
    return [
        'core' => ['users','batches','media','login_attempts'],
        'v2' => ['settings','plans','organizations','invitations','presets','jobs','usage_counters',
            'usage_reservations','subscriptions','webhook_events','audit_log','api_tokens',
            'account_tokens','watched_folders','watched_imports','backups'],
        'v6' => ['notifications','support_tickets','support_messages','billing_invoices'],
        'v7' => [...array_map(static fn(string $table): string => 'brand_'.$table, brand_tables()),
            'suite_accounts','suite_transfers','suite_identity'],
        'v8' => ['suite_video_lifecycle','workflows','workflow_runs','account_requests','processing_attempts'],
        'finish' => ['erasure_jobs','ownership_transfers','billing_changes'],
        'workspaces' => ['users','organizations','invitations','brand_teams','brand_team_publications'],
        'saas' => ['users','organizations','saas_grants'],
        'cloud' => ['cloud_storage_profiles','cloud_storage_objects'],
    ];
}

function hosting_installed_objects(?PDO $connection = null): array {
    return ($connection ?? db())->query('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function hosting_settings_versions(): array {
    return array_map(static fn($value): int => (int)json_decode((string)$value,true), sql("SELECT name,value_json FROM settings WHERE name IN
        ('schema_version','suite_version','product_version','release_85_schema','workspace_schema_version','saas_schema_version','cloud_storage_schema_version')")->fetchAll(PDO::FETCH_KEY_PAIR));
}

function hosting_versions_supported(array $versions): bool {
    foreach (['schema_version'=>6,'suite_version'=>7,'product_version'=>8,'release_85_schema'=>1,
        'workspace_schema_version'=>1,'saas_schema_version'=>1,'cloud_storage_schema_version'=>1] as $name=>$maximum) {
        if (($versions[$name]??0)>$maximum) return false;
    }
    return true;
}

// A version setting may have been restored independently of its tables or columns.
function hosting_pending_stages(array $objects,array $groups,array $versions): array {
    $versionsNeeded = ['v2'=>['schema_version',2], 'v6'=>['schema_version',6],
        'v7'=>['suite_version',7], 'v8'=>['product_version',8], 'finish'=>['release_85_schema',1],
        'workspaces'=>['workspace_schema_version',1], 'saas'=>['saas_schema_version',1], 'cloud'=>['cloud_storage_schema_version',1]];
    $pending = [];
    foreach ($groups as $stage=>$tables) {
        $pending[$stage] = (bool)array_diff($tables,array_keys($objects));
        if (isset($versionsNeeded[$stage])) {
            [$name,$minimum] = $versionsNeeded[$stage];
            $pending[$stage] = $pending[$stage] || ($versions[$name] ?? 0) < $minimum;
        }
    }
    if (!$objects) return $pending;
    $columns = [];
    foreach (sql("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND
        TABLE_NAME IN ('users','organizations','invitations','brand_teams','brand_team_publications','subscriptions','media','brand_jobs','suite_transfers','suite_video_lifecycle','billing_changes','workflow_runs','saas_grants','cloud_storage_profiles','cloud_storage_objects')")->fetchAll(PDO::FETCH_NUM) as [$table,$field]) {
        $columns[$table.'.'.$field] = true;
    }
    foreach ([
        'v2'=>['users.created_ip','subscriptions.checkout_url','media.charge_key'],
        'v6'=>['media.health_json','media.processing_json','media.upload_touched_at','users.manual_plan_until','users.mfa_secret'],
        'v7'=>['suite_transfers.source_token','brand_jobs.suite_notified'],
        'v8'=>['users.is_owner','suite_video_lifecycle.sequence','media.content_identity'],
        'finish'=>['users.free_ip_exempt','users.retention_grace_until','billing_changes.replacement_subscription','workflow_runs.retry_count'],
        'workspaces'=>['users.workspace_type','users.display_name','users.timezone','users.onboarding_completed_at','users.org_role',
            'organizations.legal_name','organizations.website','organizations.industry','organizations.country','organizations.timezone',
            'organizations.description','organizations.billing_email','organizations.updated_at','organizations.starter_seats','invitations.role','invitations.invited_by',
            'invitations.revoked_at','invitations.accepted_by','invitations.team_id','invitations.team_role','invitations.last_sent_at',
            'brand_teams.org_id','brand_teams.description','brand_teams.is_default','brand_teams.archived_at','brand_teams.created_at','brand_team_publications.revoked_at'],
        'saas'=>['users.force_password_change','users.password_changed_at','users.provisioned_by','users.demo_key','organizations.demo_key','saas_grants.id','saas_grants.target_type','saas_grants.target_id','saas_grants.unlimited','saas_grants.video_limit','saas_grants.seats','saas_grants.concurrency_limit','saas_grants.storage_bytes','saas_grants.max_video_seconds','saas_grants.max_video_dimension','saas_grants.starts_at','saas_grants.expires_at','saas_grants.granted_by','saas_grants.reason','saas_grants.revoked_at','saas_grants.revoked_by','saas_grants.revoke_reason','saas_grants.created_at'],
        'cloud'=>['cloud_storage_profiles.id','cloud_storage_profiles.provider','cloud_storage_profiles.name','cloud_storage_profiles.bucket','cloud_storage_profiles.region','cloud_storage_profiles.prefix','cloud_storage_profiles.credentials_enc','cloud_storage_profiles.enabled','cloud_storage_profiles.verified_at','cloud_storage_profiles.last_test_error','cloud_storage_profiles.created_by','cloud_storage_profiles.created_at','cloud_storage_profiles.updated_at','cloud_storage_objects.id','cloud_storage_objects.profile_id','cloud_storage_objects.user_id','cloud_storage_objects.engine','cloud_storage_objects.resource_id','cloud_storage_objects.variant','cloud_storage_objects.source_version','cloud_storage_objects.object_key','cloud_storage_objects.bytes','cloud_storage_objects.sha256','cloud_storage_objects.remote_version','cloud_storage_objects.mime','cloud_storage_objects.status','cloud_storage_objects.attempts','cloud_storage_objects.available_at','cloud_storage_objects.last_error','cloud_storage_objects.lifecycle_checked_at','cloud_storage_objects.synced_at','cloud_storage_objects.created_at','cloud_storage_objects.updated_at'],
    ] as $stage=>$required) {
        if (array_diff($required,array_keys($columns))) $pending[$stage] = true;
    }
    foreach (schema_index_issues(schema_index_inventory(db())) as $stage=>$issues) {
        if (isset($pending[$stage]) && ($issues['missing']||$issues['conflicts'])) $pending[$stage]=true;
    }
    return $pending;
}

/** Metadata inspection only, including on a database with no application tables. */
function hosting_schema_ready(): bool {
    $objects = hosting_installed_objects();
    foreach (hosting_schema_groups() as $group) {
        if (array_diff($group,array_keys($objects))) return false;
    }
    if ($objects['suite_identity'] !== 'VIEW') return false;
    $versions=hosting_settings_versions();
    if (!hosting_versions_supported($versions)) return false;
    return !in_array(true,hosting_pending_stages($objects,hosting_schema_groups(),$versions),true);
}

/** Validate a proposed connection before the operator's database configuration is written. */
function hosting_validate_database(PDO $connection): void {
    hosting_check_schema_identity($connection,hosting_installed_objects($connection),hosting_schema_groups());
}

function hosting_check_schema_identity(PDO $connection,array $objects, array $groups): void {
    if (!$objects) return;
    $reserved = array_intersect(array_merge(...array_values($groups)), array_keys($objects));
    if (!$reserved) throw new HostingSchemaError('The selected database belongs to another application. Choose your existing Revupix database or an empty database.');
    $columns = [];
    foreach ($connection->query('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_NUM) as [$table,$column]) {
        $columns[$table][$column] = true;
    }
    $signatures = [
        'users'=>['password','session_version','active','role'], 'batches'=>['user_id','mask_json'],
        'media'=>['batch_id','token','expected_bytes'], 'login_attempts'=>['fingerprint','failures','expires_at'],
        'settings'=>['name','value_json'], 'plans'=>['slug','monthly_videos','per_seat'],
        'jobs'=>['media_id','payload_json','max_attempts'], 'notifications'=>['event_key','email_state'],
        'subscriptions'=>['provider_id','period_end','cancel_at_end'], 'backups'=>['token','with_media'],
        'organizations'=>['owner_id','seat_limit'], 'presets'=>['areas_json','options_json'],
    ];
    foreach ($reserved as $table) {
        $type = $table === 'suite_identity' ? 'VIEW' : 'BASE TABLE';
        if ($objects[$table] !== $type || array_diff($signatures[$table] ?? [], array_keys($columns[$table] ?? []))) {
            throw new HostingSchemaError("The selected database has a conflicting $table object. Choose the Revupix database or an empty database.");
        }
    }
    if (!isset($objects['users'])) {
        throw new HostingSchemaError('The selected database already has tables with Revupix names but no Revupix users table. Check the database selection before continuing.');
    }
}

function hosting_prepare_runtime(): void {
    $dirs = ['storage/uploads','storage/outputs','storage/thumbs','storage/tmp','storage/logs',
        'storage/previews','storage/backups/import','storage/mail','storage/tracking','storage/sessions',
        'modules/brand/storage/uploads','modules/brand/storage/exports','modules/brand/storage/tmp',
        'modules/brand/storage/logs'];
    foreach ($dirs as $relative) {
        $dir = ROOT.'/'.$relative;
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new HostingSchemaError("The hosting account cannot create $relative.");
    }
    $objects = hosting_installed_objects();
    foreach (['config/app.key'=>'users','modules/brand/config/auth.key'=>'brand_users'] as $relative=>$table) {
        $path = ROOT.'/'.$relative;
        if (!is_file($path)) {
            $existingAccounts = isset($objects[$table]) && sql("SELECT 1 FROM `$table` LIMIT 1")->fetchColumn()
                && ($table !== 'users' || isset($objects['settings']));
            $encryptedSettings = $table === 'users' && isset($objects['settings']) && sql("SELECT 1 FROM settings
                WHERE name IN ('smtp_password','stripe_secret','stripe_webhook','razorpay_key','razorpay_secret','razorpay_webhook')
                AND LENGTH(JSON_UNQUOTE(value_json))>0 LIMIT 1")->fetchColumn();
            if ($existingAccounts || $encryptedSettings) {
                throw new HostingSchemaError("Restore the original $relative from the existing installation to preserve encrypted account data.");
            }
            $oldMask = umask(0077);
            try {
                $stream = @fopen($path,'xb');
                if (!$stream) throw new HostingSchemaError("The hosting account cannot create $relative.");
                try {
                    if (fwrite($stream,bin2hex(random_bytes(32))) !== 64) throw new HostingSchemaError("Could not save $relative.");
                } catch (Throwable $e) {
                    fclose($stream);
                    @unlink($path);
                    throw $e;
                }
                fclose($stream);
            } finally { umask($oldMask); }
        }
        $key = @file_get_contents($path);
        if ($key === false || !preg_match('/^[0-9a-f]{64}$/iD',trim($key))) throw new HostingSchemaError("Check the existing private key at $relative.");
    }
}

/** Call only after the installation operator has been authenticated by the setup entry point. */
function hosting_prepare_schema(): void {
    $lock = 'revupix-install:'.substr(hash('sha256',(string)sql('SELECT DATABASE()')->fetchColumn()),0,32);
    if ((int)sql('SELECT GET_LOCK(?,15)',[$lock])->fetchColumn() !== 1) throw new HostingSchemaError('Another installation is running. Try again shortly.');
    $maintenanceOwned=false;$runtimeLocks=[];
    try {
        $objects = hosting_installed_objects();
        $groups = hosting_schema_groups();
        hosting_check_schema_identity(db(),$objects,$groups);
        $versions = isset($objects['settings']) ? hosting_settings_versions() : [];
        if (!hosting_versions_supported($versions)) throw new HostingSchemaError('The selected database belongs to a newer application version.');
        $indexConflicts=schema_index_conflicts(schema_index_issues(schema_index_inventory(db())));
        if ($indexConflicts) throw new HostingSchemaError(schema_index_conflict_message($indexConflicts));
        hosting_prepare_runtime();
        if (hosting_schema_ready()) return;
        $database=(string)sql('SELECT DATABASE()')->fetchColumn();
        foreach([$database.'_suite_media','revupix_cloud_'.substr(hash('sha256',$database),0,40),account_maintenance_lock_name()] as $runtimeLock){
            if((int)sql('SELECT GET_LOCK(?,5)',[$runtimeLock])->fetchColumn()!==1)throw new HostingSchemaError('Wait for active processing or connected-service work to finish, then retry the update.');
            $runtimeLocks[]=$runtimeLock;
        }
        foreach(['jobs'=>"status='running'",'brand_jobs'=>"status='processing'",'brand_studio_tasks'=>"status='processing'"]as $table=>$where){
            if(isset($objects[$table])&&(int)sql("SELECT COUNT(*) FROM `$table` WHERE $where")->fetchColumn())throw new HostingSchemaError('Wait for active video jobs to finish before applying the database update.');
        }
        $maintenanceOwned=!is_file(ROOT.'/storage/maintenance');
        if($maintenanceOwned&&file_put_contents(ROOT.'/storage/maintenance','Applying the Revupix SaaS database update.')===false)throw new HostingSchemaError('Cannot protect the installation during the schema update. Check storage permissions.');

        if (!defined('REVUPIX_INTERNAL_MIGRATIONS')) define('REVUPIX_INTERNAL_MIGRATIONS',true);
        $pending = hosting_pending_stages($objects,$groups,$versions);
        ob_start();
        try {
            if ($pending['core']) {
                foreach (explode(';',file_get_contents(ROOT.'/database/schema.sql')) as $statement) {
                    if (trim($statement) !== '') db()->exec($statement);
                }
            }
            // Insert current defaults before running historical migrations. An interrupted install
            // can resume without ever replacing the operator's policies with an older release's defaults.
            db()->exec('CREATE TABLE IF NOT EXISTS settings (name VARCHAR(100) PRIMARY KEY,value_json JSON NOT NULL) ENGINE=InnoDB');
            foreach (['free_videos'=>10,'ip_free_videos'=>10,'retained_videos'=>10,'free_period'=>'day',
                'enforce_ip'=>false,'delete_sources'=>true,'free_max_video_seconds'=>600,'free_max_video_dimension'=>1920,
                'free_max_concurrent'=>1,'paid_retention_unlimited'=>true] as $name=>$value) {
                sql('INSERT IGNORE INTO settings(name,value_json) VALUES(?,?)',[$name,json_encode($value)]);
            }
            foreach (['v2','v6','v7','v8'] as $stage) {
                if ($pending[$stage]) require_once ROOT."/bin/migrate-$stage.php";
            }
            require_once ROOT.'/bin/migrate-finish.php';
            require_once ROOT.'/bin/migrate-workspaces.php';
            require_once ROOT.'/bin/migrate-saas.php';
            require_once ROOT.'/bin/migrate-cloud-storage.php';
            require ROOT.'/bin/migrate-indexes.php';
        } catch (SchemaIndexConflict $exception) {
            throw new HostingSchemaError($exception->getMessage(),0,$exception);
        } finally { ob_end_clean(); }
        if (!hosting_schema_ready()) throw new HostingSchemaError('The database upgrade has not finished. Try again.');
    } finally {
        if($maintenanceOwned)@unlink(ROOT.'/storage/maintenance');
        foreach(array_reverse($runtimeLocks)as $runtimeLock)sql('SELECT RELEASE_LOCK(?)',[$runtimeLock]);
        sql('SELECT RELEASE_LOCK(?)',[$lock]);
    }
}
