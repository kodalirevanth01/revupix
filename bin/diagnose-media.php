<?php
declare(strict_types=1);
/**
 * Read-only hosting diagnostics. No uploads, jobs, settings, migrations or repairs.
 * Usage: php bin/diagnose-media.php [--json]
 * Run with the same PHP version/account as the web application when possible.
 * Syntax is intentionally compatible with older PHP so the version failure is readable.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function media_diagnostic_error(Throwable $error): array {
    $result = ['type' => get_class($error)];
    $code = (string) $error->getCode();
    if (preg_match('/^[A-Z0-9]{5}$/D', $code)) $result['sqlstate'] = $code;
    // Exception text can contain connection strings, SQL values or filesystem details.
    return $result;
}

function media_diagnostic_source(string $root): array {
    $result = ['release' => null, 'release_source' => null, 'manifest_present' => false,
        'scanned_files' => 0, 'scanner_available' => function_exists('token_get_all'),
        'unreadable_files' => [], 'legacy_json_arrows' => [],
        'compatibility_files' => [], 'scope' => 'Canonical PHP string literals only; nested deployment copies are excluded.'];
    $manifest = [];
    $manifestPath = $root.'/BUILD_MANIFEST.json';
    if (is_file($manifestPath)) {
        $result['manifest_present'] = true;
        $raw = @file_get_contents($manifestPath, false, null, 0, 2097152);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded)) $manifest = $decoded;
        if (isset($manifest['release']) && is_string($manifest['release'])
            && preg_match('/^[0-9]{8}\.[0-9]+$/D', $manifest['release'])) {
            $result['release'] = $manifest['release'];
            $result['release_source'] = 'BUILD_MANIFEST.json';
        }
    }
    if ($result['release'] === null && is_readable($root.'/README.md')) {
        $readme = @file_get_contents($root.'/README.md', false, null, 0, 8192);
        if (is_string($readme) && preg_match('/Current release:\s*([0-9]{8}\.[0-9]+)/', $readme, $match)) {
            $result['release'] = $match[1];
            $result['release_source'] = 'README.md (manifest unavailable; not a complete deployment verification)';
        }
    }
    $compatibility = ['app/account-allowance.php', 'app/auto-wait.php', 'app/experience.php'];
    foreach (['app', 'worker', 'public', 'modules/brand/app', 'modules/brand/worker', 'modules/brand/public'] as $folder) {
        $paths = glob($root.'/'.$folder.'/*.php');
        foreach ($paths === false ? [] : $paths as $path) {
            $relative = substr($path, strlen($root) + 1);
            $source = @file_get_contents($path);
            if ($source === false) { $result['unreadable_files'][] = $relative; continue; }
            $result['scanned_files']++;
            // Tokenization avoids matching explanatory comments or PHP member access.
            foreach ($result['scanner_available'] ? token_get_all($source) : [] as $token) {
                if (!is_array($token) || !in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) continue;
                if (preg_match_all('/->>|->\s*\\\\?[\'\"]\$/', $token[1], $hits, PREG_OFFSET_CAPTURE)) {
                    foreach ($hits[0] as $hit) $result['legacy_json_arrows'][] = [
                        'file' => $relative, 'line' => $token[2] + substr_count(substr($token[1], 0, $hit[1]), "\n"),
                    ];
                }
            }
            if (in_array($relative, $compatibility, true)) {
                $hash = hash('sha256', $source);
                $expected = isset($manifest['files'][$relative]['sha256']) ? $manifest['files'][$relative]['sha256'] : null;
                $result['compatibility_files'][$relative] = ['sha256' => $hash,
                    'matches_manifest' => is_string($expected) ? hash_equals($expected, $hash) : null,
                    'portable_json_expressions' => substr_count($source, 'JSON_UNQUOTE(JSON_EXTRACT(')];
            }
        }
    }
    foreach ($compatibility as $relative) if (!isset($result['compatibility_files'][$relative])) {
        $result['compatibility_files'][$relative] = ['missing_or_unreadable' => true];
    }
    $result['portable_json_scan_passed'] = $result['scanner_available'] && $result['scanned_files'] > 0
        && !$result['legacy_json_arrows'] && !$result['unreadable_files'];
    $result['note'] = 'This checks files on disk. Already-running workers and PHP opcode caches can retain older code. Restart the existing supervisor and its children after deploying; refresh web PHP/opcache through the hosting control panel when necessary.';
    return $result;
}

/** Launch only the configured executable with a fixed, non-rendering version argument. */
function media_diagnostic_launch(string $path, string $expectedProgram, string $root): array {
    $result = ['status' => 'launch_failed', 'exit_code' => null, 'timeout_seconds' => 5, 'version' => null];
    $process = null; $pipes = []; $out = ''; $err = ''; $warnings = ''; $exit = null; $timedOut = false;
    $windows = PHP_OS_FAMILY === 'Windows';
    set_error_handler(static function ($severity, $message) use (&$warnings) {
        if (strlen($warnings) < 8192) $warnings .= substr((string) $message, 0, 8192 - strlen($warnings));
        return true;
    });
    try {
        $process = proc_open([$path, '-version'], [0 => ['file', $windows ? 'NUL' : '/dev/null', 'r'],
            1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            $result['detail'] = 'The file exists, but PHP could not start it. Check execution restrictions, binary architecture and its dynamic loader or shared libraries.';
            return $result;
        }
        if (!$windows && (!stream_set_blocking($pipes[1], false) || !stream_set_blocking($pipes[2], false))) {
            throw new RuntimeException('Nonblocking process output is unavailable.');
        }
        $started = microtime(true);
        while (true) {
            // Windows anonymous pipes are read after exit so a silent child cannot block the timeout loop.
            if (!$windows) {
                foreach ([1, 2] as $number) {
                    $chunk = stream_get_contents($pipes[$number], 16384);
                    if (is_string($chunk)) {
                        if ($number === 1 && strlen($out) < 32768) $out .= substr($chunk, 0, 32768 - strlen($out));
                        if ($number === 2 && strlen($err) < 32768) $err .= substr($chunk, 0, 32768 - strlen($err));
                    }
                }
            }
            $state = proc_get_status($process);
            if (!$state['running']) { $exit = (int) $state['exitcode']; break; }
            if (microtime(true) - $started >= 5) { $timedOut = true; proc_terminate($process); break; }
            usleep(50000);
        }
        if ($timedOut) {
            $until = microtime(true) + 0.5;
            do {
                $state = proc_get_status($process);
                if (!$state['running']) break;
                usleep(25000);
            } while (microtime(true) < $until);
            if ($state['running']) proc_terminate($process, 9);
        } else {
            $tail = stream_get_contents($pipes[1], max(1, 32768 - strlen($out)));
            if (is_string($tail)) $out .= $tail;
            $tail = stream_get_contents($pipes[2], max(1, 32768 - strlen($err)));
            if (is_string($tail)) $err .= $tail;
        }
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        $pipes = [];
        $closed = proc_close($process); $process = null;
        if ($exit === null || $exit < 0) $exit = $closed;
        $result['exit_code'] = $exit;
        if ($timedOut) {
            $result['status'] = 'timed_out';
            $result['detail'] = 'The executable did not finish its version check within five seconds.';
        } elseif ($exit === 0 && preg_match('/^'.preg_quote($expectedProgram, '/').' version ([A-Za-z0-9._+~\-]+)/m', $out."\n".$err, $match)) {
            $result['status'] = 'ready'; $result['version'] = substr($match[1], 0, 120);
            $result['detail'] = 'The expected executable launched successfully. This does not test decoding, thumbnails, rendering or web-PHP permissions.';
        } elseif ($exit === 0) {
            $result['status'] = 'unexpected_program';
            $result['detail'] = 'The path ran, but its output did not identify the expected media executable.';
        } else {
            $result['status'] = 'exists_but_cannot_launch_or_run';
            $result['detail'] = 'The file exists but its version command failed. A missing ELF interpreter/shared library, incompatible architecture, execution policy or invalid executable can cause this.';
            if (preg_match('/no such file|not found|cannot find|exec failed/i', $warnings."\n".$err)) {
                $result['os_indication'] = 'An executable, interpreter or dependency could not be found; raw process output is withheld.';
            } elseif (preg_match('/permission denied|operation not permitted|access.*denied/i', $warnings."\n".$err)) {
                $result['os_indication'] = 'The operating system denied execution; raw process output is withheld.';
            }
        }
    } catch (Throwable $error) {
        $result['detail'] = 'PHP could not complete the executable check. Review the PHP process restrictions and the configured path.';
        $result['error'] = media_diagnostic_error($error);
    } finally {
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        if (is_resource($process)) { proc_terminate($process, 9); proc_close($process); }
        restore_error_handler();
    }
    return $result;
}

function media_diagnostic_main(string $root): array {
    $report = ['checked_at' => gmdate('c'), 'read_only' => true, 'application_root' => $root,
        'boundary' => 'No application data, configuration, account or migration changes. Only fixed executable version commands and database reads are performed.',
        'web_php_caveat' => 'This process uses CLI PHP. PHP-FPM/Apache can use another PHP version, Unix account, extension set, environment, open_basedir policy or disabled functions. A CLI pass does not prove web upload or render success.',
        'php' => ['version' => PHP_VERSION, 'sapi' => PHP_SAPI, 'binary' => PHP_BINARY,
            'application_version_supported' => PHP_VERSION_ID >= 80300, 'required' => 'PHP 8.3+',
            'integer_bits' => PHP_INT_SIZE * 8, 'large_file_support' => PHP_INT_SIZE >= 8,
            'extensions' => [], 'process_functions' => []],
        'source' => media_diagnostic_source($root), 'directories' => [], 'binaries' => [],
        'database' => ['status' => 'not_checked'], 'configuration' => ['present' => is_file($root.'/config/local.php')],
        'attention' => []];
    if (PHP_INT_SIZE < 8) $report['attention'][] = 'Use 64-bit PHP for the advertised 2 GB upload limit.';
    foreach (['pdo_mysql', 'fileinfo', 'mbstring', 'openssl', 'curl', 'tokenizer'] as $extension) {
        $report['php']['extensions'][$extension] = extension_loaded($extension);
        if (!$report['php']['extensions'][$extension]) $report['attention'][] = 'Enable the '.$extension.' PHP extension.';
    }
    $canLaunch = true;
    foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close'] as $function) {
        $available = function_exists($function);
        $report['php']['process_functions'][$function] = $available;
        if (!$available) $canLaunch = false;
    }
    if (!$canLaunch) $report['attention'][] = 'The required PHP process functions are unavailable in this CLI runtime.';
    foreach (['storage/uploads', 'storage/tmp', 'storage/thumbs', 'storage/outputs', 'storage/logs',
        'storage/previews', 'storage/tracking', 'storage/sessions', 'modules/brand/storage/uploads',
        'modules/brand/storage/exports', 'modules/brand/storage/tmp', 'modules/brand/storage/logs'] as $relative) {
        $path = $root.'/'.$relative;
        $report['directories'][$relative] = ['exists' => is_dir($path), 'writable' => is_writable($path)];
        if (!is_dir($path) || !is_writable($path)) $report['attention'][] = 'Make '.$relative.' available and writable by the application account.';
    }
    if (!$report['source']['portable_json_scan_passed']) $report['attention'][] = 'Review the legacy JSON-arrow scan or unreadable source files before restarting workers.';
    foreach ($report['source']['compatibility_files'] as $relative => $details) {
        if (!empty($details['missing_or_unreadable']) || (isset($details['matches_manifest']) && !$details['matches_manifest'])) {
            $report['attention'][] = 'Check the deployed copy of '.$relative.' against the release manifest.';
        }
    }
    if (PHP_VERSION_ID < 80300) {
        $report['attention'][] = 'Run this installation with PHP 8.3 or newer. Application bootstrap, database and binary checks were skipped.';
        return $report;
    }
    if (!$report['configuration']['present']) {
        $report['attention'][] = 'The existing private config/local.php is missing. Restore the correct installation configuration; do not create new production credentials.';
        return $report;
    }
    try {
        // The canonical bootstrap defines helpers in CLI mode; no workers or migrations are loaded.
        require_once $root.'/app/bootstrap.php';
        ini_set('display_errors', '0'); ini_set('log_errors', '0');
        foreach (['ffprobe', 'ffmpeg'] as $key) {
            try {
                $path = cfg($key);
                $details = ['effective_path' => is_string($path) ? $path : null, 'status' => 'not_configured',
                    'file_exists' => is_string($path) && is_file($path),
                    'is_executable' => is_string($path) && function_exists('is_executable') && is_executable($path)];
                if (!is_string($path) || $path === '') {
                    $details['detail'] = 'No executable path is configured.';
                } elseif (!$details['file_exists']) {
                    $details['status'] = 'missing_or_not_accessible';
                    $details['detail'] = 'The configured path is not a regular file accessible to this PHP account. Check the owner runtime override, installation path and open_basedir restrictions.';
                } elseif (PHP_OS_FAMILY !== 'Windows' && !$details['is_executable']) {
                    $details['status'] = 'not_executable';
                    $details['detail'] = 'The file exists but this PHP account cannot execute it.';
                } elseif (!$canLaunch) {
                    $details['status'] = 'process_functions_unavailable';
                    $details['detail'] = 'The executable exists, but the PHP process functions are unavailable.';
                } else {
                    $details = array_merge($details, media_diagnostic_launch($path, $key, $root));
                }
                $report['binaries'][$key] = $details;
                if ($details['status'] !== 'ready') $report['attention'][] = 'Resolve the '.$key.' executable check: '.$details['status'].'.';
            } catch (Throwable $error) {
                $report['binaries'][$key] = ['status' => 'configuration_unavailable', 'error' => media_diagnostic_error($error)];
                $report['attention'][] = 'The effective '.$key.' configuration could not be read; inspect the private configuration and database connection locally.';
            }
        }
        try {
            $connection = db();
            $version = (string) $connection->query('SELECT VERSION()')->fetchColumn();
            $minimum = stripos($version, 'mariadb') !== false ? '10.3.0' : '8.0.0';
            preg_match('/(?:5\.5\.5-)?([0-9]+\.[0-9]+(?:\.[0-9]+)?)/', $version, $versionMatch);
            $versionSupported = isset($versionMatch[1]) && version_compare($versionMatch[1], $minimum, '>=');
            $probe = $connection->query("SELECT JSON_UNQUOTE(JSON_EXTRACT('{\"stage\":\"waiting_allowance\",\"next_check\":42}', '$.stage')) AS stage, CAST(JSON_UNQUOTE(JSON_EXTRACT('{\"next_check\":42}', '$.next_check')) AS UNSIGNED) AS next_check")->fetch(PDO::FETCH_ASSOC);
            $portable = $probe && $probe['stage'] === 'waiting_allowance' && (int) $probe['next_check'] === 42;
            $report['database'] = ['status' => $portable && $versionSupported ? 'basic_checks_passed' : 'check_required', 'version' => $version,
                'application_version_supported' => $versionSupported, 'minimum' => $minimum,
                'portable_json_expression' => (bool) $portable, 'probe_scope' => 'Read-only version and literal JSON SELECTs; no customer rows were read. This does not verify the complete application schema or queries.'];
            if (!$versionSupported) $report['attention'][] = 'The application requires MySQL 8.0+ or MariaDB 10.3+ (MariaDB 10.11+ recommended); a passing JSON expression alone is insufficient.';
            if (!$portable) $report['attention'][] = 'The portable JSON-expression database probe did not return its expected values.';
        } catch (Throwable $error) {
            $report['database'] = ['status' => 'unavailable_or_probe_failed', 'error' => media_diagnostic_error($error)];
            $report['attention'][] = 'The read-only database/JSON probe failed. Review database availability and server compatibility locally; credentials and exception text are withheld.';
        }
    } catch (Throwable $error) {
        $report['configuration']['error'] = media_diagnostic_error($error);
        $report['attention'][] = 'Application bootstrap could not be loaded. Confirm all release files, required extensions and the existing private configuration.';
    }
    return $report;
}

