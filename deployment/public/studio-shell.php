<?php
declare(strict_types=1);
// Both app.php and landing-page onboarding use this public presentation shell.
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/brand-settings.php';
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$studioBrand = brand_config();
$welcomeCopy = array_intersect_key($studioBrand['copy'], array_flip([
    'studio_auth_title', 'studio_auth_accent', 'studio_auth_description',
    'studio_home_title', 'studio_home_accent', 'studio_home_description',
]));
?>
<div id="app" data-product-name="<?=htmlspecialchars($studioBrand['name'], ENT_QUOTES, 'UTF-8')?>"
     data-studio-logo="<?=htmlspecialchars(brand_logo_url('studio'), ENT_QUOTES, 'UTF-8')?>"
     data-studio-copy="<?=htmlspecialchars(json_encode($welcomeCopy, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8')?>"><div class="loading">Opening your studio…</div></div>
<div id="toast" role="status" aria-live="polite"></div>
<dialog id="dialog"><form id="dialog-form"></form></dialog>
<dialog id="cleaned-player" aria-labelledby="cleaned-player-title">
  <header class="player-heading">
    <div aria-live="polite" aria-atomic="true"><p id="cleaned-player-position"></p><h2 id="cleaned-player-title"></h2></div>
    <button id="cleaned-player-close" type="button" aria-label="Close preview" autofocus>Close</button>
  </header>
  <div id="cleaned-player-stage"></div>
  <p id="cleaned-player-message" role="status" hidden></p>
  <footer class="player-actions">
    <div class="actions" aria-label="Browse results">
      <button id="cleaned-player-prev" type="button">Previous</button>
      <button id="cleaned-player-next" type="button">Next</button>
    </div>
    <div class="actions">
      <a class="button" id="cleaned-player-zip">Download batch ZIP</a>
      <a class="button primary" id="cleaned-player-download">Download file</a>
    </div>
  </footer>
</dialog>
