<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT.'/storage/logs/php.log');
$configFile = ROOT.'/config/example.php';
if (!is_file($configFile)) { http_response_code(503); exit('Configuration is missing. Run bin/install.php from the command line.'); }
$config = require $configFile;
date_default_timezone_set($config['timezone'] ?? 'Asia/Kolkata');
function cfg(string $key, mixed $default = null): mixed { global $config; return $config[$key] ?? $default; }
require_once dirname(ROOT,2).'/app/unified-db.php';
function db(): PDO {
    static $db;
    if (!$db) {
        $db = new BrandPDO(cfg('dsn'), cfg('db_user'), cfg('db_password'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
        $db->exec("SET time_zone = '+00:00'");
    }
    return $db;
}
function query(string $sql, array $params=[]): PDOStatement { $s=db()->prepare($sql); $s->execute($params); return $s; }
function one(string $sql, array $params=[]): ?array { return query($sql,$params)->fetch() ?: null; }
function json_out(mixed $data, int $status=200): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data, JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function fail(string $message, int $code=400): never { throw new AppError($message,$code); }
class AppError extends RuntimeException {}
function body(): array { $v=json_decode(file_get_contents('php://input'),true); if(!is_array($v)) fail('Invalid JSON request.'); return $v; }
function audit(string $action, string $detail='', ?int $user=null): void { query('INSERT INTO audit_logs(user_id,action,detail) VALUES(?,?,?)',[$user ?? (current_user()['id']??null),$action,mb_substr($detail,0,255)]); }
function current_user(): ?array { return unified_brand_user(); }
function require_user(): array { $u=current_user(); if(!$u) fail('Please sign in to continue.',401); return $u; }
function require_admin(): array { $u=require_user(); if($u['role']!=='admin') fail('Administrator access required.',403); return $u; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function verify_csrf(): void { if(!hash_equals(csrf(),$_SERVER['HTTP_X_CSRF_TOKEN']??'')) fail('Your session expired. Refresh the page and try again.',403); }
function own(string $table, int $id, int $uid): array {
    if(!in_array($table,['assets','projects','presets','jobs'],true)) throw new LogicException('Invalid table');
    $extra=in_array($table,['assets','jobs'],true)&&setting('schema_version')==='5'?' AND trashed_at IS NULL':'';
    return one("SELECT * FROM $table WHERE id=? AND user_id=?$extra",[$id,$uid]) ?? fail('Item not found.',404);
}
function storage(string $relative): string {
    if(!preg_match('~^(uploads|exports|tmp|logs)/[a-zA-Z0-9_.-]+$~D',$relative)) throw new RuntimeException('Invalid storage path.');
    return ROOT.'/storage/'.$relative;
}
function clean_name(mixed $name, int $max=150): string { $s=trim((string)$name); if($s===''||mb_strlen($s)>$max) fail("Enter a name between 1 and $max characters."); return $s; }
function password_check(string $password): void { if(strlen($password)<12 || strlen($password)>200) fail('Use a password between 12 and 200 characters.'); }
function upload_limit_mb(): int {
    $limits=[(int)cfg('max_upload_mb',512)*1048576];
    foreach(['upload_max_filesize','post_max_size'] as $key){$bytes=ini_parse_quantity((string)ini_get($key));if($bytes>0)$limits[]=$bytes-($key==='post_max_size'?1048576:0);}
    return max(1,(int)floor(min($limits)/1048576));
}
function validate_layers(mixed $layers,int $uid): array {
    if(!is_array($layers)||count($layers)>20) fail('A project supports up to 20 watermark layers.');
    $result=[];
    foreach($layers as $l) {
        if(!is_array($l)) fail('Invalid watermark layer.');
        $a=own('assets',(int)($l['asset_id']??0),$uid);
        if($a['kind']!=='logo') fail('Watermark layers must use a logo from your library.');
        $n=['asset_id'=>(int)$a['id'],'name'=>mb_substr((string)($l['name']??$a['name']),0,100),'visible'=>(bool)($l['visible']??true),'locked'=>(bool)($l['locked']??false)];
        foreach(['x'=>[0,1,.8],'y'=>[0,1,.8],'width'=>[.01,1,.2],'rotation'=>[-180,180,0],'opacity'=>[0,1,1],'start'=>[0,86400,0],'end'=>[0,86400,0],'fade_in'=>[0,10,0],'fade_out'=>[0,10,0],'padding'=>[0,.15,.025],'plate_opacity'=>[0,1,.92]] as $k=>[$min,$max,$default]) {
            $v=$l[$k]??$default; if(!is_numeric($v)||!is_finite((float)$v)) fail('Invalid layer '.$k); $n[$k]=max($min,min($max,(float)$v));
        }
        if($n['end']>0 && $n['end']<=$n['start']) fail('Layer end time must be after its start time.');
        $n['plate']=$l['plate']??'none';if(!in_array($n['plate'],['none','white','black'],true))fail('Choose a valid logo background.');
        $tile=(int)($l['tile']??1);if(!in_array($tile,[1,2,3,4],true))fail('Choose a 1–4 tile grid.');$n['tile']=$tile;$n['keyframes']=[];$frames=$l['keyframes']??[];if(!is_array($frames)||count($frames)>8)fail('Use up to eight keyframes.');$previous=-1;
        foreach($frames as $f){$frame=[];foreach(['t'=>[0,21600],'x'=>[0,1],'y'=>[0,1],'scale'=>[.1,3]] as $key=>[$lo,$hi])$frame[$key]=numeric_value($f[$key]??($key==='scale'?1:-1),$lo,$hi,'keyframe '.$key);if($frame['t']<=$previous)fail('Keyframe times must increase.');$previous=$frame['t'];$n['keyframes'][]=$frame;}
        if($tile>1&&$frames)fail('Use animation or a repeated pattern on each layer.');
        $result[]=$n;
    }
    if(array_sum(array_map(fn($l)=>$l['tile']*$l['tile'],$result))>80)fail('Use at most 80 total watermark instances.');return $result;
}
function setting(string $name,string $default=''): string { return one('SELECT value FROM settings WHERE name=?',[$name])['value']??$default; }
function set_setting(string $name,string $value): void { query('INSERT INTO settings(name,value) VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)',[$name,$value]); }
require_once __DIR__.'/security.php';
require_once __DIR__.'/studio.php';
require_once __DIR__.'/batch.php';
require_once __DIR__.'/premium.php';
require_once __DIR__.'/premium-assets.php';
require_once __DIR__.'/premium-batch.php';
if(PHP_SAPI!=='cli') {
    header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
    session_name('watermark_remover');
    session_save_path(dirname(ROOT,2).'/storage/sessions');ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
    $cookiePath=preg_replace('~/brand$~','',str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/')));
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','path'=>rtrim($cookiePath,'/').'/']);
    session_start();
    if(isset($_SESSION['last_seen'])&&time()-$_SESSION['last_seen']>28800){$_SESSION=[];session_regenerate_id(true);}$_SESSION['last_seen']=time();
    if(is_file(dirname(ROOT,2).'/storage/maintenance')){http_response_code(503);exit('Workspace maintenance is in progress.');}
}

require_once __DIR__.'/unified.php';

if(PHP_SAPI!=='cli'&&platform_setting('force_https',false)&&!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)&&(empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off')){http_response_code(403);exit('Use the configured HTTPS workspace address.');}
