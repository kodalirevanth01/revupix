<?php
return [
    'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=watermark_remover;charset=utf8mb4',
    'db_user' => 'root', 'db_password' => '',
    'ffmpeg' => 'C:/laragon/www/watermark-remover/modules/brand/tools/ffmpeg/bin/ffmpeg.exe',
    'ffprobe' => 'C:/laragon/www/watermark-remover/modules/brand/tools/ffmpeg/bin/ffprobe.exe',
    'python' => 'C:/laragon/bin/watermark-studio-python/Scripts/python.exe',
    'php' => 'C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe',
    'max_file_bytes' => 2147483648,
    'max_user_bytes' => 21474836480,
    'max_batch_files' => 100,
    'max_pixels' => 50000000,
    'max_duration' => 21600,
];
