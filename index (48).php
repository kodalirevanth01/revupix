<?php
require __DIR__.'/site-layout.php';
require_once __DIR__.'/../app/features.php';
$free = (int) setting('free_videos',10);
$plans = sql('SELECT * FROM plans WHERE active=1 ORDER BY id')->fetchAll();
$features = studio_features();
$groups = array_values(array_unique(array_column($features,'group')));
site_header(site_text('home_title'), site_text('home_description'));
?>
<main id="main-content" tabindex="-1">
<section class="wrap cover" id="start" aria-labelledby="cover-title">
    <div class="cover-copy">
        <p class="section-name"><?=site_copy('hero_section')?></p>
        <h1 id="cover-title"><?=site_copy('hero_title')?><br><em><?=site_copy('hero_accent')?></em></h1>
        <p class="lede"><?=site_copy('hero_body')?></p>
        <div class="cover-upload">
            <div class="media-choice" role="tablist" aria-label="Choose a file type">
                <button id="tab-videos" type="button" role="tab" aria-selected="true" aria-controls="media-panel" data-media-mode="videos" data-picker-label="<?=site_copy('hero_video_cta')?>">Videos</button>
                <button id="tab-images" type="button" role="tab" aria-selected="false" aria-controls="media-panel" data-media-mode="images" data-picker-label="<?=site_copy('hero_image_cta')?>" tabindex="-1">Images</button>
            </div>
            <div id="media-panel" role="tabpanel" aria-labelledby="tab-videos">
                <div class="upload-actions">
                    <button class="btn primary" id="choose-media" type="button"><span aria-hidden="true" class="plus-mark">+</span><span id="choose-media-label"><?=site_copy('hero_video_cta')?></span></button>
                    <span><?=site_copy('hero_drop')?></span>
                </div>
                <input type="file" id="landing-files" multiple accept=".mp4,.mov,.webm,.mkv,.avi" hidden>
                <p id="media-formats" class="format-line">MP4, MOV, WebM, MKV, AVI · Up to 2 GB per file</p>
            </div>
            <div id="selected-media" class="selected-media" hidden>
                <strong id="selected-count"></strong><p id="selected-names"></p>
                <div class="action-row"><button class="btn primary" type="button" id="continue-media"><?=site_copy('hero_continue')?></button><button class="text-link" type="button" id="clear-media"><?=site_copy('hero_clear')?></button></div>
            </div>
            <p id="landing-status" role="status" aria-live="polite"></p>
            <noscript><p>Enable JavaScript for uploads and preview, then <a href="app.php">open the studio</a>.</p></noscript>
        </div>
        <div class="cover-links"><span><?=site_copy('hero_allowance')?></span><a href="app.php#brand/projects"><?=site_copy('hero_brand_link')?></a></div>
    </div>
    <figure class="proof">
        <div class="proof-top"><strong><?=site_copy('demo_title')?></strong><span><?=site_copy('demo_sample')?></span></div>
        <div id="ws-demo" class="proof-image" role="tabpanel" aria-labelledby="demo-remove" data-demo-scene="remove">
            <img src="<?=site_escape(brand_logo_url('demo'))?>" alt="<?=site_copy('demo_alt')?>" width="1440" height="901" fetchpriority="high">
            <div class="proof-original" aria-hidden="true"><span class="proof-watermark"><?=site_copy('demo_mark')?></span></div>
            <span class="proof-divider" aria-hidden="true"><b>‹ ›</b></span>
            <div class="proof-labels" aria-hidden="true"><span><?=site_copy('demo_original')?></span><span><?=site_copy('demo_cleaned')?></span></div>
            <div class="proof-brand"><span><?=site_copy('demo_signature')?></span><b><?=site_copy('demo_branded_title')?></b></div>
            <div class="proof-repair"><span><?=site_copy('demo_report')?></span>
                <div class="proof-wave" aria-hidden="true"><?php foreach([19,29,43,68,44,32,48,75,91,57,39,51,83,67,44,54,71,36,21,34,58,42,25,17] as $height):?><i style="--level:<?=$height?>%"></i><?php endforeach;?></div>
                <strong>Frame timing <small>Normalized</small></strong><strong>Audio timing <small>Aligned</small></strong></div>
            <input id="demo-slider" type="range" min="5" max="95" value="51" aria-label="Adjust the illustrated before and after comparison">
        </div>
        <div class="proof-timeline" aria-hidden="true"><span></span></div>
        <figcaption class="proof-bottom">
            <div class="proof-tabs" role="tablist" aria-label="Preview a finishing tool">
                <button id="demo-remove" role="tab" aria-selected="true" aria-controls="ws-demo" data-suite-demo="remove" data-note="<?=site_copy('demo_note_remove')?>"><?=site_copy('demo_cleanup_tab')?></button>
                <button id="demo-repair" role="tab" aria-selected="false" aria-controls="ws-demo" data-suite-demo="repair" data-note="<?=site_copy('demo_note_repair')?>" tabindex="-1"><?=site_copy('demo_repair_tab')?></button>
                <button id="demo-brand" role="tab" aria-selected="false" aria-controls="ws-demo" data-suite-demo="brand" data-note="<?=site_copy('demo_note_brand')?>" tabindex="-1"><?=site_copy('demo_brand_tab')?></button>
            </div>
            <button id="demo-playback" class="proof-playback" type="button" aria-controls="ws-demo" hidden><i aria-hidden="true"></i><span>Play demo</span></button>
            <span id="suite-demo-note"><?=site_copy('demo_note_remove')?></span>
        </figcaption>
    </figure>
