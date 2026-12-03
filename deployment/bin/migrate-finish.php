<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !defined('REVUPIX_INTERNAL_MIGRATIONS')) exit(1);
require_once __DIR__.'/../app/product.php';
if ((int)setting('product_version',0) < 8) throw new RuntimeException('Apply the version 8 schema before this migration.');
foreach (['migrate-account-allowance.php','migrate-retention.php','migrate-finish-privacy.php','migrate-finish-commerce.php'] as $migration) {
    (static function(string $file): void { require_once __DIR__.'/'.$file; })($migration);
}
put_setting('release_85_schema',1);
echo "Watermark Studio 8.5 schema ready.\n";
