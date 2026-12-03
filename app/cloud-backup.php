<?php
declare(strict_types=1);
require_once __DIR__.'/cloud-storage.php';

function cloud_backup_key(string $hex): string {
    $hex=trim($hex);
    if (!preg_match('/^[a-f0-9]{64}$/iD',$hex)) fail('The cloud restore encryption key is invalid.');
    return hex2bin($hex);
}
function cloud_backup_credentials(string $encrypted,string $key): array {
    $bytes=base64_decode($encrypted,true);
    if ($bytes===false || strlen($bytes)<29) fail('Cloud credentials in this restore cannot be read.',409);
    $plain=openssl_decrypt(substr($bytes,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16));
    $credentials=$plain===false?null:json_decode($plain,true);
    if (!is_array($credentials)) fail('Cloud credentials cannot be authenticated with the matching application key.',409);
    return $credentials;
}
function cloud_backup_encrypt(array $credentials,string $key): string {
    $nonce=random_bytes(12);$tag='';
    $cipher=openssl_encrypt(json_encode($credentials,JSON_THROW_ON_ERROR),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag);
    if (!is_string($cipher) || strlen($tag)!==16) throw new RuntimeException('Could not protect cloud credentials for this restore.');
    return base64_encode($nonce.$tag.$cipher);
}
function cloud_backup_index(array $rows,string $label): array {
    $indexed=[];
    foreach ($rows as $row) {
        if (!is_array($row) || empty($row['id']) || (int)$row['id']<1 || isset($indexed[(int)$row['id']])) fail('Invalid or duplicate '.$label.' identifiers in the cloud restore.');
        $indexed[(int)$row['id']]=$row;
    }
    return $indexed;
}
function cloud_backup_profile_identity(array $profile): string {
    $identity=[];
    foreach (['provider','bucket','region','prefix'] as $field) {
        if (!array_key_exists($field,$profile)) fail('Incomplete storage profile in the cloud restore.');
        $identity[]=(string)$profile[$field];
    }
    return json_encode($identity,JSON_THROW_ON_ERROR);
}
function cloud_backup_object_identity(array $object): string {
    $identity=[];
    foreach (['id','profile_id','user_id','resource_id'] as $field) {
        if (!isset($object[$field]) || (int)$object[$field]<1) fail('Incomplete object identity in the cloud restore.');
        $identity[]=(int)$object[$field];
    }
    foreach (['engine','variant','source_version','object_key'] as $field) {
        if (!isset($object[$field]) || !is_string($object[$field]) || $object[$field]==='') fail('Incomplete object identity in the cloud restore.');
        $identity[]=$object[$field];
    }
    return json_encode($identity,JSON_THROW_ON_ERROR);
}

