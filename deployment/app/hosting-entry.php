<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';

class HostingSetupError extends RuntimeException {}

function hosting_csrf(): string { return csrf(); }

function hosting_identity(): array {
    return require ROOT.'/config/hosting-owner.php';
}

function hosting_local_request(): bool {
    $peer = $_SERVER['REMOTE_ADDR'] ?? '';
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    return in_array($peer, ['127.0.0.1', '::1'], true)
        && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/D', $host)
        && !isset($_SERVER['HTTP_FORWARDED']) && !isset($_SERVER['HTTP_X_FORWARDED_FOR'])
        && !isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && !isset($_SERVER['HTTP_X_FORWARDED_HOST']);
}

function hosting_has_accounts(): bool {
    if (!is_file(ROOT.'/config/local.php')) return false;
    try {
        return (bool)sql('SELECT 1 FROM users LIMIT 1')->fetchColumn();
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? 0) == 1146) return false;
        throw $error;
    }
}

function hosting_route_entry(): void {
    if (!is_file(ROOT.'/config/hosting-owner.php')) return;
    try {
        if (hosting_has_accounts()) return;
    } catch (Throwable $error) {
        error_log('Revupix startup could not open the configured account table ('.get_class($error).').');
    }
    header('Location: welcome.php', true, 302);
    exit;
}

function hosting_welcome_model(): array {
    if (!is_file(ROOT.'/config/hosting-owner.php')) return ['step'=>'installed'];
    if (!request_is_https() && !hosting_local_request()) return ['step'=>'https'];
    try {
        if (hosting_has_accounts()) return ['step'=>'installed'];
    } catch (Throwable $error) {
        return ['step'=>'unavailable', 'error'=>'Revupix could not open the database connection already saved on this host. Check that its MySQL service and database user are available, then reload.'];
    }
    $owner = hosting_identity();
    $grant = $_SESSION['hosting_install_grant'] ?? [];
    if (($grant['until'] ?? 0) <= time() || !hash_equals(hash('sha256',$owner['hash']), $grant['identity'] ?? '')) {
        return ['step'=>'signin'];
    }
    return ['step'=>is_file(ROOT.'/config/local.php') ? 'prepare' : 'database'];
}

/** A fresh connection is accepted only after the operator signs in, and only if none is configured. */
function hosting_save_database(array $post): void {
    if (is_file(ROOT.'/config/local.php')) throw new HostingSetupError('The database is already connected. Reload to continue.');
    $host = trim((string)($post['host'] ?? 'localhost'));
    $name = trim((string)($post['database'] ?? ''));
    $user = trim((string)($post['username'] ?? ''));
    $password = (string)($post['db_password'] ?? '');
    $port = filter_var($post['port'] ?? 3306, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]);
    if (!$port || !preg_match('/^[a-z0-9.-]{1,253}$/iD', $host) || !preg_match('/^[a-z0-9_$-]{1,64}$/iD', $name) || $user==='') {
        throw new HostingSetupError('Enter the database name, username, host and port supplied by your hosting account.');
    }
    $dsn = "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4";
    try {
        $test = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT=>5]);
        require_once __DIR__.'/hosting-schema.php';
        hosting_validate_database($test);
    } catch (HostingSchemaError $error) {
        throw new HostingSetupError($error->getMessage());
    } catch (PDOException $error) {
        throw new HostingSetupError('MySQL could not open that database. Check the name, username and password in your hosting account.');
    }
    $config = require ROOT.'/config/hosting.php';
    $config['dsn']=$dsn; $config['db_user']=$user; $config['db_password']=$password;
    $dir = ROOT.'/config';
    $lock = @fopen(ROOT.'/storage/db-install.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new HostingSetupError('The hosting account must allow PHP to write to the project storage folder.');
    $temp = $dir.'/.install-'.bin2hex(random_bytes(12)).'.php';
    try {
        if (file_exists($dir.'/local.php') || is_link($dir.'/local.php')) throw new HostingSetupError('A database connection already exists. Reload to continue.');
        $contents = "<?php\nreturn ".var_export($config,true).";\n";
        $mask = umask(0077);
        try { $written = @file_put_contents($temp,$contents,LOCK_EX); } finally { umask($mask); }
        if ($written !== strlen($contents) || !@rename($temp,$dir.'/local.php')) throw new HostingSetupError('PHP needs write access to the project config folder to save this connection.');
    } finally {
        if (file_exists($temp)) @unlink($temp);
        flock($lock,LOCK_UN); fclose($lock);
    }
}

