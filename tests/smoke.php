<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';

function assert_same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            $message . ' (diharapkan ' . var_export($expected, true) .
            ', diterima ' . var_export($actual, true) . ')'
        );
    }
}

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function http_request(
    string $baseUrl,
    string $cookiePath,
    string $path,
    string $method = 'GET',
    ?array $body = null,
    ?string $csrf = null
): array {
    $handle = curl_init($baseUrl . $path);
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($csrf !== null) {
        $headers[] = 'X-CSRF-Token: ' . $csrf;
    }
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEFILE => $cookiePath,
        CURLOPT_COOKIEJAR => $cookiePath,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        CURLOPT_TIMEOUT => 4,
    ]);
    $response = curl_exec($handle);
    if ($response === false) {
        $error = curl_error($handle);
        curl_close($handle);
        throw new RuntimeException('Permintaan HTTP gagal: ' . $error);
    }
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Respons API bukan JSON: ' . $response);
    }
    return [$status, $decoded];
}

function sign_in(string $baseUrl, string $cookiePath, string $email, string $password): string
{
    [$status, $session] = http_request($baseUrl, $cookiePath, '/api/session');
    assert_same(200, $status, 'Sesi awal harus tersedia');
    [$status, $result] = http_request(
        $baseUrl,
        $cookiePath,
        '/api/login',
        'POST',
        ['email' => $email, 'password' => $password],
        $session['csrfToken']
    );
    assert_same(200, $status, 'Login ' . $email . ' harus berhasil');
    assert_true(!empty($result['csrfToken']), 'Login harus mengembalikan token CSRF baru');
    return $result['csrfToken'];
}

function remove_test_files(array $paths): void
{
    foreach ($paths as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

if (!extension_loaded('curl')) {
    throw new RuntimeException('Ekstensi PHP curl dibutuhkan untuk menjalankan uji smoke.');
}

$temporaryRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'project-hub-' . bin2hex(random_bytes(5));
if (!mkdir($temporaryRoot, 0775, true)) {
    throw new RuntimeException('Direktori uji sementara tidak dapat dibuat.');
}
$databasePath = $temporaryRoot . DIRECTORY_SEPARATOR . 'test.sqlite';
putenv('APP_DB_PATH=' . $databasePath);

require APP_ROOT . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require APP_ROOT . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'database.php';
run_migrations();
seed_database();

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) {
    throw new RuntimeException('Port uji tidak tersedia: ' . $error);
}
$address = stream_socket_get_name($socket, false);
fclose($socket);
$port = (int) substr(strrchr((string) $address, ':'), 1);
$baseUrl = 'http://127.0.0.1:' . $port;
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', APP_ROOT . DIRECTORY_SEPARATOR . 'public', APP_ROOT . DIRECTORY_SEPARATOR . 'router.php'],
    $descriptors,
    $pipes,
    APP_ROOT
);
if (!is_resource($server)) {
    throw new RuntimeException('Server PHP untuk uji smoke tidak dapat dijalankan.');
}
stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);

$cookiePaths = [
    $temporaryRoot . DIRECTORY_SEPARATOR . 'admin.cookies',
    $temporaryRoot . DIRECTORY_SEPARATOR . 'staff.cookies',
];

