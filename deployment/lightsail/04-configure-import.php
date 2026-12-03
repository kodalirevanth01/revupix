<?php
declare(strict_types=1);

// CLI only. Default mode reads metadata/counts. --apply changes only a staged target.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
error_reporting(E_ALL);

function stop(string $message): never { throw new RuntimeException($message); }
function object_type(PDO $db, string $name): ?string {
    $q=$db->prepare('SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $q->execute([$name]); $value=$q->fetchColumn(); return $value===false?null:(string)$value;
}
function count_if_present(PDO $db, string $name, string $where=''): ?int {
    if (object_type($db,$name)!=='BASE TABLE') return null;
    if (!preg_match('/^[a-z_]+$/D',$name)) stop('Unexpected table identifier.');
    return (int)$db->query('SELECT COUNT(*) FROM `'.$name.'`'.($where===''?'':' WHERE '.$where))->fetchColumn();
}
function print_count(string $label, ?int $value): void {
    printf("%-36s %s\n",$label,$value===null?'not installed':(string)$value);
}

try {
    $apply=false; $root='/srv/revupix';
    for ($i=1;$i<$argc;$i++) {
        if ($argv[$i]==='--apply') $apply=true;
        elseif ($argv[$i]==='--root' && isset($argv[$i+1])) $root=$argv[++$i];
        elseif ($argv[$i]==='--help') {
            echo "Read-only: php 04-configure-import.php [--root /path/to/application]\n";
            echo "Target only: php 04-configure-import.php --apply\n"; exit(0);
        } else stop('Unknown or incomplete argument. Use --help.');
    }
    $root=realpath($root) ?: stop('Application directory does not exist.');
    if (!is_file($root.'/config/local.php')) stop('The private application configuration is missing.');
    $config=require $root.'/config/local.php';
    if (!is_array($config)) stop('The private configuration must return an array.');
    foreach (['dsn','db_user','db_password'] as $name) if (!isset($config[$name])) stop('Database configuration is incomplete.');
    if ($apply) {
        if ($root!=='/srv/revupix') stop('--apply is restricted to /srv/revupix on Lightsail.');
        if (($config['dsn']??'')!=='mysql:host=127.0.0.1;port=3306;dbname=u328475485_watermark;charset=utf8mb4'
            || ($config['db_user']??'')!=='revupix' || ($config['auto_start_worker']??null)!==false) {
            stop('The isolated target database and disabled web worker auto-start have not been configured.');
        }
        if (!is_file($root.'/storage/maintenance') || !is_file($root.'/storage/supervisor.stop')) {
            stop('Keep target maintenance and supervisor.stop in place until staging finishes.');
        }
    }
    $db=new PDO((string)$config['dsn'],(string)$config['db_user'],(string)$config['db_password'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    $name=(string)$db->query('SELECT DATABASE()')->fetchColumn();
    if ($name!=='u328475485_watermark') stop('Connected database is not u328475485_watermark. No changes made.');
    $version=(string)$db->query('SELECT VERSION()')->fetchColumn();
    echo "Database: ".$name."\nServer: ".$version."\nMode: ".($apply?'TARGET CONFIGURATION':'READ ONLY')."\n\n";
    foreach (['users','settings','media','batches','plans','organizations'] as $table) {
        if (object_type($db,$table)!=='BASE TABLE') stop('Import is incomplete: missing '.$table.'.');
    }
    if (count_if_present($db,'users')===0) stop('The imported database has no existing users. Obtain the production database export.');
    foreach (['users','organizations','invitations','batches','media','brand_assets','brand_jobs','subscriptions','saas_grants','cloud_storage_objects'] as $table) print_count($table,count_if_present($db,$table));
    $purges=count_if_present($db,'suite_video_lifecycle','purge_json IS NOT NULL');
    $erasures=count_if_present($db,'erasure_jobs',"status IN ('queued','processing','retry')");
    print_count('Pending retention manifests',$purges);
    print_count('Pending account erasures',$erasures);
    print_count('Running cleanup jobs',count_if_present($db,'jobs',"status='running'"));
    print_count('Processing brand jobs',count_if_present($db,'brand_jobs',"status='processing'"));
    print_count('Enabled cleanup watches',count_if_present($db,'watched_folders','active=1'));
    echo "\nEncryption key fingerprints (compare with source):\n";
    foreach (['config/app.key','modules/brand/config/auth.key'] as $file) {
        if (!is_readable($root.'/'.$file)) stop('An original encryption key is missing: '.$file);
        $raw=(string)file_get_contents($root.'/'.$file);
        if (!preg_match('/^[a-fA-F0-9]{64}$/D',trim($raw))) stop('The original key has an unexpected format: '.$file);
        echo $file.'  '.hash('sha256',$raw)."\n";
    }
    if (($purges??0)>0 || ($erasures??0)>0) stop('Pending deletion manifests contain server paths. Complete/review them on the source before a final snapshot; this helper will not rewrite them.');
    if (!$apply) {
        echo "\nRead-only checks finished. This does not prove that source processes have stopped or that all media files were copied.\n";
        exit(0);
    }
    if (!str_starts_with($version,'11.8.') || stripos($version,'MariaDB')===false) stop('This migration targets MariaDB 11.8. Check the actual server version before proceeding.');
    $q=$db->prepare('SELECT value_json FROM settings WHERE name=?');
    $settingNames=['runtime_binaries','public_url','force_https','queue_paused','cleanup_workers','brand_workers','worker_threads'];
    $before=[];
    foreach ($settingNames as $key) { $q->execute([$key]); $v=$q->fetchColumn(); $before[$key]=$v===false?null:json_decode((string)$v,true,512,JSON_THROW_ON_ERROR); }
    $publicUrl=is_string($before['public_url'])?rtrim($before['public_url'],'/'):'';
    // Preserve the existing /public base if used. Nginx serves both URL forms.
    if (!in_array($publicUrl,['https://revupix.finoptiz.com','https://revupix.finoptiz.com/public'],true)) $publicUrl='https://revupix.finoptiz.com';
    $after=[
        'runtime_binaries'=>['php'=>'/usr/bin/php8.3','ffmpeg'=>'/usr/bin/ffmpeg','ffprobe'=>'/usr/bin/ffprobe','python'=>'/opt/revupix-python/bin/python'],
        'public_url'=>$publicUrl,'force_https'=>true,'queue_paused'=>true,
        'cleanup_workers'=>1,'brand_workers'=>1,'worker_threads'=>1,
    ];
    foreach ($after['runtime_binaries'] as $binary) if (!is_file($binary)||!is_executable($binary)) stop('Required target executable is unavailable: '.$binary);
    $watchBefore=object_type($db,'watched_folders')==='BASE TABLE'?$db->query('SELECT id,active FROM watched_folders')->fetchAll():[];
    $brandWatchBefore=object_type($db,'brand_premium_items')==='BASE TABLE'?$db->query("SELECT id,definition FROM brand_premium_items WHERE kind='watch'")->fetchAll():[];
    foreach ($brandWatchBefore as $row) {
        $definition=json_decode((string)$row['definition'],true,512,JSON_THROW_ON_ERROR);
        if (!is_array($definition)) stop('An existing brand watch definition requires review.');
    }
    $identityType=object_type($db,'suite_identity');
    if ($identityType!==null && $identityType!=='VIEW') stop('suite_identity is not a view; stop and review the imported database.');
    $backupDir=$root.'/storage/migration';
    if (is_link($backupDir)) stop('Migration backup directory must not be a symbolic link.');
    if (!is_dir($backupDir) && !mkdir($backupDir,0770,true)) stop('Cannot create private migration record.');
    $record=$backupDir.'/target-settings-before.json';
    if (is_link($record)) stop('Migration record must not be a symbolic link.');
    if (!is_file($record)) {
        $handle=fopen($record,'x');
        if (!$handle) stop('Cannot preserve the original target settings.');
        try {
            $json=json_encode(['recorded_at'=>gmdate('c'),'settings'=>$before,'watched_folders'=>$watchBefore,'brand_watches'=>$brandWatchBefore],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            if (fwrite($handle,$json)!==strlen($json)) stop('Could not finish the private settings record.');
        } finally { fclose($handle); }
        chmod($record,0640);
    }
    // Deliberate narrow DDL: remove a source-host definer from this one known identity view.
    // DDL auto-commits; the original SQL export remains the full rollback source.
    $db->exec('CREATE OR REPLACE SQL SECURITY INVOKER VIEW suite_identity AS SELECT id,active FROM users');
    $db->beginTransaction();
    try {
        $put=$db->prepare('INSERT INTO settings(name,value_json) VALUES(?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)');
        foreach ($after as $key=>$value) $put->execute([$key,json_encode($value,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
        if (object_type($db,'watched_folders')==='BASE TABLE') $db->exec('UPDATE watched_folders SET active=0 WHERE active<>0');
        if ($brandWatchBefore) {
            $putWatch=$db->prepare("UPDATE brand_premium_items SET definition=? WHERE id=? AND kind='watch'");
            foreach ($brandWatchBefore as $row) { $d=json_decode((string)$row['definition'],true,512,JSON_THROW_ON_ERROR); $d['enabled']=false; $putWatch->execute([json_encode($d,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$row['id']]); }
        }
        $db->commit();
    } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
    echo "\nConfigured local runtimes, preserved the existing domain/base when valid, paused rendering, set one worker per engine and one encoder thread, and disabled folder watches for review.\n";
    echo "Existing accounts, passwords, subscriptions, grants, media identities and encrypted provider settings were retained. No worker was started.\n";
    echo "Next: run the guarded hosting schema updater, then the media diagnostic. Keep source frozen and target workers stopped.\n";
} catch (Throwable $error) {
    fwrite(STDERR,"STOP: ".$error->getMessage()."\n");
    exit(1);
}
