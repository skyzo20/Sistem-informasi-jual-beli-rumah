<?php
declare(strict_types=1);

define('APP_ROOT', __DIR__);

// Database configuration
// Untuk InfinityFree, isi env variabel melalui .htaccess atau panel kontrol:
// DB_TYPE=mysql
// DB_HOST=sqlxxx.infinityfree.com (atau host yang diberikan InfinityFree)
// DB_NAME=if0_3xxxxxx_database
// DB_USER=if0_3xxxxxx
// DB_PASS=password_database_anda

$env = function (string $key, string $default = ''): string {
    $val = getenv($key);
    return $val === false ? $default : $val;
};

define('DB_TYPE', $env('DB_TYPE', 'sqlite'));
define('DB_HOST', $env('DB_HOST', ''));
define('DB_NAME', $env('DB_NAME', ''));
define('DB_USER', $env('DB_USER', ''));
define('DB_PASS', $env('DB_PASS', ''));

function app_database_path(): string
{
    $configured = getenv('APP_DB_PATH');
    return $configured !== false && $configured !== ''
        ? $configured
        : APP_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'app.sqlite';
}

</write_to_file>