try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $probe = @file_get_contents($baseUrl . '/');
        if ($probe !== false && str_contains($probe, 'RuangKerja')) {
            $ready = true;
            break;
        }
        usleep(100000);
    }
    assert_true($ready, 'Server PHP harus siap merespons');

    [$status] = http_request($baseUrl, $cookiePaths[0], '/api/properties');
    assert_same(401, $status, 'Endpoint CRUD harus menolak pengguna anonim');
    $adminToken = sign_in($baseUrl, $cookiePaths[0], 'admin@propertihub.local', 'Admin123!');
    [$status, $adminSession] = http_request($baseUrl, $cookiePaths[0], '/api/session');
    assert_same(200, $status, 'Sesi administrator harus terbaca');
    assert_same('admin', $adminSession['user']['role_key'], 'Akun pertama harus memiliki role admin');
    [$status] = http_request($baseUrl, $cookiePaths[0], '/api/projects', 'POST', ['title' => 'Tanpa token CSRF']);
    assert_same(419, $status, 'Perubahan data harus menolak permintaan tanpa token CSRF');

    [$status, $properties] = http_request($baseUrl, $cookiePaths[0], '/api/properties?search=Tampan&status=available&page=1&per_page=5');
    assert_same(200, $status, 'Pencarian dan filter properti harus berfungsi');
    assert_true($properties['pagination']['total'] >= 1, 'Pencarian properti seed harus menemukan data');
    assert_true(count($properties['data']) <= 5, 'Pagination harus membatasi jumlah baris');

    [$status, $property] = http_request($baseUrl, $cookiePaths[0], '/api/properties', 'POST', [
        'title' => 'Rumah Uji Integrasi',
        'address' => 'Jl. Uji No. 1',
        'city' => 'Jakarta',
        'price' => 500000000,
        'type' => 'rumah',
        'bedrooms' => 2,
        'bathrooms' => 1,
        'land_area' => 80,
        'building_area' => 60,
        'description' => 'Properti dibuat oleh uji smoke.',
        'status' => 'available',
    ], $adminToken);
    assert_same(201, $status, 'Properti harus dapat dibuat');
    $propertyId = (int) $property['data']['id'];
    [$status, $propertyRead] = http_request($baseUrl, $cookiePaths[0], '/api/properties/' . $propertyId);
    assert_same(200, $status, 'Properti harus dapat dibaca');
    assert_same('Rumah Uji Integrasi', $propertyRead['data']['title'], 'Properti harus menyimpan judul');
    [$status, $propertyUpdated] = http_request($baseUrl, $cookiePaths[0], '/api/properties/' . $propertyId, 'PUT', [
        'title' => 'Rumah Uji Integrasi Diperbarui',
        'address' => 'Jl. Uji No. 2',
        'city' => 'Jakarta',
        'price' => 550000000,
        'type' => 'apartemen',
        'bedrooms' => 3,
        'bathrooms' => 2,
        'land_area' => 100,
        'building_area' => 80,
        'description' => 'Deskripsi diperbarui.',
        'status' => 'reserved',
    ], $adminToken);
    assert_same(200, $status, 'Properti harus dapat diperbarui');
    assert_same('reserved', $propertyUpdated['data']['status'], 'Pembaruan properti harus tersimpan');

    [$status, $tx] = http_request($baseUrl, $cookiePaths[0], '/api/transactions', 'POST', [
        'property_id' => $propertyId,
        'buyer_id' => (int) app_db()->query("SELECT id FROM users WHERE email = 'staff@propertihub.local'")->fetchColumn(),
        'seller_id' => (int) $adminSession['user']['id'],
        'transaction_date' => date('Y-m-d'),
        'amount' => 550000000,
        'status' => 'pending',
        'notes' => 'Transaksi uji smoke.',
    ], $adminToken);
    assert_same(201, $status, 'Transaksi harus dapat dibuat');
    $txId = (int) $tx['data']['id'];
    [$status, $txRead] = http_request($baseUrl, $cookiePaths[0], '/api/transactions/' . $txId);
    assert_same(200, $status, 'Transaksi harus dapat dibaca');
    assert_same('pending', $txRead['data']['status'], 'Transaksi harus menyimpan status');
    [$status, $txUpdated] = http_request($baseUrl, $cookiePaths[0], '/api/transactions/' . $txId, 'PUT', [
        'property_id' => $propertyId,
        'buyer_id' => (int) app_db()->query("SELECT id FROM users WHERE email = 'staff@propertihub.local'")->fetchColumn(),
        'seller_id' => (int) $adminSession['user']['id'],
        'transaction_date' => date('Y-m-d'),
        'amount' => 550000000,
        'status' => 'completed',
        'notes' => 'Transaksi selesai.',
    ], $adminToken);
    assert_same(200, $status, 'Transaksi harus dapat diperbarui');
    assert_same('completed', $txUpdated['data']['status'], 'Pembaruan transaksi harus tersimpan');

    [$status] = http_request($baseUrl, $cookiePaths[0], '/api/transactions/' . $txId, 'DELETE', null, $adminToken);
    assert_same(200, $status, 'Transaksi harus dapat dihapus');
    [$status] = http_request($baseUrl, $cookiePaths[0], '/api/properties/' . $propertyId, 'DELETE', null, $adminToken);
    assert_same(200, $status, 'Properti harus dapat dihapus setelah transaksinya dihapus');

    [$status, $roles] = http_request($baseUrl, $cookiePaths[0], '/api/admin/roles');
    assert_same(200, $status, 'Administrator harus dapat mengelola role');
    $staffPermissions = array_keys(array_filter($roles['roles'][2]['permissions']));
    $staffPermissions = array_values(array_diff($staffPermissions, ['tasks.create']));
    [$status] = http_request(
        $baseUrl,
        $cookiePaths[0],
        '/api/admin/roles/staff/permissions',
        'PUT',
        ['permissions' => $staffPermissions],
        $adminToken
    );
    assert_same(200, $status, 'Izin role staf harus dapat diubah');
    [$status] = http_request(
        $baseUrl,
        $cookiePaths[0],
        '/api/admin/roles/admin/permissions',
        'PUT',
        ['permissions' => []],
        $adminToken
    );
    assert_same(403, $status, 'Role admin harus dilindungi');

    $staffToken = sign_in($baseUrl, $cookiePaths[1], 'staff@propertihub.local', 'Staff123!');
    [$status] = http_request($baseUrl, $cookiePaths[1], '/api/properties');
    assert_same(200, $status, 'Staf harus dapat membaca properti');
    [$status] = http_request($baseUrl, $cookiePaths[1], '/api/admin/roles');
    assert_same(403, $status, 'Staf tidak boleh mengakses panel RBAC');
    [$status] = http_request($baseUrl, $cookiePaths[1], '/api/properties', 'POST', ['title' => 'Tidak diizinkan'], $staffToken);
    assert_same(403, $status, 'Staf tidak boleh membuat properti');
    [$status] = http_request($baseUrl, $cookiePaths[1], '/api/transactions', 'POST', [
        'property_id' => 1,
        'buyer_id' => 1,
        'seller_id' => 1,
        'transaction_date' => date('Y-m-d'),
        'amount' => 100000,
    ], $staffToken);
    assert_same(403, $status, 'Izin transactions.create yang dicabut harus langsung berlaku');

    [$status, $users] = http_request($baseUrl, $cookiePaths[0], '/api/admin/users');
    assert_same(200, $status, 'Administrator harus dapat melihat akun');
    $manager = array_values(array_filter($users['data'], static fn (array $account): bool => $account['role_key'] === 'manager'))[0];
    [$status] = http_request($baseUrl, $cookiePaths[0], '/api/admin/users/' . $manager['id'] . '/role', 'PATCH', ['role_key' => 'staff'], $adminToken);
    assert_same(200, $status, 'Administrator harus dapat menetapkan role akun');
    [$status] = http_request($baseUrl, $cookiePaths[0], '/api/admin/users/1/role', 'PATCH', ['role_key' => 'staff'], $adminToken);
    assert_same(403, $status, 'Role akun administrator inti harus tetap terlindungi');

    echo "PASS: autentikasi, validasi, pencarian/pagination, CRUD properti dan transaksi, relasi, penetapan role, dan RBAC.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    close_app_db();
    remove_test_files($cookiePaths);
    remove_test_files([
        $databasePath,
        $databasePath . '-journal',
        $databasePath . '-wal',
        $databasePath . '-shm',
    ]);
    if (is_dir($temporaryRoot)) {
        rmdir($temporaryRoot);
    }
}
