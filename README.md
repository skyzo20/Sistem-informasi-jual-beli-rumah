# RuangKerja — Manajemen Proyek

Aplikasi full-stack berbahasa Indonesia untuk mengelola proyek, tugas, anggota tim, dan izin berbasis role. Backend menggunakan PHP 8.1+ dengan PDO SQLite; frontend memakai HTML, CSS, dan JavaScript tanpa proses build atau paket runtime tambahan.

## Menjalankan aplikasi

Persyaratan: PHP 8.1+ dengan ekstensi `PDO` dan `pdo_sqlite`, Composer 2, serta Python 3 untuk menghasilkan dokumentasi Word.

```powershell
composer setup
composer serve
```

Buka [http://127.0.0.1:8000](http://127.0.0.1:8000). `composer setup` menerapkan migrasi dan menambahkan akun serta data demo; aman dijalankan kembali tanpa menimpa izin yang sudah diubah atau akun yang sudah ada. Basis data lokal tersimpan di `database/app.sqlite`. Untuk menggunakan lokasi lain, atur variabel lingkungan `APP_DB_PATH` sebelum menjalankan `composer setup` dan server.

## Akun demo

| Email | Kata sandi | Role | Akses utama |
|---|---|---|---|
| `admin@projecthub.local` | `Admin123!` | Administrator | Semua fitur, pengelolaan izin role, dan penetapan role akun |
| `manager@projecthub.local` | `Manager123!` | Manajer | CRUD proyek, tugas, dan anggota tim; tanpa pengelolaan akses secara default |
| `staff@projecthub.local` | `Staff123!` | Staf | Melihat proyek/tugas/anggota; membuat dan memperbarui tugas |

Akun ini hanya untuk demonstrasi. Ganti kata sandi dan konfigurasi sesi HTTPS sebelum penggunaan produksi.

## Fitur

- **Proyek:** CRUD, status, prioritas, rentang tanggal, pencarian, filter status, dan pagination.
- **Tugas:** CRUD dengan relasi ke proyek dan anggota tim, status, prioritas, tenggat, pencarian, filter, dan pagination.
- **Anggota tim:** CRUD profil, validasi email unik, status, pencarian, filter, dan pagination.
- **Akses & role:** Administrator dapat mengganti izin role Manajer/Staf dan menetapkan role akun. Role Administrator dilindungi sebagai role inti: izinnya selalu penuh, tidak dapat diubah, dan tidak dapat ditetapkan/dicabut lewat antarmuka. Tindakan lintas fitur diperiksa lagi oleh backend.
- **Autentikasi:** sesi PHP `HttpOnly`, regenerasi ID saat masuk, hash kata sandi `password_hash`, serta token CSRF untuk permintaan yang mengubah data.

## Database dan migrasi

Migrasi SQL berada di `database/migrations/`; versi migrasi yang telah diterapkan tercatat di `schema_migrations`. Jalankan `composer setup` untuk migrasi dan seeding.

| Tabel | Kolom pokok | Hubungan |
|---|---|---|
| `roles` | `id`, `role_key`, `name`, `is_core` | Satu role memiliki banyak akun dan izin. |
| `permissions` | `id`, `permission_key`, `description` | Katalog izin seperti `projects.view` dan `tasks.update`. |
| `role_permissions` | `role_id`, `permission_id`, `enabled` | Tabel penghubung; kunci gabungan mencegah duplikasi. Menyimpan izin nonaktif agar konfigurasi seeding tetap idempoten. |
| `users` | `email`, `name`, `password_hash`, `role_id`, `is_active`, timestamp | Setiap akun memiliki satu role. |
| `projects` | judul, deskripsi, status, prioritas, jadwal, `owner_id`, timestamp | Pemilik mengacu ke `users`; pemilik menjadi `NULL` saat akun terkait dihapus. |
| `tasks` | judul, status, prioritas, tenggat, `project_id`, `assignee_id`, timestamp | Proyek wajib; penghapusan proyek yang masih memiliki tugas diblokir. Penanggung jawab menjadi `NULL` saat anggota dihapus. |
| `team_members` | nama, email, jabatan, departemen, status, timestamp | Email unik; dapat menjadi penanggung jawab beberapa tugas. |

Seed permission bawaan: `admin` memiliki semua izin; `manager` memiliki CRUD tiga entitas tetapi tidak `manage_access`; `staff` dapat melihat proyek, tugas, dan anggota, serta membuat/memperbarui tugas. Perubahan izin tersimpan di SQLite dan tidak ditimpa oleh seeding berikutnya.

## Struktur proyek

```text
config.php                  Konfigurasi aplikasi dan lokasi database
router.php                  Router untuk PHP built-in server
database/migrations/        Skema SQL berversi
src/                        Koneksi database, autentikasi, validasi, dan API
public/index.html           Kerangka UI
public/assets/              Frontend responsif (CSS dan JavaScript)
scripts/setup.php           Migrasi dan seeding demo
scripts/generate_documentation.py  Generator dokumen Word berbahasa Indonesia
tests/smoke.php             Uji integrasi API dan RBAC
docs/dokumentasi-aplikasi.docx    Dokumentasi aplikasi
```

## API dan keamanan

Endpoint API berada di `/api/`: sesi/masuk/keluar, dashboard, dan CRUD `/api/projects`, `/api/tasks`, serta `/api/team-members`. Endpoint admin `/api/admin/roles` dan `/api/admin/users` dilindungi izin `manage_access`. Endpoint CRUD menerapkan izin `*.view`, `*.create`, `*.update`, dan `*.delete` di server; UI juga menyembunyikan navigasi/tindakan yang tidak tersedia. Permintaan perubahan data harus mengirim `X-CSRF-Token`.

Validasi memeriksa teks wajib dan batas panjang, format email/tanggal, enum status/prioritas, ID relasi, serta rentang tanggal proyek. Konflik relasi atau email menghasilkan respons `409`; izin ditolak dengan `403`; data yang tidak valid dengan `422`. Daftar API menerima `search`, `status`, `page`, dan `per_page` (maksimum 100).

## Uji dan dokumentasi

```powershell
composer test
composer docs
```

Pengujian menggunakan database SQLite sementara dan memverifikasi CRUD ketiga entitas, validasi, pencarian, relasi, serta pembatasan akses. Generator dokumentasi membutuhkan `python-docx`; bila belum tersedia: `python -m pip install -r requirements-docs.txt`.

## Hosting

Dokumen Word menyediakan tempat untuk URL/subdomain produksi dan langkah deployment. Untuk hosting, gunakan PHP 8.1+ dan SQLite/PDO SQLite, layani folder `public/` sebagai document root, atur `APP_DB_PATH` ke direktori yang dapat ditulis PHP namun tidak dapat diakses melalui web, jalankan `composer setup`, aktifkan HTTPS, ubah kata sandi demo, dan siapkan backup basis data. Sesuaikan rewrite server web agar permintaan non-berkas diteruskan ke `router.php`/front controller.
