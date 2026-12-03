<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$mode=$argv[1]??'';$backup=$argv[2]??'';
$roots=['clean'=>'C:/laragon/www/watermark-remover','brand'=>'C:/laragon/www/WatermarkStudio'];
function connection(string $root):PDO{$c=require $root.'/config/local.php';return new PDO($c['dsn'],$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
function media_hashes(string $root,string $kind):array{$files=[];foreach($kind==='clean'?['uploads','outputs','thumbs','previews']:['uploads','exports']as $folder)foreach(glob($root.'/storage/'.$folder.'/*')?:[]as $file)if(is_file($file)&&!is_link($file)&&!str_ends_with($file,'.lock'))$files[$folder.'/'.basename($file)]=hash_file('sha256',$file);ksort($files);return $files;}
foreach($roots as $kind=>$root){$db=connection($root);
 if($mode==='preflight'||$mode==='snapshot'){
  $active=(int)$db->query($kind==='clean'?"SELECT COUNT(*) FROM media WHERE status IN ('queued','processing','uploading')":"SELECT COUNT(*) FROM jobs WHERE status IN ('queued','processing')")->fetchColumn();
  if($kind==='brand')$active+=(int)$db->query("SELECT COUNT(*) FROM studio_tasks WHERE status IN ('queued','processing')")->fetchColumn();
  if($active)throw new RuntimeException('Finish active work in '.$kind.' before migration.');
  if($kind==='brand'&&(int)$db->query("SELECT COUNT(*) FROM users WHERE totp_secret IS NOT NULL AND totp_secret<>''")->fetchColumn())throw new RuntimeException('Old Studio MFA requires a credential migration first.');
  if($mode==='preflight'){echo "$kind: no active work; ready.\n";continue;}
  if(!is_dir($backup)||!str_starts_with(strtolower(str_replace('\\','/',realpath($backup))),'c:/laragon/backups/watermark-studio-unified/'))throw new RuntimeException('Private backup directory required.');
  $snapshot=['root'=>$root,'tables'=>[],'media'=>media_hashes($root,$kind)];
  foreach($db->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_NUM)as $row){$table=$row[0];$snapshot['tables'][$table]=['schema'=>$db->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_NUM)[1],'rows'=>$db->query('SELECT * FROM `'.$table.'`')->fetchAll()];}
  $json=json_encode($snapshot,JSON_THROW_ON_ERROR);file_put_contents($backup.'/'.$kind.'-database.json',$json);if(hash_file('sha256',$backup.'/'.$kind.'-database.json')!==hash('sha256',$json))throw new RuntimeException('Snapshot write failed.');echo "$kind: ".count($snapshot['tables']).' tables and '.count($snapshot['media'])." media hashes backed up.\n";
 }elseif($mode==='stop'&&$kind==='brand'){$pid=(int)$db->query("SELECT value FROM settings WHERE name='worker_pid'")->fetchColumn();if($backup)file_put_contents($backup.'/legacy-worker.pid',(string)$pid);$db->exec("INSERT INTO settings(name,value) VALUES('worker_generation','2') ON DUPLICATE KEY UPDATE value=CAST(value AS UNSIGNED)+1");echo "Legacy branding worker requested to stop.\n";
 }elseif($mode==='configure'&&$kind==='clean'){$c=require $root.'/config/local.php';foreach(['ffmpeg','ffprobe']as $name)$c[$name]=$root.'/modules/brand/tools/ffmpeg/bin/'.$name.'.exe';file_put_contents($root.'/config/local.php','<?php return '.var_export($c,true).';');echo "Encoder paths now belong to the unified application.\n";
 }elseif($mode==='verify'){
  $before=json_decode(file_get_contents($backup.'/'.$kind.'-database.json'),true,512,JSON_THROW_ON_ERROR);$current=connection($roots['clean']);
  $compare=$kind==='clean'?['users'=>['id','email','password','role','active'],'batches'=>['id','user_id','name'],'media'=>['id','batch_id','token','name','status']]:['assets'=>null,'projects'=>null,'presets'=>null,'brand_kits'=>null,'project_revisions'=>null,'batch_workspaces'=>null,'batch_runs'=>null,'batch_items'=>null,'export_archives'=>null];
  foreach($compare as $table=>$columns){$rows=$before['tables'][$table]['rows'];$cols=$columns??array_keys($rows[0]??[]);if(!$cols)continue;$project=static fn($r)=>array_intersect_key($r,array_flip($cols));$expected=array_map($project,$rows);$actual=$current->query('SELECT `'.implode('`,`',$cols).'` FROM `'.($kind==='brand'?'brand_':'').$table.'`')->fetchAll();usort($expected,fn($a,$b)=>($a['id']??0)<=>($b['id']??0));usort($actual,fn($a,$b)=>($a['id']??0)<=>($b['id']??0));if($expected!=$actual)throw new RuntimeException('Preservation mismatch: '.$kind.'/'.$table);}
  $target=$kind==='clean'?$root:$roots['clean'].'/modules/brand';foreach($before['media']as $rel=>$hash)if(!is_file($target.'/storage/'.$rel)||hash_file('sha256',$target.'/storage/'.$rel)!==$hash)throw new RuntimeException('Media preservation mismatch: '.$kind.'/'.$rel);
  echo "$kind: account/project records and ".count($before['media'])." media hashes preserved.\n";
 }
}
