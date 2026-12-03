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
        <p class="section-name"><span class="hero-spark"><?php site_icon('spark'); ?></span><?=site_copy('hero_section')?></p>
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
        <p class="hero-assurance"><?php site_icon('shield'); ?>Your originals stay in your private library.</p>
    </div>
    <figure class="proof">
        <div class="proof-top"><strong><span class="window-dots" aria-hidden="true"><i></i><i></i><i></i></span><?=site_copy('demo_title')?></strong><span><?=site_copy('demo_sample')?></span></div>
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
<div class="wrap capability-strip" aria-label="Workspace capabilities">
    <span><?php site_icon('video'); ?>Images &amp; video</span><span><?php site_icon('layers'); ?>Batch-ready tools</span><span><?php site_icon('shield'); ?>Private by default</span><span><?php site_icon('team'); ?>Solo or together</span>
</div>
<section id="workflow" class="workflow-band">
    <div class="wrap">
        <div class="section-head"><div><p class="section-name">A connected creative workflow</p><h2><?=site_copy('work_title')?> <em><?=site_copy('work_accent')?></em></h2></div><p>Move from your first upload to your final handoff. Keep the source, settings and finished work in one place.</p></div>
        <div class="workflow-grid">
            <article id="remove"><div class="workflow-number"><span>01</span><?php site_icon('spark'); ?></div><h3><?=site_copy('work_clean_title')?></h3><p><?=site_copy('work_clean_body')?></p><a id="video-care" href="#start"><?=site_copy('work_clean_link')?> <?php site_icon('arrow'); ?></a></article>
            <article id="add"><div class="workflow-number"><span>02</span><?php site_icon('layers'); ?></div><h3><?=site_copy('work_brand_title')?></h3><p><?=site_copy('work_brand_body')?></p><a href="app.php#brand/projects"><?=site_copy('work_brand_link')?> <?php site_icon('arrow'); ?></a></article>
            <article id="deliver"><div class="workflow-number"><span>03</span><?php site_icon('link'); ?></div><h3><?=site_copy('work_deliver_title')?></h3><p><?=site_copy('work_deliver_body')?></p><a href="app.php#downloads"><?=site_copy('work_deliver_link')?> <?php site_icon('arrow'); ?></a></article>
        </div>
    </div>
</section>
<section class="wrap product-story" aria-labelledby="product-title">
    <div class="section-head"><div><p class="section-name">Make it yours</p><h2 id="product-title">One studio.<br>A considered finish.</h2></div><p>Tools for the details that make your content feel complete. Start with one file or bring the whole batch.</p></div>
    <div class="product-bento">
        <article class="product-feature product-feature-brand">
            <div class="product-feature-copy"><span class="feature-eyebrow">Your identity, on every export</span><h3>A signature that travels<br>with your work.</h3><p>Layer logos, text and QR codes. Save your brand style and reuse it across portrait, square and landscape projects.</p><a class="inline-cta" href="app.php#brand/projects">Open the branding studio <?php site_icon('arrow'); ?></a></div>
            <div class="brand-composition" aria-label="Illustration of a reusable brand layout"><div class="brand-composition-photo" style="--composition-photo:url('<?=site_escape(brand_logo_url('demo'))?>')"><span class="composition-label">Your brand, your perspective.</span><strong>Field notes.</strong><span class="composition-signature">Made by you</span></div><div class="composition-tools"><span><?php site_icon('layers'); ?>Reusable layers</span><span class="composition-swatches" aria-hidden="true"><i></i><i></i><i></i></span><span>16:9 · 1:1 · 9:16</span></div></div>
        </article>
        <article class="product-feature product-feature-control"><span class="feature-icon"><?php site_icon('sliders'); ?></span><span class="feature-eyebrow">A closer look</span><h3>Control the details.</h3><p>Choose removal areas, compare a preview with your original and review the processing report before you export.</p><div class="detail-chips"><span>Precise areas</span><span>Before &amp; after</span><span>Quality reports</span></div><a class="inline-cta" href="#start">Try a cleanup <?php site_icon('arrow'); ?></a></article>
        <article class="product-feature product-feature-batch"><span class="feature-icon"><?php site_icon('layers'); ?></span><span class="feature-eyebrow">Less repeated work</span><h3>Set it up. Use it again.</h3><p>Keep removal presets, brand kits and automatic workflows ready for the next set of files. Track every job from one timeline.</p><div class="workflow-mini" aria-label="Saved workflow steps"><span>Upload</span><i aria-hidden="true">→</i><span>Apply style</span><i aria-hidden="true">→</i><span>Export</span></div><a class="inline-cta" href="app.php#workflows">Explore workflows <?php site_icon('arrow'); ?></a></article>
    </div>
