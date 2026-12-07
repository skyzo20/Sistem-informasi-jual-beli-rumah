<?php
declare(strict_types=1);

function current_user(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $statement = app_db()->prepare(
        'SELECT u.id, u.email, u.name, u.is_active, r.role_key, r.name AS role_name
         FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id'
    );
    $statement->execute(['id' => $_SESSION['user_id']]);
    $user = $statement->fetch();
    if (!$user || (int) $user['is_active'] !== 1) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function user_permissions(array $user): array
{
    if ($user['role_key'] === 'admin') {
        return array_column(app_db()->query('SELECT permission_key FROM permissions')->fetchAll(), 'permission_key');
    }

    $statement = app_db()->prepare(
        'SELECT p.permission_key
         FROM role_permissions rp
         JOIN permissions p ON p.id = rp.permission_id
         JOIN roles r ON r.id = rp.role_id
         JOIN users u ON u.role_id = r.id
         WHERE u.id = :user_id AND rp.enabled = 1
         ORDER BY p.permission_key'
    );
    $statement->execute(['user_id' => $user['id']]);
    return array_column($statement->fetchAll(), 'permission_key');
}

function require_user(): array
{
    $user = current_user();
    if ($user === null) {
        throw new HttpException(401, 'Silakan masuk untuk melanjutkan.');
    }
    return $user;
}

function require_permission(array $user, string $permission): void
{
    if ($user['role_key'] === 'admin') {
        return;
    }
    if (!in_array($permission, user_permissions($user), true)) {
        throw new HttpException(403, 'Anda tidak memiliki izin untuk tindakan ini.');
    }
}

function require_csrf_for_write(): void
{
    if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        enforce_csrf();
    }
}
