<?php
declare(strict_types=1);
// Isolated filesystem contracts: no application configuration, database, media tools or network.
if(PHP_SAPI!=='cli')exit(1);
class AppError extends RuntimeException {}
function fail(string $message,int $code=400): never { throw new AppError($message,$code); }
define('ROOT',sys_get_temp_dir().'/revupix-upload-test-'.bin2hex(random_bytes(8)));
foreach(['uploads','thumbs','tmp']as $directory)if(!mkdir(ROOT.'/storage/'.$directory,0700,true)&&!is_dir(ROOT.'/storage/'.$directory))throw new RuntimeException('Cannot create isolated fixture directory.');
$probeFailure=false;$thumbnailFailure=false;$checks=0;
function media_path(array $media,string $type): string {
    return ROOT.'/storage/'.match($type){'partial'=>'uploads/'.$media['token'].'.part','source'=>'uploads/'.$media['token'].'.media','thumb'=>'thumbs/'.$media['token'].'.jpg',default=>throw new RuntimeException('Unexpected fixture path')};
}
function probe_media(string $path): array {
    global $probeFailure;if($probeFailure)fail('FFprobe is unavailable on this server.',503);
    if(!is_file($path))throw new RuntimeException('Probe received missing bytes.');
    return ['kind'=>'video','mime'=>'video/mp4','width'=>640,'height'=>360,'duration'=>1.0];
}
function thumbnail(array $media,?string $source=null,?string $target=null): void {
    global $thumbnailFailure;
    if(!is_file($source)||is_file(media_path($media,'source')))throw new RuntimeException('Thumbnail ran after source promotion.');
    file_put_contents($target,'fixture-preview');
    if($thumbnailFailure)fail('FFmpeg could not prepare the preview.',503);
}
require __DIR__.'/../app/upload-finalize.php';
function upload_check(bool $condition,string $label): void {global $checks;if(!$condition)throw new RuntimeException('FAIL '.$label);$checks++;echo 'PASS '.$label."\n";}
function upload_fixture(int $id,string $bytes='complete uploaded bytes'): array {
    $media=['id'=>$id,'token'=>bin2hex(random_bytes(16)),'status'=>'uploading','kind'=>null,'expected_bytes'=>strlen($bytes)];
    file_put_contents(media_path($media,'partial'),$bytes);return $media;
}
function upload_denied(callable $operation,int $status,string $label): void {
    try{$operation();}catch(AppError $error){upload_check($error->getCode()===$status,$label);return;}throw new RuntimeException('FAIL '.$label.' was allowed.');
}
try{
    $media=upload_fixture(1);$committed=false;
    $result=finalize_uploaded_media($media,function(array $ready)use(&$committed):void{
        upload_check(is_file(media_path($ready,'source'))&&is_file(media_path($ready,'thumb')),'Both files exist before committing ready metadata');
        upload_check(!is_file(media_path($ready,'partial')),'Complete source is promoted once before commit');
        $committed=true;
    });
    upload_check($committed&&$result['status']==='ready'&&$result['source_bytes']===$media['expected_bytes'],'Ready is returned only after the commit callback succeeds');

    $media=upload_fixture(2);$probeFailure=true;$attempts=0;
    upload_denied(fn()=>finalize_uploaded_media($media,function()use(&$attempts){$attempts++;}),503,'Missing FFprobe is an actionable validation failure');
    upload_check($attempts===0&&file_get_contents(media_path($media,'partial'))==='complete uploaded bytes'&&!is_file(media_path($media,'source')),'Probe failure preserves all resumable bytes and never commits');
    $probeFailure=false;$thumbnailFailure=true;
    upload_denied(fn()=>finalize_uploaded_media($media,function()use(&$attempts){$attempts++;}),503,'Thumbnail failure is returned without a false success');
    upload_check($attempts===0&&is_file(media_path($media,'partial'))&&!is_file(media_path($media,'source')),'Thumbnail failure leaves the original complete partial upload');
    upload_check(glob(ROOT.'/storage/tmp/*')===[],'Failed thumbnail staging is cleaned without deleting uploaded bytes');
    $thumbnailFailure=false;

    $metadataFailure=new RuntimeException('fixture database commit failed');
    try{finalize_uploaded_media($media,static function()use($metadataFailure):void{throw $metadataFailure;});throw new RuntimeException('Commit failure was swallowed.');}
    catch(RuntimeException $error){upload_check($error===$metadataFailure,'The original metadata exception is preserved');}
    upload_check(is_file(media_path($media,'source'))&&is_file(media_path($media,'thumb')),'An uncertain commit preserves its complete source and thumbnail');
    $recovered=recover_partial_upload($media);
    upload_check(file_get_contents($recovered)==='complete uploaded bytes'&&!is_file(media_path($media,'source')),'A fresh uploading state recovers promoted bytes for retry');
    $result=finalize_uploaded_media($media,static function(array $ready):void{});
    upload_check($result['status']==='ready','A metadata failure can be finalized on retry without uploading again');

    $media=upload_fixture(3);$databaseState='uploading';
    try{finalize_uploaded_media($media,function()use(&$databaseState):void{$databaseState='ready';throw new RuntimeException('fixture connection lost after commit');});}
    catch(RuntimeException $error){}
    recover_partial_upload(array_replace($media,['status'=>$databaseState]));
    upload_check(!is_file(media_path($media,'partial'))&&is_file(media_path($media,'source'))&&is_file(media_path($media,'thumb')),'A committed ready source is never rolled back after a lost acknowledgement');
    upload_denied(fn()=>finalize_uploaded_media(array_replace($media,['status'=>'ready']),static function(){}),409,'Already finalized media cannot be reopened by the helper');
    upload_check(is_file(media_path($media,'source'))&&is_file(media_path($media,'thumb')),'Rejecting repeat finalization preserves valid files');

    $media=upload_fixture(4);file_put_contents(media_path($media,'partial'),'short');
    upload_denied(fn()=>finalize_uploaded_media($media,static function(){}),400,'An incomplete upload cannot be finalized');
    upload_check(file_get_contents(media_path($media,'partial'))==='short','Incomplete bytes remain resumable');

    $media=upload_fixture(5);mkdir(media_path($media,'thumb'));
    upload_denied(fn()=>finalize_uploaded_media($media,static function(){}),503,'Thumbnail publication failure stays recoverable');
    upload_check(is_file(media_path($media,'partial'))&&!is_file(media_path($media,'source')),'Pre-commit promotion is rolled back when thumbnail publication fails');
    rmdir(media_path($media,'thumb'));

    $media=upload_fixture(6);file_put_contents(media_path($media,'source'),'do not overwrite');
    upload_denied(fn()=>finalize_uploaded_media($media,static function(){}),409,'A second unconfirmed source cannot be overwritten');
    upload_check(file_get_contents(media_path($media,'source'))==='do not overwrite'&&is_file(media_path($media,'partial')),'Conflicting files are retained for diagnosis');
    echo "PASS $checks upload finalization contracts. No configuration or database was accessed.\n";
}finally{
    foreach(['uploads','thumbs','tmp']as $directory){
        foreach(glob(ROOT.'/storage/'.$directory.'/*')?:[]as $path){if(is_file($path))unlink($path);elseif(is_dir($path))rmdir($path);}
        rmdir(ROOT.'/storage/'.$directory);
    }
    rmdir(ROOT.'/storage');rmdir(ROOT);
}
