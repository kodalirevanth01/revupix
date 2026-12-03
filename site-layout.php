<?php
declare(strict_types=1);
require_once __DIR__.'/../app/bootstrap.php';

// The public site uses settings and plans even before the owner first signs in.
if (is_file(ROOT.'/config/hosting-owner.php')) {
    $siteReady = false;
    if (is_file(ROOT.'/config/local.php')) {
        try {
            sql('SELECT s.name, s.value_json, p.id, p.active FROM settings s CROSS JOIN plans p LIMIT 0');
            $siteReady = true;
        } catch (PDOException $error) {
            error_log('Revupix could not read the website settings or plans (driver code '.(int)($error->errorInfo[1] ?? 0).').');
        }
    }
    if (!$siteReady) {
        header('Location: welcome.php', true, 302);
        exit;
    }
}

require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/brand-settings.php';

function site_escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function site_text(string $key): string {
    static $copy, $tokens;
    if ($copy === null) {
        $brand = brand_config();
        $copy = $brand['copy'];
        $tokens = [
            '{brand}' => $brand['name'],
            '{free}' => number_format((int)setting('free_videos', 10)),
            '{keep}' => number_format((int)setting('retained_videos', 10)),
            '{storage}' => number_format((int)setting('storage_gb', 20)),
        ];
    }
    return strtr($copy[$key], $tokens);
}

function site_copy(string $key): string {
    return site_escape(site_text($key));
}

function site_wordmark(): void {
    $name = site_escape(brand_config()['name']); ?>
    <a class="wordmark" href="index.php" aria-label="<?=$name?> home, By Revuteck">
        <img src="<?=site_escape(brand_logo_url('website'))?>" alt="<?=$name?>">
        <span class="product-credit">By Revuteck</span>
    </a>
<?php }

function site_links(): void { ?>
    <a href="index.php#workflow"><?=site_copy('nav_workflow')?></a>
    <a href="index.php#features"><?=site_copy('nav_tools')?></a>
    <a href="index.php#pricing"><?=site_copy('nav_plans')?></a>
    <a href="extension.php"><?=site_copy('nav_extension')?></a>
<?php }

function site_header(string $title, string $description): void {
    session_write_close();
    $brand = brand_config();
    $fullTitle = $title.' · '.$brand['name'];
    $configuredUrl = rtrim((string)setting('public_url', ''), '/');
    $social = brand_logo_url('social');
    ?><!doctype html>
<html lang="en"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?=site_escape($fullTitle)?></title>
    <meta name="description" content="<?=site_escape($description)?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?=site_escape($brand['name'])?>">
    <meta property="og:title" content="<?=site_escape($fullTitle)?>">
    <meta property="og:description" content="<?=site_escape($description)?>">
    <?php if (preg_match('~^https?://~i', $configuredUrl)): ?>
    <meta property="og:image" content="<?=site_escape($configuredUrl.'/'.ltrim($social,'/'))?>">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/typography.css?v=8.2" data-site-style>
    <link rel="stylesheet" href="assets/public-studio.css?v=10" data-site-style>
    <?php brand_head(); ?>
    <link rel="stylesheet" href="assets/revupix-site.css?v=20261202.1" data-site-style>
</head><body class="suite-website" data-product-name="<?=site_escape($brand['name'])?>">
<a class="skip-link" href="#main-content">Skip to content</a>
<header class="masthead"><div class="wrap mast-inner">
    <?php site_wordmark(); ?>
    <nav class="primary-links" aria-label="Main navigation"><?php site_links(); ?></nav>
    <div class="mast-actions">
        <details class="mobile-nav"><summary>Menu</summary><nav aria-label="Mobile navigation"><?php site_links(); ?></nav></details>
        <a class="btn" href="app.php"><?=site_copy('nav_open')?></a>
    </div>
</div></header>
<?php }

function site_footer(): void { ?>
<footer class="site-footer"><div class="wrap footer-top">
    <?php site_wordmark(); ?>
    <nav aria-label="Footer navigation"><a href="app.php"><?=site_copy('footer_workspace')?></a><a href="extension.php"><?=site_copy('nav_extension')?></a><a href="privacy.php"><?=site_copy('footer_privacy')?></a><a href="terms.php"><?=site_copy('footer_terms')?></a></nav>
</div><div class="wrap footer-bottom"><span>© <?=date('Y')?> <?=site_escape(brand_config()['name'])?></span><span><?=site_copy('footer_note')?></span></div></footer>
</body></html>
<?php }

