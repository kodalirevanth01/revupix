<?php
// Copy to config/local.php on a Linux server. Secrets stay outside the source package.
$readSecret=static function(string $name):string{
    $file=getenv($name.'_FILE');
    if($file){$value=@file_get_contents($file);if($value===false)throw new RuntimeException('Cannot read configured secret file: '.$name);return trim($value);}
    return (string)getenv($name);
};
$host=getenv('WR_DB_HOST')?:'db';$name=getenv('WR_DB_NAME')?:'watermark_remover';$port=(int)(getenv('WR_DB_PORT')?:3306);
if(!preg_match('/^[a-zA-Z0-9_.-]+$/',$host)||!preg_match('/^[a-zA-Z0-9_]+$/',$name))throw new RuntimeException('Invalid database host or name.');
return [
    'hosted_installation'=>true,
    'dsn'=>"mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
    'db_user'=>getenv('WR_DB_USER')?:'watermark_remover','db_password'=>$readSecret('WR_DB_PASSWORD'),
    'ffmpeg'=>getenv('WR_FFMPEG')?:'/usr/bin/ffmpeg','ffprobe'=>getenv('WR_FFPROBE')?:'/usr/bin/ffprobe',
    'python'=>getenv('WR_PYTHON')?:'/usr/bin/python3','php'=>getenv('WR_PHP')?:'/usr/local/bin/php',
    'trusted_proxies'=>array_values(array_filter(array_map('trim',explode(',',getenv('WR_TRUSTED_PROXIES')?:'')))),
    'max_file_bytes'=>2147483648,'max_user_bytes'=>21474836480,'max_batch_files'=>100,'max_pixels'=>50000000,'max_duration'=>21600,
];
