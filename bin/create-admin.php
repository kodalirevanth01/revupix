<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/product.php';
// Read JSON from stdin so the password does not enter a shell command or process list.
$data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
if(!is_array($data))throw new RuntimeException('Provide name, email and password as JSON on standard input.');
$fields=user_fields($data);db()->beginTransaction();
try{
    if(!(int)sql("SELECT GET_LOCK('wr-initial-admin',10)")->fetchColumn())throw new RuntimeException('Setup is already running.');
    if((int)sql("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn())throw new RuntimeException('An administrator already exists. Use the application to manage accounts.');
    sql("INSERT INTO users(name,email,password,role,is_owner,email_verified_at,created_ip) VALUES(?,?,?,'admin',1,UTC_TIMESTAMP(),?)",[...$fields,identity_hash('local-cli-setup')]);db()->commit();
    echo "Initial administrator created. Sign in using the configured website URL.\n";
}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{sql("SELECT RELEASE_LOCK('wr-initial-admin')");}
