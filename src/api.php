<?php
declare(strict_types=1);

function api_resource_config(string $entity): array
{
    $resources = [
        'properties' => [
            'table' => 'properties',
            'select' => 'SELECT p.id, p.title, p.address, p.city, p.price, p.type, p.bedrooms,
                                p.bathrooms, p.land_area, p.building_area, p.description, p.status,
                                p.seller_id, u.name AS seller_name, p.created_at, p.updated_at
                         FROM properties p LEFT JOIN users u ON u.id = p.seller_id',
            'from' => 'properties p LEFT JOIN users u ON u.id = p.seller_id',
            'id_column' => 'p.id',
            'status_column' => 'p.status',
            'search' => ['p.title', 'p.address', 'p.city', 'p.description'],
            'statuses' => ['available', 'reserved', 'sold'],
            'permission' => 'properties',
        ],
        'transactions' => [
            'table' => 'transactions',
            'select' => 'SELECT t.id, t.property_id, p.title AS property_title, t.buyer_id,
                                b.name AS buyer_name, t.seller_id, s.name AS seller_name,
                                t.transaction_date, t.amount, t.status, t.notes,
                                t.created_at, t.updated_at
                         FROM transactions t
                         JOIN properties p ON p.id = t.property_id
                         JOIN users b ON b.id = t.buyer_id
                         JOIN users s ON s.id = t.seller_id',
            'from' => 'transactions t
                       JOIN properties p ON p.id = t.property_id
                        JOIN users b ON b.id = t.buyer_id
                        JOIN users s ON s.id = t.seller_id',
            'id_column' => 't.id',
            'status_column' => 't.status',
            'search' => ['p.title', 'b.name', 's.name', 't.notes'],
            'statuses' => ['pending', 'completed', 'cancelled'],
            'permission' => 'transactions',
        ],
    ];

    if (!isset($resources[$entity])) {
        throw new HttpException(404, 'Fitur yang diminta tidak ditemukan.');
    }
    return $resources[$entity];
}

function validate_resource(string $entity, array $input, ?array $existing = null): array
{
    $value = static fn (string $key): mixed => array_key_exists($key, $input)
        ? $input[$key]
        : ($existing[$key] ?? null);
    $data = [];

    if ($entity === 'properties') {
        $data['title'] = required_text(['title' => $value('title')], 'title', 120, 'Judul properti');
        $data['address'] = required_text(['address' => $value('address')], 'address', 255, 'Alamat');
        $data['city'] = required_text(['city' => $value('city')], 'city', 100, 'Kota');
        $data['price'] = positive_id(['price' => $value('price')], 'price', 'Harga');
        $data['type'] = enum_value(
            ['type' => $value('type')],
            'type',
            ['rumah', 'apartemen', 'villa', 'rumah_kotak'],
            'Tipe properti',
            'rumah'
        );
        $data['bedrooms'] = (int) ($value('bedrooms') ?? 0);
        $data['bathrooms'] = (int) ($value('bathrooms') ?? 0);
        $data['land_area'] = (int) ($value('land_area') ?? 0);
        $data['building_area'] = (int) ($value('building_area') ?? 0);
        $data['description'] = optional_text(['description' => $value('description')], 'description', 2000, 'Deskripsi');
        $data['status'] = enum_value(
            ['status' => $value('status')],
            'status',
            ['available', 'reserved', 'sold'],
            'Status properti',
            'available'
        );
        return $data;
    }

    if ($entity === 'transactions') {
        $data['property_id'] = positive_id(['property_id' => $value('property_id')], 'property_id', 'Properti');
        $data['buyer_id'] = positive_id(['buyer_id' => $value('buyer_id')], 'buyer_id', 'Pembeli');
        $data['seller_id'] = positive_id(['seller_id' => $value('seller_id')], 'seller_id', 'Penjual');
        $data['transaction_date'] = optional_date(['transaction_date' => $value('transaction_date')], 'transaction_date', 'Tanggal transaksi');
        $data['amount'] = positive_id(['amount' => $value('amount')], 'amount', 'Nominal transaksi');
        $data['status'] = enum_value(
            ['status' => $value('status')],
            'status',
            ['pending', 'completed', 'cancelled'],
            'Status transaksi',
            'pending'
        );
        $data['notes'] = optional_text(['notes' => $value('notes')], 'notes', 1000, 'Catatan');
        return $data;
    }

    throw new HttpException(404, 'Fitur yang diminta tidak ditemukan.');
}

