<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/quality.php';
require_once __DIR__.'/../app/experience.php';
require_once __DIR__.'/../app/billing.php';
require_once __DIR__.'/../app/cleanup-worker.php';

$id=filter_var($argv[1]??'',FILTER_VALIDATE_INT);
if(!$id||$id<1)exit("A claimed job ID is required.\n");
$key='cleanup-job:'.substr(hash('sha256',(string)sql('SELECT DATABASE()')->fetchColumn()),0,24).':'.$id;
if((int)sql('SELECT GET_LOCK(?,0)',[$key])->fetchColumn()!==1)exit;
try {
    $job=sql("SELECT * FROM jobs WHERE id=? AND status='running'",[$id])->fetch();
    if(!$job)exit;
    // claim_cleanup_job increments attempts; existing retry rules accept the pre-claim count.
    $job['attempts']=max(0,(int)$job['attempts']-1);
    cleanup_execute_job($job);
} finally { sql('SELECT RELEASE_LOCK(?)',[$key]); }
