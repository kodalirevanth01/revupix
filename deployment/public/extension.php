<?php
require __DIR__.'/site-layout.php';
site_header(site_text('extension_title'), site_text('extension_meta'));
$store = (string)setting('extension_store_url', '');
$hasStore = filter_var($store, FILTER_VALIDATE_URL) && str_starts_with($store, 'https://');
?>
<main class="wrap legal companion-page" id="main-content" tabindex="-1">
    <p class="section-name"><?=site_copy('extension_label')?></p>
    <h1><?=site_copy('extension_heading')?></h1>
    <p class="legal-intro"><?=site_copy('extension_intro')?></p>
    <?php if ($hasStore): ?>
        <a class="btn primary" href="<?=site_escape($store)?>" rel="noopener" target="_blank"><?=site_copy('extension_store')?></a>
    <?php else: ?>
        <a class="btn primary" href="downloads/watermark-remover-extension.zip" download><?=site_copy('extension_download')?></a>
        <p class="notice"><?=site_copy('extension_manual')?></p>
    <?php endif; ?>
    <section><h2><?=site_copy('extension_steps')?></h2>
        <ol>
            <?php if (!$hasStore): ?><li><?=site_copy('extension_first')?></li><li><?=site_copy('extension_second')?></li><?php endif; ?>
            <li><?=site_copy('extension_key')?></li><li><?=site_copy('extension_connect')?></li><li><?=site_copy('extension_send')?></li>
        </ol>
        <a class="btn" href="app.php#account"><?=site_copy('extension_action')?></a>
    </section>
    <section><h2><?=site_copy('extension_privacy_title')?></h2><p><?=site_copy('extension_privacy')?></p></section>
    <section><h2><?=site_copy('extension_remote_title')?></h2><p><?=site_copy('extension_remote')?></p></section>
</main>
<?php site_footer(); ?>

