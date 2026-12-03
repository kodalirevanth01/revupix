<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/suite-queue.php';

$lock = fopen(ROOT.'/storage/suite.lock', 'c+');
if (!flock($lock, LOCK_EX | LOCK_NB)) exit("Unified worker already running.\n");
$children = [];
$stopping = false;
$databaseFailures = 0;
$nextCheck = 0;
$nextSchedulerLog = 0;
$engines = ['clean' => ROOT.'/worker/queue.php', 'brand' => ROOT.'/modules/brand/worker/queue.php', 'cloud' => ROOT.'/worker/cloud.php', 'maintenance' => ROOT.'/worker/maintenance.php'];
$heartbeat = ROOT.'/storage/suite-heartbeat';
echo "Watermark Studio unified worker ready.\n";

try {
    while (true) {
        if (is_file(ROOT.'/storage/supervisor.stop') || is_file(ROOT.'/storage/suite.stop')) {
            $stopping = true;
            if (!is_file(ROOT.'/storage/suite.stop')) file_put_contents(ROOT.'/storage/suite.stop', 'stop');
        }
        foreach ($children as $kind => $process) {
            if (!proc_get_status($process)['running']) {
                proc_close($process);
                unset($children[$kind]);
            }
        }
        if ($stopping) {
            if (!$children) break;
            sleep(1);
            continue;
        }
        if (time() < $nextCheck) { sleep(1); continue; }
        try {
            db($databaseFailures > 0)->query('SELECT 1')->closeCursor();
        } catch (PDOException $exception) {
            if (!$databaseFailures) error_log('Worker paused while the database is unavailable.');
            $databaseFailures++;
            $nextCheck = time() + min(60, 2 ** min($databaseFailures, 6));
            if (is_file($heartbeat)) unlink($heartbeat);
            continue;
        }
        if ($databaseFailures) error_log('Worker resumed after the database became available.');
        $databaseFailures = 0;
        foreach ($engines as $kind => $script) {
            if (isset($children[$kind])) continue;
            $log = ROOT.'/storage/logs/suite-'.$kind.'.log';
            $descriptors = [
                0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
                1 => ['file', $log, 'a'], 2 => ['file', $log, 'a'],
            ];
            $process = proc_open([PHP_BINARY, $script, '--loop'], $descriptors, $pipes, ROOT, null,
                ['bypass_shell' => true, 'create_new_console' => false]);
            if (is_resource($process)) $children[$kind] = $process;
        }
        try {
            suite_queue_tick();
        } catch (Throwable $exception) {
            if (time() >= $nextSchedulerLog) {
                error_log('Suite scheduler: '.$exception->getMessage());
                $nextSchedulerLog = time() + 60;
            }
        }
        file_put_contents($heartbeat, json_encode(['pid' => getmypid(), 'engines' => array_keys($children), 'at' => time()]));
        sleep(1);
    }
} finally {
    if (is_file(ROOT.'/storage/suite.stop')) unlink(ROOT.'/storage/suite.stop');
    if (is_file($heartbeat)) unlink($heartbeat);
    flock($lock, LOCK_UN);
    fclose($lock);
}
