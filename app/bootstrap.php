<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';
date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php.log');
function cfg(string $key): mixed {
    static $config;
    if ($config === null) {
        if (!is_file(ROOT . '/config/local.php')) throw new RuntimeException('Run bin/install.php to configure Watermark Remover.');
        require_once __DIR__.'/hosting-tools.php';
        $config = hosting_runtime_paths(require ROOT.'/config/local.php');
    }
    if (in_array($key,['ffmpeg','ffprobe','python','php'],true)) {
        static $runtimeOverrides;
        if ($runtimeOverrides === null) {
            $runtimeOverrides=[];
            try {
                $value=db()->query("SELECT value_json FROM settings WHERE name='runtime_binaries'")->fetchColumn();
                $decoded=$value===false?[]:json_decode($value,true);
                if(is_array($decoded))$runtimeOverrides=$decoded;
            } catch (PDOException $error) { /* Fresh installation: keep file-based executable paths. */ }
        }
        if(isset($runtimeOverrides[$key])&&is_string($runtimeOverrides[$key])&&$runtimeOverrides[$key]!=='')return $runtimeOverrides[$key];
    }
    return $config[$key] ?? null;
}
function request_is_https(): bool {
    if (isset($_SERVER['HTTPS']) && !in_array(strtolower((string)$_SERVER['HTTPS']), ['', 'off', '0'], true)) return true;
    return is_file(ROOT.'/config/local.php')
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', cfg('trusted_proxies') ?? [], true);
}
function db(bool $reconnect = false): PDO {
    static $db;
    if ($reconnect) $db = null;
    if($db)return $db;
    $db = new PDO(cfg('dsn'), cfg('db_user'), cfg('db_password'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $db->exec("SET time_zone='+00:00'");return $db;
}
function sql(string $query, array $params = []): PDOStatement {
    $stmt = db()->prepare($query); $stmt->execute($params); return $stmt;
}
function account_maintenance_lock_name(): string {
    return 'revupix_maintenance_'.substr(hash('sha256',(string)sql('SELECT DATABASE()')->fetchColumn()),0,40);
}
function fail(string $message, int $status = 400): never { throw new AppError($message, $status); }
class AppError extends RuntimeException {}
function json_response(array $data, int $status = 200): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
function input(): array {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) fail('Invalid request.');
    return $data;
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(24)); }
function check_csrf(): void {
    if(!empty($_SERVER['HTTP_AUTHORIZATION'])){token_user();return;}
    if (!hash_equals(csrf(), $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) fail('Please refresh the page and try again.', 403);
}
function user(bool $required = true): ?array {
    if(!empty($_SERVER['HTTP_AUTHORIZATION']))return token_user();
    $id = $_SESSION['uid'] ?? 0;
    $user = $id ? sql('SELECT id,name,email,role,active,session_version FROM users WHERE id=?', [$id])->fetch() : false;
    if (!$user || !$user['active'] || $user['session_version'] !== ($_SESSION['version'] ?? null)) {
        unset($_SESSION['uid'], $_SESSION['version']);
        if ($required) fail('Please sign in to continue.', 401);
        return null;
    }
    require_once __DIR__.'/saas-auth.php';
    $script=basename($_SERVER['SCRIPT_NAME']??'');$action=(string)($_GET['action']??($script==='api.php'?'state':'bootstrap'));
    $allowed=$script==='api.php'?['state','logout','password']:($script==='product-api.php'?['bootstrap','account.password','security.state']:[]);
    if(!in_array($action,$allowed,true))saas_require_password_change_clear((int)$user['id']);
    $user['password_change_required']=saas_password_change_required((int)$user['id']);
    unset($user['session_version'], $user['active']); return $user;
}
function token_user():array{
    $header=$_SERVER['HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer (wr_[a-f0-9]{64})$/',$header,$match))fail('Invalid device token.',401);
    $script=basename($_SERVER['SCRIPT_NAME']??'');$action=$_GET['action']??'state';
    $allowed=$script==='api.php'?['state','batch','batch.create','upload.start','upload.chunk','upload.finish','upload.offset']:($script==='product-api.php'?['batch.uploading','queue.state','usage','bootstrap','batch','presets','preset.save','preset.delete','workspace.save','queue','cancel','priority','task','jobs','storage']:[]);
    if(!in_array($script,['file.php','download.php'],true)&&!in_array($action,$allowed,true))fail('Device tokens cannot perform this action.',403);
    $u=sql('SELECT u.id,u.name,u.email,u.role,u.active,u.session_version,t.id AS token_id,t.session_version AS token_version FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.expires_at>UTC_TIMESTAMP()',[hash('sha256',$match[1])])->fetch();
    if(!$u||!$u['active']||(int)$u['session_version']!==(int)$u['token_version'])fail('Device token expired or revoked. Connect again.',401);
    require_once __DIR__.'/saas-auth.php';saas_require_password_change_clear((int)$u['id']);
    sql('UPDATE api_tokens SET last_used_at=UTC_TIMESTAMP() WHERE id=? AND (last_used_at IS NULL OR last_used_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE))',[$u['token_id']]);
    unset($u['token_id'],$u['token_version'],$u['session_version'],$u['active']);return $u;
}
function admin(): array { $u = user(); if ($u['role'] !== 'admin') fail('Administrator access required.', 403); return $u; }
function login_as(array $u): void {
    session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; $_SESSION['version'] = (int)$u['session_version'];
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}
function own_batch(int $id, int $uid): array {
    $b = sql('SELECT * FROM batches WHERE id=? AND user_id=?', [$id, $uid])->fetch();
    if (!$b) fail('Batch not found.', 404); return $b;
}
function own_media(int $id, int $uid): array {
    $m = sql('SELECT m.*,b.user_id,b.mask_json AS batch_mask,b.areas_json AS batch_areas,b.options_json AS batch_options FROM media m JOIN batches b ON b.id=m.batch_id WHERE m.id=? AND b.user_id=?', [$id,$uid])->fetch();
    if (!$m) fail('File not found.', 404); return $m;
}
function media_path(array $m, string $type): string {
    $ext = $m['kind'] === 'video' ? 'mp4' : 'png';
    return match($type) {
        'source' => ROOT . '/storage/uploads/' . $m['token'] . '.media',
        'partial' => ROOT . '/storage/uploads/' . $m['token'] . '.part',
        'lock' => ROOT . '/storage/uploads/' . $m['token'] . '.lock',
        'output' => ROOT . '/storage/outputs/' . $m['token'] . '.' . $ext,
        'preview' => ROOT . '/storage/previews/' . $m['token'] . '.' . $ext,
        'live' => ROOT.'/storage/tracking/'.$m['token'].'.live.jpg',
        'clean_thumb' => ROOT.'/storage/thumbs/'.$m['token'].'.cleaned.jpg',
        'thumb' => ROOT . '/storage/thumbs/' . $m['token'] . '.jpg',
        default => throw new RuntimeException('Invalid media path'),
    };
}
function valid_mask(mixed $mask): array {
    if (!is_array($mask)) fail('Select a watermark area first.');
    $out = [];
    foreach (['x','y','w','h'] as $key) {
        if (!isset($mask[$key]) || !is_numeric($mask[$key])) fail('Invalid watermark area.');
        $out[$key] = round((float)$mask[$key], 6);
        if (!is_finite($out[$key]) || $out[$key] < 0 || $out[$key] > 1) fail('The area must stay inside the image.');
    }
    if ($out['w'] < .002 || $out['h'] < .002 || $out['w'] * $out['h'] > .25 || $out['x']+$out['w'] > 1.000001 || $out['y']+$out['h'] > 1.000001) fail('Select a smaller area fully inside the image (maximum 25% of the frame).');
    return $out;
}
function sample_mask(): array { return ['x'=>855/1080,'y'=>1695/1920,'w'=>90/1080,'h'=>90/1920]; }
function clean_name(string $name, int $limit = 200): string {
    return mb_substr(trim(preg_replace('/[\x00-\x1f\x7f\/\\\\]/u', '_', $name)), 0, $limit);
}
function user_fields(array $d): array {
    $name = clean_name((string)($d['name'] ?? ''),100); $email = strtolower(trim((string)($d['email'] ?? '')));
    $password = (string)($d['password'] ?? '');
    if ($name === '' || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190) fail('Enter a name and valid email address.');
    if (strlen($password)<12 || strlen($password)>72) fail('Use a password between 12 and 72 characters.');
    return [$name,$email,password_hash($password,PASSWORD_DEFAULT)];
}
function worker_online(): bool {
    $file = ROOT . '/storage/worker-heartbeat'; clearstatcache(true,$file);
    if (!is_file($file)) return false;
    $age = time() - (int) filemtime($file);
    return $age >= -5 && $age < 20;
}
function public_media(array $m): array {
    unset($m['token'],$m['batch_mask'],$m['batch_areas'],$m['batch_options'],$m['user_id']);
    $m['mask'] = $m['mask_json'] ? json_decode($m['mask_json'],true) : null; unset($m['mask_json']);
    foreach(['areas','options','detection','health','automation','processing','quality']as $k){$m[$k]=!empty($m[$k.'_json'])?json_decode($m[$k.'_json'],true):null;unset($m[$k.'_json']);}
    $m['auto_wait_until']=null;
    if (($m['processing']['stage']??'')==='waiting_allowance') {
        $m['auto_wait_until']=$m['processing']['until'];
        $m['processing']=['stage'=>'waiting_allowance','until'=>$m['auto_wait_until']];
    }
    $m['tracked']=!empty($m['track_json']);unset($m['track_json'],$m['charge_key']);return $m;
}
if (PHP_SAPI !== 'cli') {
    if(is_file(ROOT.'/storage/maintenance')){http_response_code(503);header('Content-Type: application/json');echo json_encode(['error'=>'Maintenance is in progress. Please try again shortly.']);exit;}
    header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY'); header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' blob: data:; media-src 'self' blob:; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    session_name('watermark_remover');
    // Use the same session directory before and after a fresh browser installation.
    if (is_file(ROOT.'/config/hosting-owner.php') && !is_dir(ROOT.'/storage/sessions')) {
        @mkdir(ROOT.'/storage/sessions', 0770, true);
    }
    if(is_dir(ROOT.'/storage/sessions'))session_save_path(ROOT.'/storage/sessions');
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
    $cookiePath = str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $cookiePath=preg_replace('~/brand$~','',$cookiePath);
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>request_is_https(),'path'=>rtrim($cookiePath,'/').'/']);
    session_start();
    if(isset($_SESSION['last_seen'])&&time()-$_SESSION['last_seen']>28800){$_SESSION=[];session_regenerate_id(true);}$_SESSION['last_seen']=time();
}