</section>
<section class="team-story" id="teams" aria-labelledby="team-title"><div class="wrap team-story-grid">
    <div class="team-story-copy"><p class="section-name">Built around the way you create</p><h2 id="team-title">Your space.<br>Your people.</h2><p class="story-lede">A focused studio for one. A shared creative workspace when you need a team.</p><ul class="story-checks"><li><?php site_icon('check'); ?><span><strong>Start with a creator account</strong>Keep your uploads, brand kits and results in a personal workspace.</span></li><li><?php site_icon('check'); ?><span><strong>Bring your organization together</strong>Create your organization, invite members and see seats and invitations in one place.</span></li><li><?php site_icon('check'); ?><span><strong>Share work deliberately</strong>Give creative teams manager, editor or reviewer access. Personal files stay private until you share them.</span></li></ul><a class="btn primary" href="app.php#signup">Create your workspace <?php site_icon('arrow'); ?></a></div>
    <div class="workspace-map" aria-label="Organization and creative team structure"><div class="workspace-map-title"><span class="feature-icon"><?php site_icon('team'); ?></span><div><small>WORKSPACE STRUCTURE</small><h3>Your organization</h3></div><span class="map-private"><?php site_icon('shield'); ?>Private</span></div><div class="workspace-map-members"><div><strong>People &amp; seats</strong><p>Invite people. Assign access. Keep ownership clear.</p></div><span>Owner · Admin · Member</span></div><div class="workspace-map-teams"><article><?php site_icon('folder'); ?><h4>Creative teams</h4><p>Group collaborators around a brand, project or client.</p></article><article><?php site_icon('layers'); ?><h4>Shared creative work</h4><p>Publish reusable templates and make a copy to create.</p></article></div><div class="workspace-map-roles"><strong>Every role has a purpose</strong><div><span>Manager <small>Organize</small></span><span>Editor <small>Create</small></span><span>Reviewer <small>Review</small></span></div></div><p class="workspace-map-caption">A guide to your workspace structure. Your team starts with the people you invite.</p></div>
</div></section>
<section class="wrap usecases" aria-labelledby="usecases-title"><div class="section-head"><div><p class="section-name">Room for your kind of work</p><h2 id="usecases-title">From personal projects<br>to team delivery.</h2></div></div><div class="usecase-grid"><article><span>01 / CREATORS</span><h3>Keep your look consistent.</h3><p>Finish clips and images, build your signature style, and prepare a batch for your next release.</p><a href="app.php#signup">Set up a creator studio <?php site_icon('arrow'); ?></a></article><article><span>02 / CREATIVE TEAMS</span><h3>Give everyone a clear place.</h3><p>Invite collaborators, organize creative teams and reuse shared templates without exposing personal files.</p><a href="app.php#team">Set up your organization <?php site_icon('arrow'); ?></a></article><article><span>03 / CLIENT WORK</span><h3>Make the handoff feel finished.</h3><p>Review finished exports, collect time-based comments through review links, and deliver individual files or a batch ZIP.</p><a href="app.php#downloads">Explore results &amp; delivery <?php site_icon('arrow'); ?></a></article></div></section>
<section class="wrap delivery-story" id="delivery" aria-labelledby="delivery-title"><div class="delivery-copy"><p class="section-name">Connected when you need it</p><h2 id="delivery-title">Your work.<br>A place to keep it.</h2><p>Start with private local storage. Connect Amazon S3 or Google Cloud Storage to keep cloud copies of uploads and finished work, with access controlled through your workspace.</p><p>Use delivery connections for Google Drive, WebDAV or webhooks when your workflow calls for them.</p><a class="inline-cta" href="app.php#brand/premium/integrations">View delivery connections <?php site_icon('arrow'); ?></a><small>Cloud storage is optional and configured by the owner. Provider credentials and a private bucket are required.</small></div><div class="delivery-cards"><div class="delivery-card delivery-source"><?php site_icon('folder'); ?><div><strong>Your private workspace</strong><span>Uploads · Originals · Finished exports</span></div></div><div class="delivery-connector" aria-hidden="true"><span></span><?php site_icon('cloud'); ?><span></span></div><div class="cloud-options"><div><span class="cloud-mark cloud-local"><?php site_icon('shield'); ?></span><strong>Local storage</strong><small>Start here</small></div><div><span class="cloud-mark cloud-s3">S3</span><strong>Amazon S3</strong><small>Optional connection</small></div><div><span class="cloud-mark cloud-gcs">G</span><strong>Google Cloud</strong><small>Optional connection</small></div></div><p><?php site_icon('shield'); ?>Private buckets. Workspace permissions. Original files preserved.</p></div></section>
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
<section class="wrap closing-cta"><div><p class="section-name">Your next project starts here</p><h2>Bring the files.<br>Make them yours.</h2><p>Choose your media or open your workspace to pick up where you left off.</p></div><div class="closing-actions"><a class="btn primary" href="#start">Choose your files <?php site_icon('arrow'); ?></a><a class="btn" href="app.php">Open studio</a></div></section>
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
<script src="assets/site.js?v=20261202.2" defer></script>
<?php site_footer(); ?>