/** Pure reconciliation: no database writes, filesystem changes or provider requests. */
function cloud_backup_reconcile(array $currentProfiles,array $currentObjects,array $savedProfiles,array $savedObjects,string $currentKeyHex,string $backupKeyHex,bool $withMedia): array {
    $currentKey=cloud_backup_key($currentKeyHex);$backupKey=cloud_backup_key($backupKeyHex);
    $currentProfiles=cloud_backup_index($currentProfiles,'current profile');$currentObjects=cloud_backup_index($currentObjects,'current object');
    $savedProfiles=cloud_backup_index($savedProfiles,'backup profile');$savedObjects=cloud_backup_index($savedObjects,'backup object');
    foreach ($savedObjects as $object) {
        cloud_backup_object_identity($object);
        if (!isset($savedProfiles[(int)$object['profile_id']])) fail('A cloud object has no matching backup storage profile.');
        if (!$withMedia && ($object['status']??'')!=='deleted') fail('This cloud-connected backup must include media. A metadata-only export cannot recover cloud files; restore a backup containing the media.',409);
    }
    // Refuse before any destructive work. An older catalog must not erase the
    // only record needed to clean up an object uploaded after that snapshot.
    foreach ($currentObjects as $id=>$object) {
        if (($object['status']??'')==='deleted') continue;
        $profileId=(int)($object['profile_id']??0);$saved=$savedObjects[$id]??null;
        if (!$saved || !isset($currentProfiles[$profileId],$savedProfiles[$profileId])
            || cloud_backup_profile_identity($currentProfiles[$profileId])!==cloud_backup_profile_identity($savedProfiles[$profileId])
            || cloud_backup_object_identity($object)!==cloud_backup_object_identity($saved)) {
            fail('This backup would discard current cloud object records or change their storage identities. Use a newer backup containing the current cloud catalog, or restore into a separate isolated installation.',409);
        }
        if (!$withMedia) fail('Current cloud files require a restore containing media. Metadata-only recovery would expire their original records.',409);
    }
    $preserved=0;$queued=0;$pending=0;
    foreach ($savedProfiles as $id=>&$profile) {
        $current=$currentProfiles[$id]??null;
        $compatible=$current && cloud_backup_profile_identity($current)===cloud_backup_profile_identity($profile);
        // Credentials can have been rotated since backup creation. Preserve the
        // current pair, encrypted for the key that the restore will install.
        $credentials=cloud_backup_credentials((string)($compatible?$current['credentials_enc']:$profile['credentials_enc']),$compatible?$currentKey:$backupKey);
        $profile['credentials_enc']=cloud_backup_encrypt($credentials,$backupKey);
        $profile['enabled']=0;$profile['verified_at']=null;
        $profile['last_test_error']='Backup restored. Enable and test this connection, then activate it to resume cloud storage.';
        if ($compatible) $preserved++;
    } unset($profile);
    foreach ($savedObjects as $id=>&$object) {
        $current=$currentObjects[$id]??null;$profileId=(int)$object['profile_id'];
        $compatible=$current && isset($currentProfiles[$profileId])
            && cloud_backup_profile_identity($currentProfiles[$profileId])===cloud_backup_profile_identity($savedProfiles[$profileId])
            && cloud_backup_object_identity($current)===cloud_backup_object_identity($object);
        // Keep the newest cleanup/version metadata for a matching identity.
        // A historical snapshot must not resurrect a known deleted object.
        if ($compatible) $object=$current;
        $state=(string)($object['status']??'');
        if ($compatible && in_array($state,['delete_pending','deleting','delete_failed'],true)) {
            $object['status']=$state==='deleting'?'delete_pending':$state;$pending++;
        } elseif ($state!=='deleted') {
            // The worker must verify or upload the restored local bytes before
            // declaring this object ready. No remote availability is assumed.
            $object['status']='queued';$object['attempts']=0;$object['synced_at']=null;
            $object['lifecycle_checked_at']=null;$object['available_at']=gmdate('Y-m-d H:i:s');
            $object['last_error']='Waiting for the owner to revalidate cloud storage after a backup restore.';$queued++;
        }
    } unset($object);
    return ['profiles'=>array_values($savedProfiles),'objects'=>array_values($savedObjects),
        'summary'=>['profiles'=>count($savedProfiles),'credentials_preserved'=>$preserved,'objects_requeued'=>$queued,'existing_deletions_preserved'=>$pending]];
}

/** Call under suite_backup_guard, before staging file copies or deleting rows. */
function cloud_backup_prepare_restore(array $dump,string $backupKeyHex): array {
    cloud_storage_require_schema();
    if (!isset($dump['tables']['cloud_storage_profiles'],$dump['tables']['cloud_storage_objects'],$dump['tables']['settings'])) fail('This backup does not contain the complete cloud storage catalog.');
    $result=cloud_backup_reconcile(
        cloud_storage_sql('SELECT * FROM cloud_storage_profiles ORDER BY id')->fetchAll(),
        cloud_storage_sql('SELECT * FROM cloud_storage_objects ORDER BY id')->fetchAll(),
        $dump['tables']['cloud_storage_profiles'],$dump['tables']['cloud_storage_objects'],
        (string)file_get_contents(cloud_storage_root().'/config/app.key'),$backupKeyHex,!empty($dump['with_media'])
    );
    $dump['tables']['cloud_storage_profiles']=$result['profiles'];$dump['tables']['cloud_storage_objects']=$result['objects'];
    $overrides=['cloud_storage_profile_id'=>0,'cloud_storage_restore_pending'=>(bool)($result['profiles']||$result['objects']),'cloud_storage_worker_heartbeat'=>0,
        'cloud_storage_restore_report'=>$result['summary']+['restored_at'=>gmdate('Y-m-d H:i:s')]];
    foreach (['cleanup_source','cleanup_output','brand_source','brand_output'] as $cursor) $overrides['cloud_storage_cursor_'.$cursor]=0;
    $settings=[];
    foreach ($dump['tables']['settings'] as $setting) if (!array_key_exists((string)($setting['name']??''),$overrides)) $settings[]=$setting;
    foreach ($overrides as $name=>$value) $settings[]=['name'=>$name,'value_json'=>json_encode($value,JSON_THROW_ON_ERROR)];
    $dump['tables']['settings']=$settings;return $dump;
}
