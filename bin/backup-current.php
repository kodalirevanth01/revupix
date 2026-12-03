<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../app/operations.php';
if((int)sql("SELECT COUNT(*) FROM jobs WHERE status IN ('queued','running')")->fetchColumn())throw new RuntimeException('Wait for current jobs before backing up.');
$admin=(int)sql("SELECT id FROM users WHERE role='admin' AND active=1 ORDER BY id LIMIT 1")->fetchColumn();if(!$admin)throw new RuntimeException('Create an administrator first.');
$result=create_backup($admin,true);$token=sql('SELECT token FROM backups WHERE id=?',[$result['id']])->fetchColumn();echo 'Full application backup: '.realpath(ROOT).DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'backups'.DIRECTORY_SEPARATOR.$token.".zip\n";
