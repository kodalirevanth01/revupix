<?php
require __DIR__.'/../app/product.php';require __DIR__.'/../app/unified-db.php';
if(!str_contains(cfg('dsn'),'_dev')||(int)sql('SELECT COUNT(*) FROM brand_users')->fetchColumn())throw new RuntimeException('Only the empty development module can be reset.');
db()->exec('SET FOREIGN_KEY_CHECKS=0');foreach(array_merge(['suite_accounts','suite_transfers'],array_map(fn($t)=>'brand_'.$t,brand_tables()))as $t)db()->exec('DROP TABLE IF EXISTS `'.$t.'`');db()->exec('SET FOREIGN_KEY_CHECKS=1');echo "Empty development module reset.\n";
