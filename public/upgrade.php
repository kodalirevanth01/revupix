<?php
declare(strict_types=1);
require_once __DIR__.'/../app/billing.php';
require_once __DIR__.'/../app/security.php';
require_once __DIR__.'/../app/hosting-schema.php';
require_once __DIR__.'/../app/brand-settings.php';
require_once __DIR__.'/../app/organizations.php';

try{$current=user(false);}catch(AppError $error){if($error->getCode()===428){header('Location: app.php#account/password',true,303);exit;}throw $error;}
$isOwner=$current&&(bool)sql('SELECT is_owner FROM users WHERE id=?',[$current['id']])->fetchColumn();
$error = '';
$ready = hosting_schema_ready();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$current || $current['role'] !== 'admin' || !$isOwner) fail('Sign in with the SaaS owner account to update the installation.', 403);
        if (!hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) fail('Refresh this page before applying the update.', 403);
        require_password($_POST);
        hosting_prepare_schema();
        audit('application.saas_upgraded', ['workspace_schema_version'=>1,'saas_schema_version'=>1,'cloud_storage_schema_version'=>1], (int) $current['id']);
        header('Location: app.php#admin/saas/overview', true, 303);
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
  <meta name="robots" content="noindex"><title>SaaS update · Revupix</title>
  <link rel="stylesheet" href="assets/typography.css?v=20261202">
  <link rel="stylesheet" href="assets/upgrade.css?v=20261202">
  <?php brand_head(); ?>
</head><body>
<main class="upgrade-shell">
  <a href="app.php" class="upgrade-brand"><img src="<?=$escape(brand_logo_url('studio'))?>" alt="<?=$escape(brand_config()['name'])?>"></a>
  <div class="upgrade-grid">
    <section class="upgrade-card">
      <p class="upgrade-kicker">SaaS release · December 2026</p>
      <h1><?=$ready ? 'Your installation is up to date.' : 'Finish your SaaS update.'?></h1>
      <p>Add owner account provisioning, complimentary grants, selectable themes and private cloud storage to your existing creator and organization workspaces.</p>
      <?php if ($error): ?><div class="upgrade-error" role="alert"><?=$escape($error)?></div><?php endif; ?>
      <?php if ($ready): ?>
        <a class="upgrade-button" href="app.php#admin/saas/overview">Open owner workspace</a>
      <?php elseif (!$current): ?>
        <p>Sign in with your existing SaaS owner account. You will return here when the studio checks the database version.</p>
        <a class="upgrade-button" href="app.php#login">Sign in to continue</a>
      <?php elseif ($current['role'] !== 'admin' || !$isOwner): ?>
        <div class="upgrade-note">The SaaS owner needs to apply this update. Your existing files and account remain available after the update.</div>
        <a class="upgrade-link" href="index.php">Return to website</a>
      <?php else: ?>
        <p class="upgrade-note">Use your current owner password. This update adds fields to the existing database and keeps accounts, media, projects and billing records.</p>
        <form method="post" action="upgrade.php">
          <input type="hidden" name="csrf" value="<?=$escape(csrf())?>">
          <label>Current owner password<input type="password" name="confirm_password" autocomplete="current-password" required></label>
          <label>Authenticator or recovery code <small>When two-factor authentication requires a fresh verification</small><input name="mfa_code" autocomplete="one-time-code"></label>
          <button class="upgrade-button" type="submit">Apply SaaS update</button>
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
        <li><strong>Owner provisioning</strong><span>Personal and organization accounts, temporary credentials and free-access grants.</span></li>
        <li><strong>Private cloud storage</strong><span>AWS S3 and Google Cloud Storage profiles, transfer queue and authenticated restoration.</span></li>
      </ol>
      <p>The matching SQL update is <code>database/u328475485_watermark_update.sql</code>. Export a database backup and stop workers before upgrading. The terminal checks are documented in the release guide.</p>
    </aside>
  </div>
</main>
</body></html>
