<?php
declare(strict_types=1);
// Pure diagnostic source fixtures: no application configuration, database or provider access.
if (PHP_SAPI !== 'cli') exit(1);
define('REVUPIX_MEDIA_DIAGNOSTIC_LIBRARY_ONLY', true);
require __DIR__.'/../bin/diagnose-media.php';
$fixture = sys_get_temp_dir().'/revupix-diagnostic-'.bin2hex(random_bytes(8));
$checks = 0;
function diagnostic_check(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL '.$label);
    $checks++;
}
try {
    foreach (['app', 'bin/app'] as $dir) if (!mkdir($fixture.'/'.$dir, 0700, true) && !is_dir($fixture.'/'.$dir)) throw new RuntimeException('Cannot create isolated fixture.');
    $legacy = <<<'SOURCE'
<?php
// Explanatory comment: m.processing_json->>'$.ignored'
function fixture() {
    return "SELECT m.processing_json->>'$.stage' FROM media m";
}
SOURCE;
    $portable = <<<'SOURCE'
<?php
function fixture_portable() {
    return "SELECT JSON_UNQUOTE(JSON_EXTRACT(m.processing_json,'$.stage')) FROM media m";
}
SOURCE;
    file_put_contents($fixture.'/app/auto-wait.php', $legacy);
    file_put_contents($fixture.'/app/account-allowance.php', $portable);
    file_put_contents($fixture.'/app/experience.php', $portable);
    file_put_contents($fixture.'/bin/app/old.php', $legacy);
    file_put_contents($fixture.'/README.md', "# Revupix\n## Current release: 20261203.1\n");
    $report = media_diagnostic_source($fixture);
    diagnostic_check($report['release'] === '20261203.1' && strpos($report['release_source'], 'README.md') === 0, 'Missing manifest uses explicitly qualified README release');
    diagnostic_check($report['scanned_files'] === 3, 'Nested accidental application copy is excluded');
    diagnostic_check(count($report['legacy_json_arrows']) === 1, 'SQL string operator is detected but explanatory comment is ignored');
    diagnostic_check($report['legacy_json_arrows'][0] === ['file' => 'app/auto-wait.php', 'line' => 4], 'Legacy query location is accurate');
    diagnostic_check(!$report['portable_json_scan_passed'], 'A remaining incompatible expression prevents a source pass');
    diagnostic_check($report['compatibility_files']['app/account-allowance.php']['portable_json_expressions'] === 1, 'Portable extraction is counted');
    diagnostic_check($report['compatibility_files']['app/experience.php']['matches_manifest'] === null, 'No manifest does not claim verified deployment integrity');

    file_put_contents($fixture.'/app/auto-wait.php', $portable);
    $manifest = ['release' => '20261204.2', 'files' => [
        'app/auto-wait.php' => ['sha256' => hash('sha256', $portable)],
        'app/account-allowance.php' => ['sha256' => hash('sha256', $legacy)],
    ]];
    file_put_contents($fixture.'/BUILD_MANIFEST.json', json_encode($manifest));
    $report = media_diagnostic_source($fixture);
    diagnostic_check($report['release'] === '20261204.2' && $report['release_source'] === 'BUILD_MANIFEST.json', 'Actual packaged manifest takes precedence over README');
    diagnostic_check($report['portable_json_scan_passed'], 'Portable fixture passes even with ignored stale nested copy');
    diagnostic_check($report['compatibility_files']['app/auto-wait.php']['matches_manifest'] === true, 'Unchanged package source matches its expected hash');
    diagnostic_check($report['compatibility_files']['app/account-allowance.php']['matches_manifest'] === false, 'Mixed deployed source is explicitly detected');
    unlink($fixture.'/app/experience.php');
    $report = media_diagnostic_source($fixture);
    diagnostic_check(!empty($report['compatibility_files']['app/experience.php']['missing_or_unreadable']), 'Missing critical compatibility file is reported');

    $safe = media_diagnostic_error(new RuntimeException('secret-password-value mysql://private-host/account', 500));
    diagnostic_check($safe === ['type' => 'RuntimeException'], 'Exceptions cannot disclose credentials, connection strings or messages');
    diagnostic_check(strpos(json_encode($safe), 'secret-password-value') === false, 'Serialized diagnostic errors exclude raw secret text');
    echo "PASS $checks diagnostic fixture contracts. No configuration, database, media process or network was accessed.\n";
} finally {
    foreach (['app/auto-wait.php', 'app/account-allowance.php', 'app/experience.php', 'bin/app/old.php', 'README.md', 'BUILD_MANIFEST.json'] as $relative) if (is_file($fixture.'/'.$relative)) unlink($fixture.'/'.$relative);
    foreach (['bin/app', 'bin', 'app'] as $dir) if (is_dir($fixture.'/'.$dir)) rmdir($fixture.'/'.$dir);
    if (is_dir($fixture)) rmdir($fixture);
}