function resource_row(string $entity, int $id): array
{
    $config = api_resource_config($entity);
    $statement = app_db()->prepare($config['select'] . ' WHERE ' . $config['id_column'] . ' = :id');
    $statement->execute(['id' => $id]);
    $record = $statement->fetch();
    if (!$record) {
        throw new HttpException(404, 'Data tidak ditemukan.');
    }
    return $record;
}

function handle_resource_request(string $entity, ?int $id, array $user): never
{
    $config = api_resource_config($entity);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $permission = $config['permission'];

    if ($method === 'GET') {
        require_permission($user, $permission . '.view');
        if ($id !== null) {
            json_response(['data' => resource_row($entity, $id)]);
        }

        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $perPage = filter_var($_GET['per_page'] ?? '10', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($page === false || $perPage === false) {
            throw new HttpException(400, 'Parameter halaman tidak valid.');
        }

        $where = [];
        $parameters = [];
        $rawSearch = $_GET['search'] ?? '';
        if (!is_string($rawSearch)) {
            throw new HttpException(400, 'Parameter pencarian tidak valid.');
        }
        $search = trim($rawSearch);
        if ($search !== '') {
            $clauses = [];
            foreach ($config['search'] as $index => $column) {
                $key = 'search_' . $index;
                $clauses[] = $column . ' LIKE :' . $key;
                $parameters[$key] = '%' . $search . '%';
            }
            $where[] = '(' . implode(' OR ', $clauses) . ')';
        }
        $status = trim((string) ($_GET['status'] ?? ''));
        if ($status !== '') {
            if (!in_array($status, $config['statuses'], true)) {
                throw new HttpException(422, 'Filter status tidak valid.', ['field' => 'status']);
            }
            $where[] = $config['status_column'] . ' = :status';
            $parameters['status'] = $status;
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $countQuery = app_db()->prepare('SELECT COUNT(*) FROM ' . $config['from'] . $whereSql);
        $countQuery->execute($parameters);
        $total = (int) $countQuery->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $listQuery = app_db()->prepare(
            $config['select'] . $whereSql . ' ORDER BY ' . $config['id_column'] . ' DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $listQuery->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $listQuery->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $listQuery->bindValue(':offset', $offset, PDO::PARAM_INT);
        $listQuery->execute();
        json_response([
            'data' => $listQuery->fetchAll(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    if ($method === 'POST') {
        require_permission($user, $permission . '.create');
        $input = validate_resource($entity, request_body());
        if ($entity === 'properties') {
            $input['seller_id'] = (int) $user['id'];
        }
        $columns = array_keys($input);
        $sql = 'INSERT INTO ' . $config['table'] . ' (' . implode(', ', $columns) . ')
                VALUES (:' . implode(', :', $columns) . ')';
        $statement = app_db()->prepare($sql);
        $statement->execute($input);
        json_response(['data' => resource_row($entity, (int) app_db()->lastInsertId())], 201);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        require_permission($user, $permission . '.update');
        if ($id === null) {
            throw new HttpException(405, 'Metode ini memerlukan ID data.');
        }
        $existing = resource_row($entity, $id);
        $input = validate_resource($entity, request_body(), $existing);
        $sets = array_map(static fn (string $column): string => $column . ' = :' . $column, array_keys($input));
        $input['updated_at'] = date('Y-m-d H:i:s');
        $sets[] = 'updated_at = :updated_at';
        $input['id'] = $id;
        $statement = app_db()->prepare(
            'UPDATE ' . $config['table'] . ' SET ' . implode(', ', $sets) . ' WHERE id = :id'
        );
        $statement->execute($input);
        json_response(['data' => resource_row($entity, $id)]);
    }

    if ($method === 'DELETE') {
        require_permission($user, $permission . '.delete');
        if ($id === null) {
            throw new HttpException(405, 'Metode ini memerlukan ID data.');
        }
        resource_row($entity, $id);
        $statement = app_db()->prepare('DELETE FROM ' . $config['table'] . ' WHERE id = :id');
        $statement->execute(['id' => $id]);
        json_response(['message' => 'Data berhasil dihapus.']);
    }

    header('Allow: GET, POST, PUT, PATCH, DELETE');
    throw new HttpException(405, 'Metode permintaan tidak didukung.');
}

function handle_api_request(string $path): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($path === '/api/session' && $method === 'GET') {
        $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
        $user = current_user();
        json_response([
            'user' => $user,
            'permissions' => $user === null ? [] : user_permissions($user),
            'csrfToken' => $_SESSION['csrf_token'],
        ]);
    }

    if ($path === '/api/login' && $method === 'POST') {
        enforce_csrf();
        $input = request_body();
        $email = email_value($input);
        $password = $input['password'] ?? '';
        if (!is_string($password) || $password === '' || strlen($password) > 1024) {
            throw new HttpException(422, 'Kata sandi wajib diisi.', ['field' => 'password']);
        }
        $statement = app_db()->prepare(
            'SELECT u.id, u.password_hash, u.is_active FROM users u WHERE u.email = :email'
        );
        $statement->execute(['email' => $email]);
        $account = $statement->fetch();
        if (!$account || (int) $account['is_active'] !== 1 || !password_verify($password, $account['password_hash'])) {
            throw new HttpException(401, 'Email atau kata sandi tidak cocok.');
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $account['id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $user = current_user();
        json_response([
            'user' => $user,
            'permissions' => user_permissions($user),
            'csrfToken' => $_SESSION['csrf_token'],
        ]);
    }

    if ($path === '/api/logout' && $method === 'POST') {
        $user = require_user();
        require_csrf_for_write();
        session_unset();
        session_regenerate_id(true);
        json_response(['message' => 'Anda berhasil keluar.']);
    }

    $user = require_user();
    require_csrf_for_write();

    if ($path === '/api/dashboard' && $method === 'GET') {
        $stats = [];
        foreach (['properties', 'transactions'] as $entity) {
            if (!in_array($entity . '.view', user_permissions($user), true) && $user['role_key'] !== 'admin') {
                continue;
            }
            $stats[$entity] = (int) app_db()->query('SELECT COUNT(*) FROM ' . $entity)->fetchColumn();
        }
        $recentTransactions = [];
        if (isset($stats['transactions'])) {
            $recentTransactions = app_db()->query(
                'SELECT t.id, p.title AS property_title, b.name AS buyer_name, s.name AS seller_name,
                        t.status, t.transaction_date, t.amount
                 FROM transactions t
                 JOIN properties p ON p.id = t.property_id
                 JOIN users b ON b.id = t.buyer_id
                 JOIN users s ON s.id = t.seller_id
                 ORDER BY t.id DESC LIMIT 5'
            )->fetchAll();
        }
        json_response(['stats' => $stats, 'recentTransactions' => $recentTransactions]);
    }

    if ($path === '/api/admin/roles' && $method === 'GET') {
        require_permission($user, 'manage_access');
        $roles = app_db()->query('SELECT id, role_key, name, is_core FROM roles ORDER BY id')->fetchAll();
        $permissions = app_db()->query('SELECT permission_key, description FROM permissions ORDER BY permission_key')->fetchAll();
        $grants = app_db()->query(
            'SELECT r.role_key, p.permission_key, rp.enabled
             FROM role_permissions rp
             JOIN roles r ON r.id = rp.role_id
             JOIN permissions p ON p.id = rp.permission_id'
        )->fetchAll();
        foreach ($roles as &$role) {
            $role['permissions'] = [];
            foreach ($grants as $grant) {
                if ($grant['role_key'] === $role['role_key']) {
                    $role['permissions'][$grant['permission_key']] = (bool) $grant['enabled'];
                }
            }
        }
        unset($role);
        json_response(['roles' => $roles, 'permissions' => $permissions]);
    }

    if ($path === '/api/users' && $method === 'GET') {
        $users = app_db()->query(
            'SELECT u.id, u.email, u.name, r.role_key, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.is_active = 1 ORDER BY u.name'
        )->fetchAll();
        json_response(['data' => $users]);
    }

    if ($path === '/api/admin/users' && $method === 'GET') {
        require_permission($user, 'manage_access');
        $users = app_db()->query(
            'SELECT u.id, u.email, u.name, u.is_active, r.role_key, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.id'
        )->fetchAll();
        json_response(['data' => $users]);
    }

    if (preg_match('#^/api/admin/roles/([a-z_]+)/permissions$#', $path, $matches) === 1) {
        require_permission($user, 'manage_access');
        if ($method !== 'PUT') {
            header('Allow: PUT');
            throw new HttpException(405, 'Gunakan metode PUT untuk mengubah izin role.');
        }
        $roleKey = $matches[1];
        if (!in_array($roleKey, ['manager', 'staff'], true)) {
            throw new HttpException(403, 'Role administrator merupakan role inti dan tidak dapat diubah.');
        }
        $body = request_body();
        $granted = $body['permissions'] ?? null;
        if (!is_array($granted) || array_filter($granted, 'is_string') !== $granted) {
            throw new HttpException(422, 'Daftar izin tidak valid.', ['field' => 'permissions']);
        }
        $available = array_column(
            app_db()->query('SELECT permission_key FROM permissions')->fetchAll(),
            'permission_key'
        );
        if (array_diff($granted, $available) !== []) {
            throw new HttpException(422, 'Daftar berisi izin yang tidak dikenal.', ['field' => 'permissions']);
        }
        $roleStatement = app_db()->prepare('SELECT id FROM roles WHERE role_key = :role');
        $roleStatement->execute(['role' => $roleKey]);
        $roleId = (int) $roleStatement->fetchColumn();
        $update = app_db()->prepare(
            'UPDATE role_permissions SET enabled = :enabled
             WHERE role_id = :role_id AND permission_id = (
                 SELECT id FROM permissions WHERE permission_key = :permission
             )'
        );
        app_db()->beginTransaction();
        try {
            foreach ($available as $permission) {
                $update->execute([
                    'enabled' => in_array($permission, $granted, true) ? 1 : 0,
                    'role_id' => $roleId,
                    'permission' => $permission,
                ]);
            }
            app_db()->commit();
        } catch (Throwable $exception) {
            if (app_db()->inTransaction()) {
                app_db()->rollBack();
            }
            throw $exception;
        }
        json_response(['message' => 'Izin role berhasil diperbarui.']);
    }

    if (preg_match('#^/api/admin/users/([0-9]+)/role$#', $path, $matches) === 1) {
        require_permission($user, 'manage_access');
        if ($method !== 'PATCH') {
            header('Allow: PATCH');
            throw new HttpException(405, 'Gunakan metode PATCH untuk mengubah role akun.');
        }
        $targetId = (int) $matches[1];
        $body = request_body();
        $roleKey = $body['role_key'] ?? null;
        if (!is_string($roleKey) || !in_array($roleKey, ['manager', 'staff'], true)) {
            throw new HttpException(422, 'Akun dapat ditetapkan sebagai manager atau staff.', ['field' => 'role_key']);
        }
        $target = app_db()->prepare(
            'SELECT u.id, r.role_key FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id'
        );
        $target->execute(['id' => $targetId]);
        $targetUser = $target->fetch();
        if (!$targetUser) {
            throw new HttpException(404, 'Akun tidak ditemukan.');
        }
        if ($targetUser['role_key'] === 'admin') {
            throw new HttpException(403, 'Akun administrator inti tidak dapat diubah.');
        }
        if ($targetId === (int) $user['id']) {
            throw new HttpException(422, 'Role akun yang sedang digunakan tidak dapat diubah.');
        }
        $role = app_db()->prepare('SELECT id FROM roles WHERE role_key = :role');
        $role->execute(['role' => $roleKey]);
        $update = app_db()->prepare('UPDATE users SET role_id = :role_id, updated_at = :updated_at WHERE id = :id');
        $update->execute([
            'role_id' => (int) $role->fetchColumn(),
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $targetId,
        ]);
        json_response(['message' => 'Role akun berhasil diperbarui.']);
    }

    if (preg_match('#^/api/(properties|transactions)(?:/([0-9]+))?$#', $path, $matches) === 1) {
        handle_resource_request($matches[1], isset($matches[2]) ? (int) $matches[2] : null, $user);
    }

    throw new HttpException(404, 'Endpoint tidak ditemukan.');
}
