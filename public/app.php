<?php
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/brand-settings.php';
session_write_close();
?>
<!doctype html>
<html lang="en"><head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex"><title>Workspace · <?=htmlspecialchars(brand_config()['name'], ENT_QUOTES, 'UTF-8')?></title>
  <link rel="stylesheet" href="assets/app.css">
  <link rel="stylesheet" href="assets/studio.css?v=8.4">
  <link rel="stylesheet" href="assets/typography.css?v=8.2">
  <link rel="stylesheet" href="assets/workspace.css?v=10">
  <link rel="stylesheet" href="assets/workspace-views.css?v=10">
  <link rel="stylesheet" href="assets/workspace-auth.css?v=10">
  <link rel="stylesheet" href="assets/revupix-studio.css?v=8.6.0">
  <?php brand_head(); ?>
  <script src="assets/pages.js?v=8.6.0" defer></script>
  <script src="assets/admin.js?v=20261208-r03.1" defer></script>
  <script src="assets/r03-owner.js?v=20261208-r03.1" defer></script>
  <script src="assets/experience.js?v=8.6.0" defer></script>
  <script src="assets/suite.js?v=8.6.0" defer></script>
  <script src="assets/brand-workspace.js?v=8.6.0" defer></script>
  <script src="assets/v8.js?v=8.6.0" defer></script>
  <script src="assets/workspace-sample.js?v=8.6.0" defer></script>
  <script src="assets/r02-email.js?v=20261208-care-email.1" defer></script>
  <script src="assets/studio.js?v=20261208-r03.1" defer></script>
</head><body class="studio-page"><?php require __DIR__.'/studio-shell.php'; ?></body></html>
