<?php
declare(strict_types=1);

require_once __DIR__.'/product.php';

function initial_owner_mode(): string {
    $peer = $_SERVER['REMOTE_ADDR'] ?? '';
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $localHost = preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/D', $host);
    $proxied = isset($_SERVER['HTTP_FORWARDED']) || isset($_SERVER['HTTP_X_FORWARDED_FOR'])
        || isset($_SERVER['HTTP_X_FORWARDED_HOST']) || isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
        || isset($_SERVER['HTTP_X_REAL_IP']) || in_array($peer, cfg('trusted_proxies') ?? [], true);
    if (!cfg('hosted_installation') && !$proxied && $localHost && in_array($peer, ['127.0.0.1', '::1'], true)) {
        return 'local';
    }
    return request_is_https() ? 'hosted' : 'https_required';
}

/** Only the hosting operator can place this browser session's marker in the private config directory. */
function initial_owner_state(): array {
    $empty = !sql('SELECT 1 FROM users LIMIT 1')->fetchColumn();
    if (is_file(ROOT.'/config/hosting-owner.php')) {
        return ['setup'=>$empty, 'setup_mode'=>$empty ? 'owner_login' : null, 'setup_proof_file'=>null];
    }
    $mode = $empty ? initial_owner_mode() : null;
    $filename = null;
    if ($mode === 'hosted') {
        if (($_SESSION['initial_owner']['expires'] ?? 0) <= time()) {
            $_SESSION['initial_owner'] = [
                'file' => 'revupix-owner-'.bin2hex(random_bytes(16)).'.php',
                'expires' => time() + 1800,
            ];
        }
        $filename = $_SESSION['initial_owner']['file'];
    } else {
        unset($_SESSION['initial_owner']);
    }
    return ['setup' => $empty, 'setup_mode' => $mode, 'setup_proof_file' => $filename];
}

function initial_owner_web_proof(): ?string {
    if (is_file(ROOT.'/config/hosting-owner.php')) fail('Open the studio and sign in with the owner login supplied with this installation.',403);
    $mode = initial_owner_mode();
    if ($mode === 'local') return null;
    if ($mode !== 'hosted') fail('Open this studio over HTTPS to set up the owner account.', 403);
    $proof = $_SESSION['initial_owner'] ?? [];
    if (($proof['expires'] ?? 0) <= time()) {
        unset($_SESSION['initial_owner']);
        fail('The setup session has expired. Refresh the setup instructions to get a new filename.', 403);
    }
    $path = ROOT.'/config/'.$proof['file'];
    clearstatcache(true, $path);
    if (!is_file($path) || is_link($path) || filesize($path) !== 0) {
        fail('Create the empty file shown on this page in the hosting account’s config folder, then try again.', 403);
    }
    return $path;
}

function create_initial_owner(array $data): int {
    // Both the terminal and browser entry points must serialize the first-owner check and insert.
    if (!(int)sql("SELECT GET_LOCK('wr-initial-admin',10)")->fetchColumn()) fail('Setup is busy. Try again.', 409);
    try {
        $cli = PHP_SAPI === 'cli';
        $existing = $cli ? "SELECT 1 FROM users WHERE role='admin' LIMIT 1" : 'SELECT 1 FROM users LIMIT 1';
        if (sql($existing)->fetchColumn()) fail('An administrator already exists or setup has closed. Sign in to continue.', 409);
        $marker = $cli ? null : initial_owner_web_proof();
        $fields = user_fields($data);
        sql("INSERT INTO users(name,email,password,role,is_owner,email_verified_at,created_ip)
             VALUES(?,?,?,'admin',1,?,?)",
            [...$fields, $cli ? gmdate('Y-m-d H:i:s') : null, identity_hash($cli ? 'local-cli-setup' : client_ip())]);
        $id = (int)db()->lastInsertId();
        if (!$cli) {
            unset($_SESSION['initial_owner']);
            // Some hosts keep config read-only for PHP. An expired session or an existing owner invalidates the file.
            if ($marker !== null && !@unlink($marker)) error_log('Initial owner created. The hosting operator can remove the empty setup verification file.');
        }
        return $id;
    } finally {
        sql("SELECT RELEASE_LOCK('wr-initial-admin')");
    }
}
