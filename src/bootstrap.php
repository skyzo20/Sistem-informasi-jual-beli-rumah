<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'HttpException.php';

function app_db(): PDO
{
    if (($GLOBALS['app_pdo'] ?? null) instanceof PDO) {
        return $GLOBALS['app_pdo'];
    }

    $dbType = DB_TYPE;

    if ($dbType === 'mysql') {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS);
    } else {
        $path = app_database_path();
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Direktori database tidak dapat dibuat.');
        }

        $pdo = new PDO('sqlite:' . $path);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $GLOBALS['app_pdo'] = $pdo;
    return $pdo;
}

function close_app_db(): void
{
    unset($GLOBALS['app_pdo']);
}

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'httponly' => true,
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function require_schema(): void
{
    $tables = app_db()->query(
        "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'users'"
    )->fetchColumn();
    if ($tables === false) {
        throw new RuntimeException('Database belum disiapkan. Jalankan: php scripts/setup.php');
    }
}

start_app_session();
