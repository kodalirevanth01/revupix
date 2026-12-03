<?php
declare(strict_types=1);
// Pure PHP/OpenSSL: no real configuration, database, filesystem writes or network requests.
if (PHP_SAPI!=='cli') exit(1);
class AppError extends RuntimeException {}
function fail(string $message,int $code=400): never { throw new AppError($message,$code); }
require __DIR__.'/../app/cloud-backup.php';
$checks=0;
function cloud_backup_check(bool $condition,string $label): void {
    global $checks;if (!$condition) throw new RuntimeException('FAIL '.$label);$checks++;echo 'PASS '.$label."\n";
}
function cloud_backup_denied(callable $operation,string $label): void {
    try { $operation(); } catch (AppError $error) { cloud_backup_check($error->getCode()===409,$label);return; }
    throw new RuntimeException('FAIL '.$label.' was allowed');
}
$oldHex=bin2hex(random_bytes(32));$backupHex=bin2hex(random_bytes(32));
$liveCredentials=['fixture'=>bin2hex(random_bytes(24))];$oldCredentials=['fixture'=>bin2hex(random_bytes(24))];
$profile=['id'=>1,'provider'=>'s3','bucket'=>'isolated-example-bucket','region'=>'ap-south-1','prefix'=>'revupix','enabled'=>1,'verified_at'=>'2026-01-01 00:00:00'];
$currentProfile=$profile+['credentials_enc'=>cloud_backup_encrypt($liveCredentials,cloud_backup_key($oldHex))];
$savedProfile=$profile+['credentials_enc'=>cloud_backup_encrypt($oldCredentials,cloud_backup_key($backupHex))];
$object=['id'=>1,'profile_id'=>1,'user_id'=>4,'resource_id'=>8,'engine'=>'brand','variant'=>'source','source_version'=>str_repeat('a',64),
    'object_key'=>'revupix/accounts/4/brand/8/source/immutable-fixture','status'=>'ready','remote_version'=>'version-current',
    'sha256'=>str_repeat('b',64),'bytes'=>64,'mime'=>'image/png','attempts'=>0,'synced_at'=>'2026-01-01 00:00:00'];
$reconcile=static fn(array $current,array $saved,bool $media=true,array $currentProfiles=[],array $savedProfiles=[])=>
    cloud_backup_reconcile($currentProfiles?:[$currentProfile],$current,$savedProfiles?:[$savedProfile],$saved,$oldHex,$backupHex,$media);

$result=$reconcile([$object],[$object]);$newProfile=$result['profiles'][0];$newObject=$result['objects'][0];
cloud_backup_check($newProfile['enabled']===0&&$newProfile['verified_at']===null,'Restored cloud profiles require explicit owner revalidation');
cloud_backup_check(cloud_backup_credentials($newProfile['credentials_enc'],cloud_backup_key($backupHex))===$liveCredentials,'Current rotated credentials are preserved under the restored application key');
cloud_backup_check($newProfile['credentials_enc']!==$currentProfile['credentials_enc'],'Credential preservation generates fresh authenticated ciphertext');
cloud_backup_check($newObject['status']==='queued'&&$newObject['synced_at']===null,'Historical ready status is not treated as proof of remote availability');
cloud_backup_check($newObject['object_key']===$object['object_key']&&$newObject['remote_version']===$object['remote_version'],'Matching immutable object keys and remote cleanup versions are retained');
cloud_backup_check($result['summary']['credentials_preserved']===1&&$result['summary']['objects_requeued']===1,'Restore summary records credential preservation and verification work without secrets');
cloud_backup_check(!str_contains(json_encode($result['summary']),$liveCredentials['fixture']),'Restore report contains no credential values');

$extra=array_replace($object,['id'=>2,'resource_id'=>9,'object_key'=>'revupix/accounts/4/brand/9/source/later-object']);
cloud_backup_denied(fn()=>$reconcile([$object,$extra],[$object]),'An older backup cannot discard a newer remote object record');
cloud_backup_denied(fn()=>$reconcile([$object],[array_replace($object,['object_key'=>'another-object'])]),'A restore cannot replace a live immutable key');
cloud_backup_denied(fn()=>$reconcile([$object],[array_replace($object,['user_id'=>5])]),'A restore cannot change ownership of a tracked remote object');
cloud_backup_denied(fn()=>$reconcile([$object],[array_replace($object,['source_version'=>str_repeat('c',64)])]),'A restore cannot map a live key to another source version');
cloud_backup_denied(fn()=>$reconcile([$object],[$object],true,[$currentProfile],[array_replace($savedProfile,['bucket'=>'different-example-bucket'])]),'Profile location changes cannot orphan a live cloud object');
cloud_backup_denied(fn()=>$reconcile([$object],[$object],false),'Metadata-only cloud recovery is refused before media records can expire');
cloud_backup_denied(fn()=>$reconcile([],[$object],false),'A metadata-only snapshot cannot introduce historical cloud-only records');

$pending=array_replace($object,['status'=>'delete_pending','remote_version'=>'latest-deletion-version']);
$pendingResult=$reconcile([$pending],[$object])['objects'][0];
cloud_backup_check($pendingResult['status']==='delete_pending'&&$pendingResult['remote_version']==='latest-deletion-version','Existing intended deletion work preserves its current remote version');
$historicalPending=$reconcile([],[$pending])['objects'][0];
cloud_backup_check($historicalPending['status']==='queued','Historical pending deletion does not introduce automatic deletion work');
$knownDeleted=$reconcile([array_replace($object,['status'=>'deleted'])],[$object])['objects'][0];
cloud_backup_check($knownDeleted['status']==='deleted','A snapshot cannot resurrect an object known to have been deleted since backup');
$unknown=$reconcile([],[$object]);
cloud_backup_check($unknown['objects'][0]['status']==='queued'&&cloud_backup_credentials($unknown['profiles'][0]['credentials_enc'],cloud_backup_key($backupHex))===$liveCredentials,'A historical object still requires verification when no current object record exists');
$oldOnly=cloud_backup_reconcile([],[],[$savedProfile],[$object],$oldHex,$backupHex,true);
cloud_backup_check(cloud_backup_credentials($oldOnly['profiles'][0]['credentials_enc'],cloud_backup_key($backupHex))===$oldCredentials,'Historical credentials remain readable when no compatible current profile exists');
cloud_backup_denied(fn()=>cloud_backup_reconcile([$currentProfile],[$object],[$savedProfile],[$object],bin2hex(random_bytes(32)),$backupHex,true),'A wrong current key fails before credential preservation');
cloud_backup_check(cloud_backup_reconcile([],[],[],[],$oldHex,$backupHex,false)['objects']===[],'Local-only metadata backups have no cloud recovery dependency');
echo "PASS $checks cloud backup reconciliation contracts. No provider request was made.\n";
