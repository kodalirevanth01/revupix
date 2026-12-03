<?php
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__,3).'/app/brand-settings.php';
session_write_close();
$studioName = htmlspecialchars(brand_config()['name'], ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en"><head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Client review · <?=$studioName?></title>
  <link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/premium.css">
  <link rel="stylesheet" href="../assets/typography.css?v=8.2">
  <link rel="stylesheet" href="../assets/revupix-studio.css?v=8.6.0">
  <?php brand_head('../'); ?>
</head><body class="client-page studio-review">
  <div class="review-mast"><a href="../" class="product-lockup"><img class="product-logo" src="<?=htmlspecialchars(brand_logo_url('studio','../'), ENT_QUOTES, 'UTF-8')?>" alt="<?=$studioName?>"><small>By Revuteck</small></a></div>
  <main id="client-review"><p>Opening review…</p></main>
  <script src="assets/client-review.js?v=8.6.0" defer></script>
</body></html>
