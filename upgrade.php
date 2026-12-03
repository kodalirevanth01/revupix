<?php
declare(strict_types=1);
require_once __DIR__.'/../app/billing.php';
require_once __DIR__.'/../app/security.php';
require_once __DIR__.'/../app/hosting-schema.php';
require_once __DIR__.'/../app/brand-settings.php';
require_once __DIR__.'/../app/organizations.php';

$current = user(false);
$error = '';
$ready = workspaces_schema_ready();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$current || $current['role'] !== 'admin') fail('Sign in with an administrator account to update the installation.', 403);
        if (!hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) fail('Refresh this page before applying the update.', 403);
        require_password($_POST);
        hosting_prepare_schema();
        audit('application.workspaces_upgraded', ['workspace_schema_version' => 1], (int) $current['id']);
        header('Location: app.php#team', true, 303);
        exit;
    } catch (Throwable $exception) {
        if (db()->inTransaction()) db()->rollBack();
        $error = $exception instanceof AppError || $exception instanceof HostingSchemaError
            ? $exception->getMessage()
            : 'The database update could not finish. Check the application log and database ALTER permission, then retry; completed additive changes are preserved.';
        error_log('Workspace upgrade failed: '.get_class($exception));
        http_response_code($exception instanceof AppError ? ($exception->getCode() ?: 400) : 500);
    }
}
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en"><head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex"><title>Workspace update · Revupix</title>
  <link rel="stylesheet" href="assets/typography.css?v=20261202">
  <link rel="stylesheet" href="assets/upgrade.css?v=20261202">
  <?php brand_head(); ?>
</head><body>
<main class="upgrade-shell">
  <a href="app.php" class="upgrade-brand"><img src="<?=$escape(brand_logo_url('studio'))?>" alt="<?=$escape(brand_config()['name'])?>"></a>
  <div class="upgrade-grid">
    <section class="upgrade-card">
      <p class="upgrade-kicker">Workspace release · December 2026</p>
      <h1><?=$ready ? 'Your workspace is up to date.' : 'Finish your workspace update.'?></h1>
      <p>Add creator profiles, organization settings, member roles and complete team management to this installation.</p>
      <?php if ($error): ?><div class="upgrade-error" role="alert"><?=$escape($error)?></div><?php endif; ?>
      <?php if ($ready): ?>
        <a class="upgrade-button" href="app.php#team">Open organization & team</a>
      <?php elseif (!$current): ?>
        <p>Sign in with your existing administrator account. You will return here when the studio checks the database version.</p>
        <a class="upgrade-button" href="app.php#login">Sign in to continue</a>
      <?php elseif ($current['role'] !== 'admin'): ?>
        <div class="upgrade-note">An installation administrator needs to apply this update. Your existing files and account remain available after the update.</div>
        <a class="upgrade-link" href="index.php">Return to website</a>
      <?php else: ?>
        <p class="upgrade-note">Use your current administrator password. This update adds fields to the existing database and keeps accounts, media, projects and billing records.</p>
        <form method="post" action="upgrade.php">
          <input type="hidden" name="csrf" value="<?=$escape(csrf())?>">
          <label>Current administrator password<input type="password" name="confirm_password" autocomplete="current-password" required></label>
          <label>Authenticator or recovery code <small>When two-factor authentication requires a fresh verification</small><input name="mfa_code" autocomplete="one-time-code"></label>
          <button class="upgrade-button" type="submit">Apply workspace update</button>
        </form>
      <?php endif; ?>
    </section>
    <aside class="upgrade-details">
      <span class="upgrade-badge">What’s included</span>
      <h2>A workspace that fits the way you create.</h2>
      <ol>
        <li><strong>Creator setup</strong><span>Your workspace name, profile and time zone.</span></li>
        <li><strong>Organization setup</strong><span>Company details, owner controls and membership roles.</span></li>
        <li><strong>Teams and invitations</strong><span>Creative teams, email-bound invitations and shared templates.</span></li>
      </ol>
      <p>The same update is also available from the terminal with <code>php bin/migrate-workspaces.php</code>.</p>
    </aside>
  </div>
</main>
</body></html>
