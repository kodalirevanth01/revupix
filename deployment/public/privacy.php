<?php
require __DIR__.'/site-layout.php';
site_header(site_text('privacy_title'), site_text('privacy_meta'));
$support = (string)setting('support_email', '');
?>
<main class="wrap legal" id="main-content" tabindex="-1">
    <h1><?=site_copy('privacy_title')?></h1>
    <p class="legal-intro"><?=site_copy('privacy_intro')?></p>
    <?php foreach (['process','store','delete','billing','extension','sharing','request'] as $section): ?>
    <section><h2><?=site_copy('privacy_'.$section.'_h')?></h2>
        <p><?=site_copy('privacy_'.$section)?></p>
    </section>
    <?php endforeach; ?>
    <?php if (filter_var($support, FILTER_VALIDATE_EMAIL)): ?>
        <p class="contact-line">Privacy contact <a href="mailto:<?=site_escape($support)?>"><?=site_escape($support)?></a></p>
    <?php endif; ?>
    <a class="btn" href="app.php#privacy">Open your data settings</a>
</main>
<?php site_footer(); ?>

