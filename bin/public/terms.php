<?php
require __DIR__.'/site-layout.php';
site_header(site_text('terms_title'), site_text('terms_meta'));
$operator = trim((string)setting('business_name', ''));
$address = trim((string)setting('business_address', ''));
$support = trim((string)setting('support_email', ''));
$refund = trim((string)setting('refund_policy', ''));
$extra = trim((string)setting('additional_terms', ''));
?>
<main class="wrap legal" id="main-content" tabindex="-1">
    <h1><?=site_copy('terms_title')?></h1>
    <?php foreach (['rights','results','allowance','storage'] as $section): ?>
    <section><h2><?=site_copy('terms_'.$section.'_h')?></h2>
        <p><?=site_copy('terms_'.$section)?></p>
    </section>
    <?php endforeach; ?>
    <section><h2><?=site_copy('terms_operator_h')?></h2>
        <?php if ($operator !== ''): ?><p><?=site_escape($operator)?></p><?php endif; ?>
        <?php if ($address !== ''): ?><p><?=nl2br(site_escape($address))?></p><?php endif; ?>
        <?php if (filter_var($support, FILTER_VALIDATE_EMAIL)): ?>
        <p>For account and billing questions, email <a href="mailto:<?=site_escape($support)?>"><?=site_escape($support)?></a>.</p>
        <?php else: ?><p>For account and billing questions, <a href="app.php#support">contact support in the studio</a>.</p><?php endif; ?>
    </section>
    <section><h2><?=site_copy('terms_refund_h')?></h2>
        <p><?=$refund !== '' ? nl2br(site_escape($refund)) : 'Contact the operator for the applicable refund policy.'?></p>
    </section>
    <?php if ($extra !== ''): ?><section><h2><?=site_copy('terms_extra_h')?></h2><p><?=nl2br(site_escape($extra))?></p></section><?php endif; ?>
    <p class="contact-line"><?=site_copy('terms_independent')?></p>
</main>
<?php site_footer(); ?>

