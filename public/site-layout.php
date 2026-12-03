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

function site_icon(string $name, string $class = ''): void {
    $paths = [
        'spark' => '<path d="m12 3 2.1 6.9L21 12l-6.9 2.1L12 21l-2.1-6.9L3 12l6.9-2.1L12 3Z"/><path d="m20 2 .5 1.5L22 4l-1.5.5L20 6l-.5-1.5L18 4l1.5-.5L20 2Z"/>',
        'layers' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/>',
        'video' => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="m10 9 5 3-5 3V9ZM7 4v3m10-3v3M7 17v3m10-3v3"/>',
        'team' => '<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6m2 4a5 5 0 0 1 3 4v2"/>',
        'shield' => '<path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6l8-3Z"/><path d="m8 12 3 3 5-6"/>',
        'arrow' => '<path d="M4 12h16m-6-6 6 6-6 6"/>',
        'cloud' => '<path d="M6 18a5 5 0 0 1-.6-10A7 7 0 0 1 19 9a4.5 4.5 0 0 1-1 9"/><path d="M12 12v10m-4-6 4-4 4 4"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'folder' => '<path d="M3 8V5a2 2 0 0 1 2-2h5l3 3h6a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8Zm0 1h18"/>',
        'sliders' => '<path d="M4 7h16M4 17h16M8 4v6m8 4v6"/>',
        'link' => '<path d="m10 13 4-4m-6 6-2 2a4 4 0 1 1-5.7-5.7l4-4a4 4 0 0 1 5.7 0m4 2 2-2a4 4 0 1 1 5.7 5.7l-4 4a4 4 0 0 1-5.7 0" transform="translate(2 -1)"/>',
    ];
    echo '<svg class="site-icon '.site_escape($class).'" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">'.($paths[$name] ?? $paths['spark']).'</svg>';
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
    <a href="index.php#teams">For teams</a>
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
    <link rel="stylesheet" href="assets/revupix-site.css?v=20261202.2" data-site-style>
</head><body class="suite-website" data-product-name="<?=site_escape($brand['name'])?>">
<a class="skip-link" href="#main-content">Skip to content</a>
<header class="masthead"><div class="wrap mast-inner">
    <?php site_wordmark(); ?>
    <nav class="primary-links" aria-label="Main navigation"><?php site_links(); ?></nav>
    <div class="mast-actions">
        <div data-theme-picker="compact"></div>
        <details class="mobile-nav"><summary>Menu</summary><nav aria-label="Mobile navigation"><?php site_links(); ?></nav></details>
        <a class="btn" href="app.php"><?=site_copy('nav_open')?></a>
    </div>
</div></header>
<?php }

function site_footer(): void { ?>
<footer class="site-footer"><div class="wrap footer-grid">
    <div class="footer-brand"><?php site_wordmark(); ?><p>Bring your images, videos and people together. Create, finish and deliver from one workspace.</p><div data-theme-picker></div></div>
    <nav aria-label="Product"><strong>Product</strong><a href="index.php#workflow"><?=site_copy('nav_workflow')?></a><a href="index.php#features"><?=site_copy('nav_tools')?></a><a href="index.php#pricing"><?=site_copy('nav_plans')?></a><a href="extension.php"><?=site_copy('nav_extension')?></a></nav>
    <nav aria-label="Workspace"><strong>Workspace</strong><a href="app.php"><?=site_copy('footer_workspace')?></a><a href="app.php#team">Creator &amp; team setup</a><a href="app.php#brand/projects">Branding studio</a><a href="app.php#support">Help &amp; support</a></nav>
    <nav aria-label="Information"><strong>Information</strong><a href="privacy.php"><?=site_copy('footer_privacy')?></a><a href="terms.php"><?=site_copy('footer_terms')?></a><a href="index.php#delivery">Storage &amp; delivery</a></nav>
</div><div class="wrap footer-bottom"><span>© <?=date('Y')?> <?=site_escape(brand_config()['name'])?> · By Revuteck</span><span><?=site_copy('footer_note')?></span></div></footer>
</body></html>
<?php }