</section>
<section id="workflow" class="workflow-band">
    <div class="wrap">
        <h2><?=site_copy('work_title')?> <em><?=site_copy('work_accent')?></em></h2>
        <div class="workflow-grid">
            <article id="remove"><h3><?=site_copy('work_clean_title')?></h3><p><?=site_copy('work_clean_body')?></p><a id="video-care" href="#start"><?=site_copy('work_clean_link')?></a></article>
            <article id="add"><h3><?=site_copy('work_brand_title')?></h3><p><?=site_copy('work_brand_body')?></p><a href="app.php#brand/projects"><?=site_copy('work_brand_link')?></a></article>
            <article id="deliver"><h3><?=site_copy('work_deliver_title')?></h3><p><?=site_copy('work_deliver_body')?></p><a href="app.php#downloads"><?=site_copy('work_deliver_link')?></a></article>
        </div>
    </div>
</section>
<section class="wrap directory" id="features" aria-labelledby="features-title">
    <div class="section-head"><div><p class="section-name"><?=site_copy('tools_section')?></p><h2 id="features-title"><?=site_copy('tools_heading')?></h2></div>
        <div class="directory-controls"><label><?=site_copy('tools_search')?><input type="search" id="feature-search" placeholder="<?=site_copy('tools_search')?>" autocomplete="off"></label>
        <label><?=site_copy('tools_category')?><select id="feature-category"><option selected value="Popular"><?=site_copy('tools_popular')?></option><option value="All tools"><?=site_copy('tools_all')?></option><?php foreach($groups as $group):?><option><?=htmlspecialchars($group)?></option><?php endforeach;?></select></label></div>
    </div>
    <p id="feature-count" role="status" class="tool-count"></p>
    <div class="tool-directory">
    <?php foreach($features as $feature):
        $featureHref = str_starts_with($feature['route'],'#') ? 'app.php'.$feature['route'] : $feature['route'];
        $key = 'feature_'.str_replace('-', '_', $feature['id']); ?>
        <article class="tool-entry" data-feature-card data-feature-group="<?=htmlspecialchars($feature['group'])?>" data-feature-popular="<?=$feature['featured']?'yes':'no'?>">
            <small><?=htmlspecialchars($feature['group'])?></small>
            <h3><?php if($feature['group']==='Administration'):?><?=site_copy($key.'_title')?><?php else:?><a href="<?=htmlspecialchars($featureHref)?>"><?=site_copy($key.'_title')?></a><?php endif;?></h3>
            <p><?=site_copy($key.'_body')?></p>
            <?php if(!in_array($feature['availability'],['Included','Automatic'],true)):?><span class="tool-condition"><?=htmlspecialchars($feature['availability'])?></span><?php endif;?>
        </article>
    <?php endforeach;?>
    </div><p id="feature-empty" hidden><?=site_copy('tools_empty')?></p>
