<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try{
    require_once dirname(__DIR__).'/app/billing.php';
    require_once ROOT.'/app/experience.php';
    require_once ROOT.'/app/brand-settings.php';
    require_once ROOT.'/app/release.php';
    require_once ROOT.'/app/r03-owner.php';
    $pdo=db();
    echo 'Database: ',(string)$pdo->query('SELECT DATABASE()')->fetchColumn(),PHP_EOL;
    if(!function_exists('r02_mail_schema_ready')||!r02_mail_schema_ready())throw new RuntimeException('R02 email migration is required before R03.');
    $owner=sql("SELECT id,session_version FROM users WHERE is_owner=1 AND role='admin' AND active=1 ORDER BY id LIMIT 1")->fetch();
    if(!$owner)throw new RuntimeException('No active SaaS owner account. Do not create another owner automatically.');
    $_SESSION=['uid'=>(int)$owner['id'],'version'=>$owner['session_version']];
    $overview=r03_overview();
    foreach(['accounts','organizations'] as $kind){
        $page=r03_directory(['kind'=>$kind,'page'=>1,'size'=>10,'q'=>'','filter'=>'all']);
        if(count($page['rows'])>10)throw new RuntimeException('Directory page exceeded its limit.');
        foreach($page['rows'] as $record)foreach(array_keys($record) as $key)if(preg_match('/password|secret|token/i',$key))throw new RuntimeException('Directory returned a credential field.');
        r03_directory(['kind'=>$kind,'page'=>1,'size'=>10,'q'=>'%_!','filter'=>'all']);
        echo 'PASS: ',$kind,' directory query and search',PHP_EOL;
    }
    echo 'PASS: owner overview and schema queries',PHP_EOL;
    $other=sql("SELECT id,session_version FROM users WHERE active=1 AND (is_owner=0 OR is_owner IS NULL) LIMIT 1")->fetch();
    if($other){
        $_SESSION=['uid'=>(int)$other['id'],'version'=>$other['session_version']];
        try{r03_directory(['kind'=>'accounts']);throw new RuntimeException('Owner permission check did not reject a non-owner.');}
        catch(AppError $e){if($e->getCode()!==403)throw $e;echo 'PASS: non-owner directory access rejected',PHP_EOL;}
    }else echo 'SKIP: no existing enabled non-owner account for permission check',PHP_EOL;
    echo 'R03 read-only database checks passed. No customer records were written.',PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'R03 check failed: '.get_class($e).' ['.$e->getCode().'] '.$e->getMessage().PHP_EOL);exit(1);}
