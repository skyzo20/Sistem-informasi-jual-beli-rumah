<?php
declare(strict_types=1);

function run_migrations(): void
{
    $pdo = app_db();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            version TEXT PRIMARY KEY,
            applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $migrationFiles = glob(APP_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR .
        'migrations' . DIRECTORY_SEPARATOR . '*.sql');
    if ($migrationFiles === false) {
        throw new RuntimeException('Direktori migrasi tidak dapat dibaca.');
    }
    sort($migrationFiles, SORT_STRING);

    foreach ($migrationFiles as $file) {
        $version = basename($file);
        $check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE version = :version');
        $check->execute(['version' => $version]);
        if ($check->fetchColumn() !== false) {
            continue;
        }

        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException('Berkas migrasi gagal dibaca: ' . $version);
        }
        $pdo->beginTransaction();
        try {
            $pdo->exec($sql);
            $insert = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');
            $insert->execute(['version' => $version]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}

function seed_database(): void
{
    $pdo = app_db();
    $roles = [
        'admin' => 'Administrator',
        'manager' => 'Manajer',
        'staff' => 'Staf',
    ];
    $permissions = [];
    foreach (['properties', 'transactions'] as $entity) {
        $permissions[$entity . '.view'] = 'Melihat ' . $entity;
        $permissions[$entity . '.create'] = 'Menambahkan ' . $entity;
        $permissions[$entity . '.update'] = 'Mengubah ' . $entity;
        $permissions[$entity . '.delete'] = 'Menghapus ' . $entity;
    }
    $permissions['manage_access'] = 'Mengelola role, izin, dan penetapan akun';

    $roleGrants = [
        'admin' => array_keys($permissions),
        'manager' => array_values(array_filter(
            array_keys($permissions),
            static fn (string $permission): bool => $permission !== 'manage_access'
        )),
        'staff' => [
            'properties.view',
            'transactions.view',
            'transactions.create',
        ],
    ];
    $accounts = [
        ['admin@propertihub.local', 'Ayu Pratama', 'Admin123!', 'admin'],
        ['manager@propertihub.local', 'Bima Santoso', 'Manager123!', 'manager'],
        ['staff@propertihub.local', 'Citra Lestari', 'Staff123!', 'staff'],
    ];

    $pdo->beginTransaction();
    try {
        $insertRole = $pdo->prepare('INSERT OR IGNORE INTO roles (role_key, name) VALUES (:key, :name)');
        foreach ($roles as $key => $name) {
            $insertRole->execute(['key' => $key, 'name' => $name]);
        }

        $insertPermission = $pdo->prepare(
            'INSERT OR IGNORE INTO permissions (permission_key, description) VALUES (:key, :description)'
        );
        foreach ($permissions as $key => $description) {
            $insertPermission->execute(['key' => $key, 'description' => $description]);
        }

        $selectRole = $pdo->prepare('SELECT id FROM roles WHERE role_key = :key');
        $selectPermission = $pdo->prepare('SELECT id FROM permissions WHERE permission_key = :key');
        $insertGrant = $pdo->prepare(
            'INSERT OR IGNORE INTO role_permissions (role_id, permission_id, enabled)
             VALUES (:role_id, :permission_id, :enabled)'
        );
        foreach ($roleGrants as $roleKey => $grantedPermissions) {
            $selectRole->execute(['key' => $roleKey]);
            $roleId = (int) $selectRole->fetchColumn();
            foreach (array_keys($permissions) as $permissionKey) {
                $selectPermission->execute(['key' => $permissionKey]);
                $insertGrant->execute([
                    'role_id' => $roleId,
                    'permission_id' => (int) $selectPermission->fetchColumn(),
                    'enabled' => in_array($permissionKey, $grantedPermissions, true) ? 1 : 0,
                ]);
            }
        }

        $selectUser = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $insertUser = $pdo->prepare(
            'INSERT INTO users (email, name, password_hash, role_id)
             VALUES (:email, :name, :password_hash, :role_id)'
        );
        foreach ($accounts as [$email, $name, $password, $roleKey]) {
            $selectUser->execute(['email' => $email]);
            if ($selectUser->fetchColumn() !== false) {
                continue;
            }
            $selectRole->execute(['key' => $roleKey]);
            $insertUser->execute([
                'email' => $email,
                'name' => $name,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role_id' => (int) $selectRole->fetchColumn(),
            ]);
        }

        $adminId = (int) $pdo->query("SELECT id FROM users WHERE email = 'admin@propertihub.local'")->fetchColumn();
        $managerId = (int) $pdo->query("SELECT id FROM users WHERE email = 'manager@propertihub.local'")->fetchColumn();
        $staffId = (int) $pdo->query("SELECT id FROM users WHERE email = 'staff@propertihub.local'")->fetchColumn();

        $propertyCount = (int) $pdo->query('SELECT COUNT(*) FROM properties')->fetchColumn();
        if ($propertyCount === 0) {
            $insertProperty = $pdo->prepare(
                'INSERT INTO properties (title, address, city, price, type, bedrooms, bathrooms, land_area, building_area, description, status, seller_id)
                 VALUES (:title, :address, :city, :price, :type, :bedrooms, :bathrooms, :land_area, :building_area, :description, :status, :seller_id)'
            );
            $sampleProperties = [
                [
                    'title' => 'Rumah Tampan Hijau Asri',
                    'address' => 'Jl. Melati No. 12',
                    'city' => 'Jakarta Selatan',
                    'price' => 1850000000,
                    'type' => 'rumah',
                    'bedrooms' => 3,
                    'bathrooms' => 2,
                    'land_area' => 120,
                    'building_area' => 90,
                    'description' => 'Rumah dua lantai dengan taman luas, lokasi strategis dekat pusat perbelanjaan.',
                    'status' => 'available',
                    'seller_id' => $managerId,
                ],
                [
                    'title' => 'Apartemen Skyline Residence',
                    'address' => 'Jl. Sudirman Kav. 50, Unit 1505',
                    'city' => 'Jakarta Pusat',
                    'price' => 950000000,
                    'type' => 'apartemen',
                    'bedrooms' => 2,
                    'bathrooms' => 1,
                    'land_area' => 0,
                    'building_area' => 45,
                    'description' => 'Apartemen strategis di pusat kota dengan view kota dan fasilitas lengkap.',
                    'status' => 'available',
                    'seller_id' => $managerId,
                ],
                [
                    'title' => 'Villa Pantai Indah Kapuk',
                    'address' => 'Jl. Pantai Indah Barat Blok C7',
                    'city' => 'Jakarta Utara',
                    'price' => 3200000000,
                    'type' => 'villa',
                    'bedrooms' => 4,
                    'bathrooms' => 3,
                    'land_area' => 250,
                    'building_area' => 200,
                    'description' => 'Villa mewah di area pantai dengan akses langsung ke pantai.',
                    'status' => 'reserved',
                    'seller_id' => $adminId,
                ],
                [
                    'title' => 'Rumah Kotak Modern BSD',
                    'address' => 'Jl. Grand Boulevard, Cluster Modern',
                    'city' => 'Tangerang Selatan',
                    'price' => 1200000000,
                    'type' => 'rumah_kotak',
                    'bedrooms' => 3,
                    'bathrooms' => 2,
                    'land_area' => 90,
                    'building_area' => 80,
                    'description' => 'Rumah kotak modern dengan desain minimalis dan keluarga ramah.',
                    'status' => 'sold',
                    'seller_id' => $staffId,
                ],
            ];
            foreach ($sampleProperties as $prop) {
                $insertProperty->execute($prop);
            }
        }

        $transactionCount = (int) $pdo->query('SELECT COUNT(*) FROM transactions')->fetchColumn();
        if ($transactionCount === 0) {
            $insertTransaction = $pdo->prepare(
                'INSERT INTO transactions (property_id, buyer_id, seller_id, transaction_date, amount, status, notes)
                 VALUES (:property_id, :buyer_id, :seller_id, :transaction_date, :amount, :status, :notes)'
            );
            $sampleTransactions = [
                [
                    'property_id' => 4,
                    'buyer_id' => $staffId,
                    'seller_id' => $staffId,
                    'transaction_date' => date('Y-m-d', strtotime('-30 days')),
                    'amount' => 1200000000,
                    'status' => 'completed',
                    'notes' => 'Transaksi jual beli rumah kotak BSD selesai.',
                ],
                [
                    'property_id' => 1,
                    'buyer_id' => $staffId,
                    'seller_id' => $managerId,
                    'transaction_date' => date('Y-m-d', strtotime('-10 days')),
                    'amount' => 1800000000,
                    'status' => 'pending',
                    'notes' => 'Menunggu transfer dana pembeli.',
                ],
            ];
            foreach ($sampleTransactions as $tx) {
                $insertTransaction->execute($tx);
            }
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