function hosting_finish_signin(): never {
    require_once __DIR__.'/hosting-schema.php';
    $installed = false;
    if (hosting_has_accounts()) {
        unset($_SESSION['hosting_install_grant']);
    } else {
        try { hosting_prepare_schema(); }
        catch (HostingSchemaError $error) { throw new HostingSetupError($error->getMessage()); }
        catch (PDOException $error) {
            error_log('Revupix database preparation failed with driver code '.((int)($error->errorInfo[1] ?? 0)).'.');
            throw new HostingSetupError('MySQL could not finish preparing the studio. Check that the database user can create and update tables, then try again.');
        }
        if (!(int)sql("SELECT GET_LOCK('wr-initial-admin',10)")->fetchColumn()) throw new HostingSetupError('Another sign-in is finishing. Please try again.');
        try {
            if (!hosting_has_accounts()) {
                $owner = hosting_identity();
                db()->beginTransaction();
                try {
                    sql("INSERT INTO users(name,email,password,role,is_owner) VALUES(?,?,?,'admin',1)", [$owner['name'],$owner['email'],$owner['hash']]);
                    $id=(int)db()->lastInsertId();
                    $installed = sql('SELECT * FROM users WHERE id=?',[$id])->fetch();
                    $publicUrl = sql("SELECT value_json FROM settings WHERE name='public_url'")->fetchColumn();
                    // Only a successful owner sign-in can replace the factory localhost URL.
                    $host = $_SERVER['HTTP_HOST'] ?? '';
                    $path = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/welcome.php'),'/');
                    if (request_is_https() && in_array(json_decode($publicUrl ?: 'null',true),[null,'','http://localhost/watermark-remover/public'],true)
                        && preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/iD',$host) && preg_match('~^(/[a-z0-9._%/-]*)?$~iD',$path)) {
                        sql("INSERT INTO settings(name,value_json) VALUES('public_url',?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)",[json_encode('https://'.$host.$path,JSON_THROW_ON_ERROR)]);
                    }
                    db()->commit();
                } catch (Throwable $error) {
                    if (db()->inTransaction()) db()->rollBack();
                    throw $error;
                }
            }
        } finally { sql("SELECT RELEASE_LOCK('wr-initial-admin')"); }
        unset($_SESSION['hosting_install_grant']);
        if ($installed) login_as($installed);
    }
    header('Location: app.php',true,303);
    exit;
}

function hosting_welcome_submit(array $post): void {
    if (!hash_equals(csrf(),(string)($post['csrf'] ?? ''))) throw new HostingSetupError('This sign-in page has expired. Reload and try again.');
    $step=hosting_welcome_model()['step'];
    if ($step==='installed') { header('Location: app.php',true,303); exit; }
    $action=$post['action'] ?? '';
    if ($action!==$step || !in_array($step,['signin','database','prepare'],true)) throw new HostingSetupError('Reload this page to continue.');
    if ($step==='signin') {
        $attempts = $_SESSION['hosting_signin_attempts'] ?? ['count'=>0, 'until'=>0];
        if ($attempts['until'] <= time()) $attempts = ['count'=>0, 'until'=>time()+600];
        if ($attempts['count'] >= 10) throw new HostingSetupError('Too many sign-in attempts. Try again in 10 minutes.', 429);
        $owner=hosting_identity(); $password=(string)($post['password'] ?? '');
        if (!password_verify($password,$owner['hash']) || strcasecmp(trim((string)($post['email'] ?? '')),$owner['email'])!==0) {
            $attempts['count']++;
            $_SESSION['hosting_signin_attempts']=$attempts;
            throw new HostingSetupError('Check the owner email and password in your private login file.');
        }
        unset($_SESSION['hosting_signin_attempts']);
        session_regenerate_id(true);
        $_SESSION['csrf']=bin2hex(random_bytes(24));
        $_SESSION['hosting_install_grant']=['until'=>time()+900, 'identity'=>hash('sha256',$owner['hash'])];
        if (!is_file(ROOT.'/config/local.php')) { header('Location: welcome.php',true,303);exit; }
    }
    if ($step==='database') hosting_save_database($post);
    hosting_finish_signin();
}
