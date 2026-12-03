<?php
declare(strict_types=1);if(PHP_SAPI!=='cli')exit;
$root='C:/laragon/www/watermark-remover';$c=require $root.'/config/local.php';$db=new PDO($c['dsn'],$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label."\n";$n++;}
function request(string $path):array{$ch=curl_init('http://localhost/'.$path);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false]);$out=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$size=(int)curl_getinfo($ch,CURLINFO_HEADER_SIZE);if($out===false)throw new RuntimeException(curl_error($ch));curl_close($ch);return [$code,substr($out,0,$size),substr($out,$size)];}
$home=request('watermark-remover/public/');check($home[0]===200&&str_contains($home[2],'Remove the mark.')&&str_contains($home[2],'Make your mark.'),'Redesigned unified SaaS landing page');
check(str_contains($home[2],'ADD YOUR OWN WATERMARK')&&str_contains($home[2],'VIDEO REPAIR.'),'Landing explains removal, repair and branding');
foreach(['assets/product-site.css','assets/studio-landscape.png','assets/suite-demo.js','assets/suite.js','assets/suite-brand.js','assets/suite-brand.css','brand/assets/app.js']as $p)check(request('watermark-remover/public/'.$p)[0]===200,'Public asset '.$p);
$catalog=request('watermark-remover/public/product-api.php?action=catalog');check($catalog[0]===200&&count(json_decode($catalog[2],true)['features'])===31,'Shared website and studio feature catalogue');
$legacy=request('WatermarkStudio/public/');check($legacy[0]===307&&str_contains($legacy[1],'/watermark-remover/public/brand/'),'Old Studio redirects to unified branding');
check(request('WatermarkStudio/')[0]===302,'Old root redirects to unified landing');
foreach(['modules/brand/config/auth.key','modules/brand/storage/','config/local.php']as $p)check(in_array(request('watermark-remover/'.$p)[0],[403,404],true),'Private path denied '.$p);
$guard=request('watermark-remover/public/brand/');check($guard[0]===302&&str_contains($guard[1],'app.php?entry=brand'),'Branding requires shared authentication and preserves entry context');
check(request('watermark-remover/public/brand/api.php?action=state')[0]===401,'Brand API denies unauthenticated data access');
check((int)$db->query("SELECT value_json FROM settings WHERE name='suite_version'")->fetchColumn()===7,'Unified schema version');
check((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()===1&&(int)$db->query('SELECT COUNT(*) FROM suite_accounts')->fetchColumn()===1,'Existing account linked once');
check((int)$db->query('SELECT COUNT(*) FROM brand_projects')->fetchColumn()===3,'Existing branding projects available');
check((int)$db->query('SELECT COUNT(*) FROM media')->fetchColumn()===14,'Existing cleanup records available');
check((int)$db->query("SELECT value_json FROM settings WHERE name='free_videos'")->fetchColumn()===10,'Ten free videos per email per day');
check((int)$db->query("SELECT value_json FROM settings WHERE name='retained_videos'")->fetchColumn()===10,'Ten saved free videos policy');
$heartbeat=json_decode(file_get_contents($root.'/storage/suite-heartbeat'),true);check(time()-$heartbeat['at']<30&&count($heartbeat['engines'])===2,'Unified supervisor has two engines');
check(time()-(int)$db->query("SELECT value FROM brand_settings WHERE name='worker_heartbeat'")->fetchColumn()<30,'Branding worker heartbeat fresh');
check(time()-filemtime($root.'/storage/worker-heartbeat')<30,'Cleanup worker heartbeat fresh');
foreach(['ffmpeg','ffprobe']as $key)check(is_file($c[$key])&&str_contains($c[$key],'/modules/brand/'),'Independent '.$key.' binary');
check(is_file($root.'/modules/brand/tools/whisper-tiny/model.bin'),'Local caption model preserved');
check((int)$db->query("SELECT value_json FROM settings WHERE name='product_version'")->fetchColumn()===8,'V8 product migration installed');check((int)$db->query('SELECT is_owner FROM users ORDER BY id LIMIT 1')->fetchColumn()===1,'Existing administrator has owner grant permission');check(is_file($root.'/public/assets/v8.js'),'New studio workflow UI deployed');echo "ALL $n LIVE UNIFICATION CHECKS PASSED\n";
