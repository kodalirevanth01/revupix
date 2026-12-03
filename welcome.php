<?php
declare(strict_types=1);

require_once __DIR__.'/../app/hosting-entry.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; font-src 'self'; script-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Content-Type: text/html; charset=utf-8');

$error = '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            hosting_welcome_submit($_POST);
        } catch (HostingSetupError $exception) {
            $error = $exception->getMessage();
            $status = $exception->getCode();
            http_response_code($status >= 400 && $status <= 599 ? $status : 422);
        }
    }
    $model = hosting_welcome_model();
} catch (Throwable $exception) {
    error_log('Studio sign-in error: '.get_class($exception).' in '.basename($exception->getFile()).' line '.$exception->getLine());
    $model = ['step' => 'unavailable'];
}

$step = $model['step'];
if ($step === 'installed') {
    header('Location: app.php', true, 303);
    exit;
}
if ($step === 'unavailable') http_response_code(503);
if ($step === 'https') http_response_code(403);
$error = $error ?: ($model['error'] ?? '');
$heading = match ($step) {
    'signin' => 'Sign in to your studio',
    'database' => 'Connect your database',
    'prepare' => 'Finish opening your studio',
    'https' => 'Open the secure studio',
    default => 'Studio temporarily unavailable',
};
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$previous = static function (string $field, string $fallback = '') use ($escape): string {
    $value = $_POST[$field] ?? $fallback;
    return $escape(is_string($value) ? $value : $fallback);
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $escape($heading) ?> · Revupix</title>
    <link rel="icon" href="assets/revupix/icon.png" type="image/png">
    <link rel="stylesheet" href="assets/typography.css">
    <link rel="stylesheet" href="assets/hosting-welcome.css">
</head>
<body>
<main class="welcome">
    <div class="welcome-brand">
        <div class="wordmark">
            <img src="assets/revupix/wordmark.png" alt="Revupix" width="194" height="45">
            <span>By Revuteck</span>
        </div>
    </div>
    <section class="welcome-content" aria-labelledby="welcome-heading">
        <div class="welcome-panel">
            <h1 id="welcome-heading"><?= $escape($heading) ?></h1>
            <?php if ($step === 'signin'): ?>
                <p>Use the owner login from <strong>Revupix-Owner-Login.txt</strong> on your computer.</p>
            <?php elseif ($step === 'database'): ?>
                <p>Enter the MySQL details for this website. In Hostinger, find them in hPanel under <strong>Databases</strong>.</p>
            <?php elseif ($step === 'prepare'): ?>
                <p>Resume preparing your studio using its saved database connection.</p>
            <?php elseif ($step === 'https'): ?>
                <p>Open this website using HTTPS. If it is already open over HTTPS, ask your host to pass the secure connection through to PHP.</p>
            <?php elseif (!$error): ?>
                <p>Try again in a moment. If this continues, check the PHP error log for this website in your hosting panel.</p>
            <?php endif ?>

            <?php if ($error !== ''): ?>
                <p class="error" role="alert"><?= $escape((string)$error) ?></p>
            <?php endif ?>

            <?php if (in_array($step, ['signin', 'database', 'prepare'], true)): ?>
                <form action="welcome.php" method="post">
                    <input type="hidden" name="csrf" value="<?= $escape(hosting_csrf()) ?>">
                    <input type="hidden" name="action" value="<?= $escape($step) ?>">
                    <?php if ($step === 'signin'): ?>
                        <label>Owner email<input type="email" name="email" autocomplete="username" maxlength="190" required value="<?= $previous('email') ?>"></label>
                        <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
                        <button type="submit">Sign in</button>
                    <?php elseif ($step === 'database'): ?>
                        <label>Database name<input name="database" autocomplete="off" autocapitalize="none" spellcheck="false" required value="<?= $previous('database') ?>"></label>
                        <label>Database username<input name="username" autocomplete="off" autocapitalize="none" spellcheck="false" required value="<?= $previous('username') ?>"></label>
                        <label>Database password<input type="password" name="db_password" autocomplete="off" required></label>
                        <details<?= ($previous('host', 'localhost') !== 'localhost' || $previous('port', '3306') !== '3306') ? ' open' : '' ?>>
                            <summary>Database host and port</summary>
                            <div class="connection">
                                <label>Host<input name="host" autocomplete="off" autocapitalize="none" spellcheck="false" required value="<?= $previous('host', 'localhost') ?>"></label>
                                <label>Port<input type="number" name="port" min="1" max="65535" required value="<?= $previous('port', '3306') ?>"></label>
                            </div>
                        </details>
                        <button type="submit">Connect and continue</button>
                    <?php else: ?>
                        <button type="submit">Continue to studio</button>
                    <?php endif ?>
                </form>
            <?php elseif ($step === 'unavailable'): ?>
                <a href="welcome.php">Try again</a>
            <?php endif ?>
        </div>
    </section>
</main>
</body>
</html>
