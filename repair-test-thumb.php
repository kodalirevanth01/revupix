<?php
require __DIR__.'/../app/quality.php';
if(sql('SELECT DATABASE()')->fetchColumn()!=='watermark_remover_v2_dev')exit(1);
$f=json_decode(file_get_contents(ROOT.'/storage/tmp/automatic-session.json'),true);verify_result(load_media((int)$f['video']));echo "Development thumbnail regenerated from its verified output.\n";
