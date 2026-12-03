<?php
declare(strict_types=1);
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/brand-settings.php';
session_write_close();
$slot = $_GET['slot'] ?? '';
if (!is_string($slot) || !isset(SITE_BRAND_LOGOS[$slot])) { http_response_code(404); exit; }
$logo = setting('site_identity_logo_'.$slot);
if (!is_string($logo)) {
    header('Cache-Control: no-cache');
    header('Location: '.SITE_BRAND_LOGOS[$slot],true,302);
    exit;
}
$bytes = base64_decode($logo,true);
$type = in_array($slot,SITE_BRAND_PHOTOS,true) ? 'image/webp' : 'image/png';
if ($bytes === false || (@getimagesizefromstring($bytes)['mime'] ?? '') !== $type) { http_response_code(404); exit; }
$hash = hash('sha256',$bytes);
$etag = '"'.$hash.'"';
header('Cache-Control: '.(($_GET['v'] ?? null) === $hash ? 'private, max-age=31536000, immutable' : 'no-cache'));
header('ETag: '.$etag);
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? null) === $etag) { http_response_code(304); exit; }
header('Content-Type: '.$type);
header('Content-Length: '.strlen($bytes));
echo $bytes;

