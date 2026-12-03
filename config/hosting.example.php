<?php
declare(strict_types=1);
// Container template only. Existing config/local.php is never overwritten.
$host=(string)(getenv('WR_DB_HOST')?:'db');
$database=(string)(getenv('WR_DB_NAME')?:'watermark_remover');
$username=(string)(getenv('WR_DB_USER')?:'watermark_remover');
$passwordFile=(string)(getenv('WR_DB_PASSWORD_FILE')?:'/run/secrets/db_password');
if(!preg_match('/^[a-zA-Z0-9_.-]+$/D',$host)||!preg_match('/^[a-zA-Z0-9_]+$/D',$database))throw new RuntimeException('Invalid database host or name.');
if(!is_readable($passwordFile))throw new RuntimeException('The database password secret file is unavailable.');
$password=trim((string)file_get_contents($passwordFile));
if($password==='')throw new RuntimeException('The database password secret must not be empty.');
return [
    'dsn'=>'mysql:host='.$host.';port=3306;dbname='.$database.';charset=utf8mb4',
    'db_user'=>$username,'db_password'=>$password,
    'ffmpeg'=>'/usr/bin/ffmpeg','ffprobe'=>'/usr/bin/ffprobe','python'=>'/usr/bin/python3','php'=>'/usr/local/bin/php',
    'trusted_proxies'=>['172.29.19.2'],'max_file_bytes'=>2147483648,'max_user_bytes'=>21474836480,
    'max_batch_files'=>100,'max_pixels'=>50000000,'max_duration'=>21600,
];
