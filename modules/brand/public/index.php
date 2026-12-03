<?php
require_once dirname(__DIR__,3).'/app/product.php';
require_once dirname(__DIR__,3).'/app/brand-settings.php';
$studioName = htmlspecialchars(brand_config()['name'], ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="Your media. Your signature. A private workspace for image and video watermarking.">
<title><?=$studioName?></title><link rel="stylesheet" href="assets/style.css?v=5.2.4"><link rel="stylesheet" href="assets/studio-v3.css?v=5.2.4"><link rel="stylesheet" href="assets/batch-studio.css?v=5.2.4"><link rel="stylesheet" href="assets/premium.css?v=5.2.4"><link rel="stylesheet" href="assets/simple-studio.css?v=5.2.4">
<link rel="stylesheet" href="../assets/typography.css?v=8.2"><link rel="stylesheet" href="../assets/suite-brand.css?v=9.1"><link rel="stylesheet" href="../assets/revupix-studio.css?v=20261202.1"><link rel="stylesheet" href="../assets/workspace-polish.css?v=20261202.1"><?php brand_head('../'); ?></head>
<body class="brand-workspace" data-product-name="<?=$studioName?>"><div id="app"><p class="brand-loading" role="status">Opening your tools…</p></div>
<div id="toast" role="status" aria-live="polite"></div><dialog id="modal"></dialog>
<input type="file" id="file-input" multiple hidden accept="image/png,image/jpeg,image/webp,video/mp4,video/quicktime,video/webm,video/x-matroska,video/x-msvideo">
<script src="assets/app.js?v=8.6.0" defer></script><script src="assets/studio-v2.js?v=5.2.4" defer></script><script src="assets/studio-v3.js?v=8.6.0" defer></script><script src="assets/batch-studio.js?v=5.2.4" defer></script><script src="assets/knowledge-base.js?v=8.6.0" defer></script><script src="assets/premium.js?v=8.6.0" defer></script><script src="assets/google-drive.js?v=9.0" defer></script><script src="assets/simple-studio.js?v=9.1" defer></script><script src="../assets/suite-brand.js?v=9.1" defer></script></body></html>
