<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'http.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'auth.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'validation.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'api.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_starts_with($path, '/api/')) {
    try {
        require_schema();
        handle_api_request($path);
    } catch (HttpException $exception) {
        json_response([
            'error' => $exception->getMessage(),
            'details' => $exception->details,
        ], $exception->statusCode);
    } catch (PDOException $exception) {
        error_log((string) $exception);
        $isConstraint = str_contains(strtolower($exception->getMessage()), 'constraint');
        json_response([
            'error' => $isConstraint
                ? 'Data terkait masih digunakan atau melanggar aturan unik.'
                : 'Terjadi kesalahan database. Silakan coba kembali.',
        ], $isConstraint ? 409 : 500);
    } catch (Throwable $exception) {
        error_log((string) $exception);
        json_response(['error' => 'Terjadi kesalahan server. Silakan coba kembali.'], 500);
    }
}

readfile(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.html');
