<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/bootstrap.php';

try {
    if (($argv[1] ?? '') === 'database-port') {
        $dsn = (string)cfg('dsn');
        if (!preg_match('/^mysql:/i', $dsn) ||
            !preg_match('/(?:mysql:|;)host=(127\.0\.0\.1|localhost)(?:;|$)/i', $dsn)) {
            throw new RuntimeException('This launcher requires a local Laragon MySQL configuration.');
        }
        $port = preg_match('/(?:mysql:|;)port=(\d+)(?:;|$)/i', $dsn, $match) ? (int)$match[1] : 3306;
        if ($port < 1 || $port > 65535) throw new RuntimeException('Invalid local MySQL port.');
        echo $port;
        exit;
    }
    $commands = [
        'ffmpeg' => ['-version'],
        'ffprobe' => ['-version'],
        'python' => ['-c', 'import cv2, numpy'],
    ];
    foreach ($commands as $setting => $arguments) {
        $binary = cfg($setting);
        if (!is_string($binary) || !is_file($binary)) {
            throw new RuntimeException("The $setting executable in config/local.php is missing.");
        }
        $sink = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open([$binary, ...$arguments], [
            0 => ['file', $sink, 'r'], 1 => ['file', $sink, 'w'], 2 => ['file', $sink, 'w'],
        ], $pipes, ROOT, null, ['bypass_shell' => true, 'create_new_console' => false]);
        if (!is_resource($process) || proc_close($process) !== 0) {
            $hint = $setting === 'python' ? ' Check that OpenCV and NumPy are installed.' : '';
            throw new RuntimeException("The $setting runtime check failed.$hint");
        }
    }
    echo "Media tools ready.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
