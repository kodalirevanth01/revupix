<?php
require_once __DIR__.'/product.php';
require_once __DIR__.'/brand-settings.php';
function unified_entry():void {
    // Old bookmarks keep their fragment through the redirect to the workspace.
    if (($_GET['workspace'] ?? '') !== '1' || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document') {
        $destination = isset($_GET['drive']) ? '../app.php#brand/premium/drive' : '../app.php?entry=brand';
        header('Location: '.$destination, true, 302);
        exit;
    }
    // Only this private editor document can appear inside our own workspace.
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' blob: data:; media-src 'self' blob:; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'self'; form-action 'self'");
    if (!user(false)) {
        http_response_code(401);
        echo '<!doctype html><html lang="en" data-brand-session-expired><title>Session expired</title><p>Your session has expired. <a href="../app.php" target="_top">Sign in to '.htmlspecialchars(brand_config()['name'],ENT_QUOTES,'UTF-8').'</a></p></html>';
        exit;
    }
    session_write_close();
}
