<?php
declare(strict_types=1);

/** A heartbeat describes one engine; it must not be presented as the whole service. */
function runtime_heartbeat(int $timestamp, ?int $now = null): array {
    $now ??= time();
    $age = $timestamp > 0 ? $now - $timestamp : null;
    return [
        'online' => $age !== null && $age >= -5 && $age < 20,
        'last_seen' => $timestamp > 0 ? gmdate('Y-m-d H:i:s', $timestamp) : null,
        'age_seconds' => $age === null ? null : max(0, $age),
    ];
}

function runtime_file_heartbeat(string $name): array {
    $path = ROOT.'/storage/'.$name;
    clearstatcache(true, $path);
    return runtime_heartbeat(is_file($path) ? (int) @filemtime($path) : 0);
}

/** Contains no paths, account data, credentials, or internal error messages. */
function runtime_health(): array {
    $cleanup = runtime_file_heartbeat('worker-heartbeat');
    $branding = runtime_heartbeat((int) sql("SELECT value FROM brand_settings WHERE name='worker_heartbeat'")->fetchColumn());
    $supervisor = runtime_file_heartbeat('suite-heartbeat');
    $paused = (bool) setting('queue_paused', false);
    $online = (int) $cleanup['online'] + (int) $branding['online'];
    return [
        'summary' => $paused ? 'paused' : ($online === 2 ? 'online' : ($online ? 'partial' : 'offline')),
        'cleanup' => $cleanup, 'branding' => $branding, 'supervisor' => $supervisor,
        'paused' => $paused, 'checked_at' => gmdate('Y-m-d H:i:s'),
    ];
}

/** Administrator configuration checks; a configured binary still needs a real render test. */
function runtime_requirements(): array {
    $checks = [];
    foreach (['ffmpeg' => 'FFmpeg rendering', 'ffprobe' => 'Media inspection', 'python' => 'Python media analysis', 'php' => 'PHP worker executable'] as $key => $label) {
        $path = cfg($key);
        $checks[$key] = ['label' => $label, 'ready' => is_string($path) && is_file($path)
            && (PHP_OS_FAMILY === 'Windows' || (function_exists('is_executable') && is_executable($path)))];
    }
    $checks['processes'] = ['label' => 'Background process execution', 'ready' => function_exists('proc_open') && function_exists('proc_get_status')];
    $checks['storage'] = ['label' => 'Writable media storage', 'ready' => is_writable(ROOT.'/storage/uploads')
        && is_writable(ROOT.'/storage/outputs') && is_writable(ROOT.'/modules/brand/storage/uploads')];
    $checks['captions'] = ['label' => 'Local speech model', 'optional' => true, 'ready' => false];
    foreach (['tiny', 'small', 'medium'] as $model) {
        if (is_file(ROOT.'/modules/brand/tools/whisper-'.$model.'/model.bin')) $checks['captions']['ready'] = true;
    }
    return $checks;
}
