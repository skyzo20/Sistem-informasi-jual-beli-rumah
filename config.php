<?php
declare(strict_types=1);

define('APP_ROOT', __DIR__);

function app_database_path(): string
{
    $configured = getenv('APP_DB_PATH');
    return $configured !== false && $configured !== ''
        ? $configured
        : APP_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'app.sqlite';
}