if (defined('REVUPIX_MEDIA_DIAGNOSTIC_LIBRARY_ONLY')) return;

$arguments = array_slice($argv, 1);
if (array_diff($arguments, ['--json', '--help'])) { fwrite(STDERR, "Usage: php bin/diagnose-media.php [--json]\n"); exit(2); }
if (in_array('--help', $arguments, true)) {
    echo "Usage: php bin/diagnose-media.php [--json]\nRead-only media hosting diagnostics. Run from any working directory.\nCLI and web PHP may have different permissions, executable paths and extensions.\n";
    exit(0);
}
ini_set('display_errors', '0'); ini_set('log_errors', '0');
// Suppress raw PHP/config warnings. Report only the structured, credential-safe checks above.
set_error_handler(static function () { return true; });
try { $report = media_diagnostic_main(dirname(__DIR__)); }
catch (Throwable $error) {
    $report = ['read_only' => true, 'error' => media_diagnostic_error($error),
        'attention' => ['Diagnostics could not finish. Confirm the PHP extensions and complete release files; raw exception text is withheld.']];
} finally { restore_error_handler(); }
if (in_array('--json', $arguments, true)) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
} else {
    echo "Revupix media diagnostics (read-only)\n";
    if (isset($report['source'])) echo 'Release: ', $report['source']['release'] === null ? 'unknown' : $report['source']['release'], ' | ', $report['source']['release_source'], "\n";
    if (isset($report['php'])) echo 'PHP: ', $report['php']['version'], ' | ', $report['php']['sapi'], ' | ', $report['php']['binary'], "\n";
    foreach (isset($report['php']['extensions']) ? $report['php']['extensions'] : [] as $name => $ready) echo $ready ? 'PASS ' : 'CHECK ', 'PHP extension ', $name, "\n";
    foreach (isset($report['php']['process_functions']) ? $report['php']['process_functions'] : [] as $name => $ready) echo $ready ? 'PASS ' : 'CHECK ', $name, "\n";
    foreach (isset($report['binaries']) ? $report['binaries'] : [] as $name => $details) {
        echo isset($details['status']) && $details['status'] === 'ready' ? 'PASS ' : 'CHECK ', $name, ': ', $details['status'], ' | ', isset($details['effective_path']) ? $details['effective_path'] : '(unavailable)', "\n";
        if (isset($details['version'])) echo '  Version: ', $details['version'], "\n";
        if (isset($details['detail'])) echo '  ', $details['detail'], "\n";
        if (isset($details['os_indication'])) echo '  ', $details['os_indication'], "\n";
    }
    foreach (isset($report['directories']) ? $report['directories'] : [] as $name => $details) echo $details['exists'] && $details['writable'] ? 'PASS ' : 'CHECK ', $name, ' | exists=', $details['exists'] ? 'yes' : 'no', ' | writable=', $details['writable'] ? 'yes' : 'no', "\n";
    if (isset($report['source'])) {
        echo $report['source']['portable_json_scan_passed'] ? 'PASS ' : 'CHECK ', 'JSON source portability: ', count($report['source']['legacy_json_arrows']), ' legacy expressions across ', $report['source']['scanned_files'], " scanned PHP files\n";
        foreach ($report['source']['legacy_json_arrows'] as $hit) echo '  ', $hit['file'], ':', $hit['line'], "\n";
        foreach ($report['source']['compatibility_files'] as $name => $details) echo '  ', $name, ' | manifest=', !isset($details['matches_manifest']) ? 'unavailable' : ($details['matches_manifest'] ? 'matches' : 'DIFFERS'), "\n";
    }
    if (isset($report['database'])) echo 'Database: ', $report['database']['status'], isset($report['database']['version']) ? ' | '.$report['database']['version'] : '', "\n";
    foreach ($report['attention'] as $item) echo 'CHECK ', $item, "\n";
    if (isset($report['web_php_caveat'])) echo $report['web_php_caveat'], "\n";
    if (isset($report['source']['note'])) echo $report['source']['note'], "\n";
    echo "Use --json for the complete structured report. No upload, thumbnail or render success is claimed by these checks.\n";
}
exit(empty($report['attention']) ? 0 : 1);