</section>
<section class="plans-band" id="pricing"><div class="wrap">
    <div class="section-head"><div><p class="section-name"><?=site_copy('plans_section')?></p><h2><?=site_copy('plans_heading')?></h2></div><p><?=site_copy('plans_detail')?></p></div>
    <div class="plans-grid">
        <article class="plan-free"><h3><?=site_copy('free_name')?></h3><strong><?=number_format($free)?><span><?=site_copy('free_units')?></span></strong><ul><li><?=site_copy('free_cleanup')?></li><li><?=site_copy('free_preview')?></li><li><?=site_copy('free_retention')?></li></ul><a class="btn primary" href="#start"><?=site_copy('free_cta')?></a></article>
        <?php foreach($plans as $plan):
            $price=(int)$plan['price_minor'];$team=$plan['kind']==='organization'; ?>
            <article><h3><?=htmlspecialchars($plan['name'])?></h3>
                <?php if($price>0):?><strong><?=htmlspecialchars($plan['currency'])?> <?=number_format($price/100,2)?><span><?=$plan['per_seat']?'per seat per month':'per month'?></span></strong><?php else:?><strong><?=number_format((int)$plan['monthly_videos'])?><span><?=$plan['per_seat']?'videos per seat per billing period':'videos per billing period'?></span></strong><?php endif;?>
                <ul><?php if($price>0):?><li><?=number_format((int)$plan['monthly_videos'])?> videos per period<?=$plan['per_seat']?' per seat':''?></li><?php endif;?><li><?=$team?'Shared allowance for up to '.number_format((int)$plan['max_seats']).' members':site_copy('plan_personal')?></li><li><?=site_copy('plan_retention')?></li><li><?=site_copy('plan_storage')?></li></ul>
                <a class="btn" href="app.php<?=$price>0?'#billing':'#support'?>"><?=site_copy($price>0?'plan_buy':'plan_ask')?></a>
            </article>
        <?php endforeach;?>
    </div>
</div></section>
<section class="wrap answers"><div><p class="section-name"><?=site_copy('faq_section')?></p><h2><?=site_copy('faq_title')?></h2></div><div>
<?php for ($i = 1; $i <= 5; $i++): ?>
<details><summary><?=site_copy('faq_'.$i.'_q')?></summary><p><?=site_copy('faq_'.$i.'_a')?></p></details>
<?php endfor;?></div></section>
</main>
<dialog id="creator-dialog" aria-labelledby="creator-title" aria-describedby="creator-files">
    <button id="creator-close" class="popup-close" type="button" aria-label="Close account popup">×</button>
    <div class="dialog-brand"><?php site_wordmark(); ?></div>
    <h2 id="creator-title">Create your creator account</h2><p id="creator-files"></p>
    <form id="creator-form">
        <label id="creator-name-field">Your name<input id="creator-name" name="name" type="text" autocomplete="name" maxlength="100" required><small>Your display name in the studio.</small></label>
        <fieldset id="creator-workspace-field" class="creator-workspace-choice"><legend>How will you create?</legend>
            <label><input id="creator-personal-workspace" type="radio" name="workspace_type" value="creator" checked><span><strong>Just me</strong><small>A personal creator studio</small></span></label>
            <label><input id="creator-team-workspace" type="radio" name="workspace_type" value="organization"><span><strong>With a team</strong><small>An organization workspace</small></span></label>
        </fieldset>
        <label id="creator-org-field" hidden>Organization name<input id="creator-organization" name="organization_name" type="text" maxlength="150" autocomplete="organization" disabled></label>
        <label>Email address<input id="creator-email" name="email" type="email" autocomplete="email" maxlength="190" required></label>
        <label>Password<input id="creator-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <label id="creator-code-field" hidden>Authenticator or recovery code<input id="creator-code" name="code" autocomplete="one-time-code" disabled></label>
        <p id="creator-password-help">Use 12–72 characters.</p>
        <p id="creator-error" class="error" role="alert"></p>
        <button class="btn primary" type="submit" id="creator-submit">Create account &amp; open studio</button>
    </form>
    <button id="creator-switch" class="text-link" type="button">Already have an account? Sign in</button>
    <p class="popup-privacy">Upload media you own or have permission to edit. <a href="privacy.php" target="_blank" rel="noopener">Privacy &amp; retention</a></p>
</dialog>
<script src="assets/suite-demo.js?v=8.6.0" defer></script>
<script src="assets/site.js?v=20261202.1" defer></script>
<?php site_footer(); ?>

