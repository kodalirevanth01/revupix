<?php
declare(strict_types=1);
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/brand-settings.php';
session_write_close();
$brand = brand_config();
header('Content-Type: text/css; charset=utf-8');
header('Cache-Control: '.(($_GET['v'] ?? null) === $brand['revision'] ? 'private, max-age=31536000, immutable' : 'no-cache'));
echo brand_css($brand);

