<?php
declare(strict_types=1);

/** Keep the operator's executable paths when available, and resolve Laragon paths copied to Linux. */
function hosting_runtime_paths(array $config): array {
    if (PHP_OS_FAMILY !== 'Linux' || !is_file(__DIR__.'/../config/hosting-owner.php') || !function_exists('is_executable')) return $config;
    $phpSeries = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
    $paths = [
        'php' => [PHP_BINDIR.'/php', "/opt/alt/php{$phpSeries}/usr/bin/php", '/usr/bin/php'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, '/usr/local/bin/php', '/usr/bin/php'],
        'ffmpeg' => ['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg'],
        'ffprobe' => ['/usr/bin/ffprobe', '/usr/local/bin/ffprobe'],
        'python' => ['/usr/bin/python3', '/usr/local/bin/python3'],
    ];
    foreach ($paths as $key => $candidates) {
        $configured = $config[$key] ?? '';
        if ($configured !== '' && @is_file($configured) && @is_executable($configured)) continue;
        foreach ($candidates as $candidate) {
            if (@is_file($candidate) && @is_executable($candidate)) {
                $config[$key] = $candidate;
                break;
            }
        }
    }
    return $config;
}

/** Wake the existing CLI supervisor on ordinary Linux hosting. Its suite.lock arbitrates every launch method. */
function hosting_wake_worker(): void {
    if (PHP_OS_FAMILY !== 'Linux' || !is_file(ROOT.'/config/hosting-owner.php')
        || !function_exists('proc_open') || !function_exists('proc_close') || !function_exists('is_executable')) return;
    $enabled = cfg('auto_start_worker');
    if ($enabled === null) {
        $override = getenv('WR_AUTO_START_WORKER');
        $enabled = $override === false ? !@is_file('/.dockerenv') && !@is_file('/run/.containerenv') : $override;
    }
    if (!filter_var($enabled, FILTER_VALIDATE_BOOLEAN)) return;

    $storage = ROOT.'/storage/';
    foreach (['maintenance', 'supervisor.stop', 'suite.stop', 'worker.stop'] as $flag) {
        if (is_file($storage.$flag)) return;
    }
    if (@filemtime($storage.'suite-heartbeat') > time() - 20) return;
    $php = cfg('php');
    if (!is_string($php) || !str_starts_with($php, '/') || !@is_file($php) || !@is_executable($php)) return;
    $setsid = @is_executable('/usr/bin/setsid') ? '/usr/bin/setsid' : '/bin/setsid';
    if (!@is_executable($setsid)) return;

    $throttle = @fopen($storage.'worker-wake.lock', 'c+e');
    if (!$throttle) return;
    try {
        if (!flock($throttle, LOCK_EX | LOCK_NB) || (int)stream_get_contents($throttle) > time() - 120) return;
        $suite = @fopen($storage.'suite.lock', 'ce');
        if (!$suite) return;
        try {
            if (!flock($suite, LOCK_EX | LOCK_NB)) return;
        } finally { fclose($suite); }
        rewind($throttle);
        if (!ftruncate($throttle, 0) || !fwrite($throttle, (string)time()) || !fflush($throttle)) return;
        $log = $storage.'logs/suite-start.log';
        $streams = [0=>['file','/dev/null','r'], 1=>['file',$log,'a'], 2=>['file',$log,'a']];
        // setsid -f returns after forking; the PHP request never waits for the long-running worker.
        $process = @proc_open([$setsid,'-f','--',$php,ROOT.'/worker/suite.php'], $streams, $pipes, ROOT);
        if (is_resource($process)) proc_close($process);
    } finally {
        fclose($throttle);
    }
}

/** The embedded engine has its own bootstrap; read only the shared owner's binary overrides. */
function hosting_owner_runtime_paths(array $config): array {
    static $stored;
    if($stored===null){
        $stored=[];
        try{
            $connection=new PDO((string)($config['dsn']??''),(string)($config['db_user']??''),(string)($config['db_password']??''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $value=$connection->query("SELECT value_json FROM settings WHERE name='runtime_binaries'")->fetchColumn();
            $decoded=$value===false?[]:json_decode($value,true);
            if(is_array($decoded))$stored=$decoded;
        }catch(PDOException $error){ /* Existing file configuration remains the fallback. */ }
    }
    foreach(['ffmpeg','ffprobe','python','php']as $key){
        if(isset($stored[$key])&&is_string($stored[$key])&&$stored[$key]!=='')$config[$key]=$stored[$key];
    }
    return $config;
}
