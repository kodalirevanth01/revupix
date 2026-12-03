<?php
declare(strict_types=1);
function branding_storage_bytes(int $uid):int {
    if((int)setting('suite_version',0)<7)return 0;
    $brand=sql('SELECT brand_user_id FROM suite_accounts WHERE user_id=?',[$uid])->fetchColumn();if(!$brand)return 0;
    $bytes=0;foreach([['brand_jobs','output_bytes',''],['brand_export_archives','bytes',''],['brand_upload_sessions','total_bytes',' AND asset_id IS NULL']]as [$table,$column,$extra])$bytes+=(int)sql("SELECT COALESCE(SUM($column),0) FROM $table WHERE user_id=?$extra",[$brand])->fetchColumn();
    foreach(sql('SELECT path,thumb,render_path,metadata FROM brand_assets WHERE user_id=?',[$brand])->fetchAll()as $a)foreach(array_unique(array_filter([$a['path'],$a['thumb'],$a['render_path'],json_decode($a['metadata']??'{}',true)['animated_path']??null]))as $rel){$p=ROOT.'/modules/brand/storage/'.$rel;if(is_file($p))$bytes+=filesize($p);}
    foreach(sql("SELECT result FROM brand_studio_tasks WHERE user_id=? AND kind='backup' AND status='completed'",[$brand])->fetchAll()as $t)$bytes+=(int)(json_decode($t['result'],true)['bytes']??0);
    foreach(sql("SELECT definition FROM brand_premium_items WHERE user_id=? AND kind='font'",[$brand])->fetchAll()as $t)$bytes+=(int)(json_decode($t['definition'],true)['bytes']??0);
    return $bytes;
}
