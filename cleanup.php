<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$opts=getopt('',['root:']);require ($opts['root']??dirname(__DIR__)).'/app/bootstrap.php';
$fixtureFile=ROOT.'/storage/tmp/qa-session.json';if(!is_file($fixtureFile))exit("No retained QA fixture.\n");
$fixture=json_decode(file_get_contents($fixtureFile),true);
foreach($fixture['ids']as $id){
    $u=sql('SELECT * FROM users WHERE id=?',[$id])->fetch();if(!$u)continue;
    if(!preg_match('/^qa-(?:other-)?[a-f0-9]{12}@example\.test$/',$u['email']))throw new RuntimeException('Refusing to remove a non-QA account.');
    $rows=sql('SELECT m.* FROM media m JOIN batches b ON b.id=m.batch_id WHERE b.user_id=?',[$id])->fetchAll();
    foreach($rows as $m){if(in_array($m['status'],['queued','processing'],true))throw new RuntimeException('Wait for QA processing to finish.');foreach(['source','partial','thumb','output','lock']as $type)@unlink(media_path($m,$type));}
    sql('DELETE FROM users WHERE id=? AND email=?',[$id,$u['email']]);
}
$allowed=realpath(ROOT.'/storage/tmp');
foreach(array_merge($fixture['jars'],$fixture['artifacts'])as $path){$resolved=realpath($path);if($resolved && dirname($resolved)===$allowed && str_starts_with(basename($resolved),'qa-'))@unlink($resolved);}
unlink($fixtureFile);echo "Retained QA accounts and media removed.\n";
