from datetime import datetime
from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.shared import Inches, Pt, RGBColor


ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "docs" / "dokumentasi-aplikasi.docx"
PURPLE = "6254D9"
INK = "263047"
MUTED = "687286"


def shade(cell, fill):
    properties = cell._tc.get_or_add_tcPr()
    shading = properties.find(
        "{http://schemas.openxmlformats.org/wordprocessingml/2006/main}shd"
    )
    if shading is None:
        from docx.oxml import OxmlElement

        shading = OxmlElement("w:shd")
        properties.append(shading)
    shading.set("{http://schemas.openxmlformats.org/wordprocessingml/2006/main}fill", fill)


def set_cell_text(cell, text, bold=False, color=INK, size=9):
    cell.text = ""
    paragraph = cell.paragraphs[0]
    paragraph.paragraph_format.space_after = Pt(2)
    run = paragraph.add_run(str(text))
    run.bold = bold
    run.font.name = "Aptos"
    run.font.size = Pt(size)
    run.font.color.rgb = RGBColor.from_string(color)
    cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER


def add_table(document, headers, rows, widths=None):
    table = document.add_table(rows=1, cols=len(headers))
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.style = "Light Shading Accent 1"
    for index, header in enumerate(headers):
        shade(table.rows[0].cells[index], PURPLE)
        set_cell_text(table.rows[0].cells[index], header, True, "FFFFFF", 9)
    for row in rows:
        cells = table.add_row().cells
        for index, value in enumerate(row):
            set_cell_text(cells[index], value, False, INK, 8)
    if widths:
        for row in table.rows:
            for index, width in enumerate(widths):
                row.cells[index].width = Inches(width)
    document.add_paragraph().paragraph_format.space_after = Pt(1)
    return table


def add_bullet(document, text, level=0):
    paragraph = document.add_paragraph(style="List Bullet" if level == 0 else "List Bullet 2")
    paragraph.paragraph_format.space_after = Pt(3)
    paragraph.add_run(text)
    return paragraph


def add_placeholder(document, title, description):
    table = document.add_table(rows=1, cols=1)
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    cell = table.cell(0, 0)
    shade(cell, "F5F4FF")
    cell.text = ""
    paragraph = cell.paragraphs[0]
    paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
    paragraph.paragraph_format.space_before = Pt(22)
    paragraph.paragraph_format.space_after = Pt(6)
    run = paragraph.add_run(f"[TEMPATKAN SCREENSHOT: {title.upper()}]")
    run.bold = True
    run.font.size = Pt(11)
    run.font.color.rgb = RGBColor.from_string(PURPLE)
    caption = cell.add_paragraph()
    caption.alignment = WD_ALIGN_PARAGRAPH.CENTER
    caption.paragraph_format.space_after = Pt(22)
    text = caption.add_run(description)
    text.font.size = Pt(9)
    text.font.color.rgb = RGBColor.from_string(MUTED)
    document.add_paragraph().paragraph_format.space_after = Pt(1)


def build_document():
    OUTPUT.parent.mkdir(parents=True, exist_ok=True)
    document = Document()
    section = document.sections[0]
    section.top_margin = Inches(0.7)
    section.bottom_margin = Inches(0.7)
    section.left_margin = Inches(0.8)
    section.right_margin = Inches(0.8)

    normal = document.styles["Normal"]
    normal.font.name = "Aptos"
    normal.font.size = Pt(9.5)
    normal.font.color.rgb = RGBColor.from_string(INK)
    normal.paragraph_format.space_after = Pt(6)
    for style_name, size in [("Heading 1", 19), ("Heading 2", 13), ("Heading 3", 10)]:
        style = document.styles[style_name]
        style.font.name = "Aptos Display"
        style.font.size = Pt(size)
        style.font.bold = True
        style.font.color.rgb = RGBColor.from_string(PURPLE if style_name == "Heading 1" else INK)

    header = section.header.paragraphs[0]
    header.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    header_run = header.add_run("RUANGKERJA  /  DOKUMENTASI APLIKASI")
    header_run.font.size = Pt(8)
    header_run.font.color.rgb = RGBColor.from_string(MUTED)
    footer = section.footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    footer_run = footer.add_run("RuangKerja · Panduan aplikasi · 2026")
    footer_run.font.size = Pt(8)
    footer_run.font.color.rgb = RGBColor.from_string(MUTED)

    title = document.add_paragraph()
    title.paragraph_format.space_before = Pt(50)
    title.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = title.add_run("RUANGKERJA")
    run.bold = True
    run.font.name = "Aptos Display"
    run.font.size = Pt(16)
    run.font.color.rgb = RGBColor.from_string(PURPLE)
    heading = document.add_paragraph()
    heading.alignment = WD_ALIGN_PARAGRAPH.CENTER
    heading.paragraph_format.space_before = Pt(16)
    run = heading.add_run("Dokumentasi Aplikasi\nManajemen Proyek")
    run.bold = True
    run.font.name = "Aptos Display"
    run.font.size = Pt(29)
    run.font.color.rgb = RGBColor.from_string(INK)
    subtitle = document.add_paragraph()
    subtitle.alignment = WD_ALIGN_PARAGRAPH.CENTER
    subtitle.paragraph_format.space_before = Pt(12)
    subtitle.add_run("Panduan fitur, struktur database, role, dan deployment")
    meta = document.add_paragraph()
    meta.alignment = WD_ALIGN_PARAGRAPH.CENTER
    meta.paragraph_format.space_before = Pt(46)
    meta.add_run(f"Versi dokumentasi: {datetime.now().strftime('%d %B %Y')}\n")
    meta.add_run("Bahasa: Indonesia\n")
    meta.add_run("Status hosting: belum dipublikasikan")
    document.add_page_break()

    document.add_heading("1. Deskripsi Aplikasi dan Fitur", level=1)
    document.add_paragraph(
        "RuangKerja adalah aplikasi web full-stack untuk mengatur proyek, memecah pekerjaan menjadi tugas, "
        "dan memelihara daftar anggota tim. Aplikasi menyediakan autentikasi sesi, pembatasan akses berbasis "
        "role, pencarian dan filter, pagination, validasi input, serta umpan balik keberhasilan/kegagalan."
    )
    document.add_heading("Arsitektur dan teknologi", level=2)
    add_bullet(document, "Backend: PHP 8.1+ tanpa framework, API JSON di /api, PDO SQLite, dan session PHP.")
    add_bullet(document, "Frontend: HTML, CSS responsif, dan JavaScript native; tidak membutuhkan kompilasi aset.")
    add_bullet(document, "Keamanan: password_hash/password_verify, regenerasi ID sesi, cookie HttpOnly/SameSite, token CSRF, prepared statement, dan pemeriksaan izin server.")
    add_bullet(document, "Database: SQLite, migrasi SQL berversi di database/migrations, dan seeder demo idempoten.")

    document.add_heading("Fitur CRUD", level=2)
    add_table(document, ["Fitur", "Kemampuan dan validasi"], [
        ("Proyek", "Tambah, lihat, ubah, dan hapus; status, prioritas, tanggal mulai/selesai, validasi rentang tanggal, pencarian, filter, dan pagination."),
        ("Tugas", "Tambah, lihat, ubah, dan hapus; relasi wajib ke proyek, relasi opsional ke anggota, status, prioritas, tenggat, pencarian, filter, dan pagination."),
        ("Anggota tim", "Tambah, lihat, ubah, dan hapus; validasi format dan keunikan email, jabatan, departemen, status, pencarian, filter, dan pagination."),
    ], [1.35, 5.7])
    document.add_paragraph(
        "Penghapusan proyek yang masih memiliki tugas ditolak agar relasi tetap utuh. Jika anggota tim yang ditugaskan dihapus, "
        "assignee tugas menjadi NULL. Kesalahan validasi, duplikasi, relasi, sesi, dan izin ditampilkan dengan pesan yang jelas."
    )

    document.add_heading("Autentikasi, role, dan RBAC", level=2)
    document.add_paragraph(
        "Setiap endpoint CRUD memeriksa izin pada backend; frontend juga menyembunyikan menu dan tindakan yang tidak tersedia. "
        "Perubahan data harus membawa token CSRF dari endpoint sesi. Panel Akses & role hanya tampil bagi akun dengan izin manage_access."
    )
    add_table(document, ["Role", "Izin bawaan"], [
        ("Administrator", "Seluruh izin. Role inti selalu memiliki akses penuh dan tidak bisa diedit atau diturunkan melalui UI/API."),
        ("Manajer", "CRUD proyek, tugas, dan anggota tim; tidak dapat mengelola akses secara bawaan."),
        ("Staf", "Melihat proyek/tugas/anggota; membuat dan memperbarui tugas."),
    ], [1.35, 5.7])
    document.add_paragraph(
        "Administrator dapat mengaktifkan/nonaktifkan izin untuk Manajer/Staf dan menetapkan akun ke salah satu role tersebut. "
        "Izin disimpan sebagai pasangan role_permissions berstatus aktif/nonaktif sehingga seed berikutnya tidak mengembalikan "
        "perubahan yang telah dibuat."
    )

    document.add_heading("2. Struktur Database", level=1)
    document.add_paragraph("Basis data utama berada di database/app.sqlite (dapat diubah melalui APP_DB_PATH). Semua relasi foreign key aktif.")
    add_table(document, ["Tabel", "Kolom penting", "Hubungan / aturan"], [
        ("schema_migrations", "version (PK), applied_at", "Melacak berkas migrasi yang telah diterapkan."),
        ("roles", "id (PK), role_key (unik), name, is_core", "Role inti: admin, manager, staff."),
        ("permissions", "id (PK), permission_key (unik), description", "Katalog izin per operasi CRUD dan manage_access."),
        ("role_permissions", "role_id (PK/FK), permission_id (PK/FK), enabled", "Relasi banyak-ke-banyak role dan izin; enabled dibatasi 0/1."),
        ("users", "id (PK), email (unik), name, password_hash, role_id (FK), is_active, timestamps", "Satu akun memiliki satu role; role tidak boleh dihapus selama digunakan."),
        ("projects", "id (PK), title, description, status, priority, start_date, end_date, owner_id (FK), timestamps", "Pemilik mengacu ke users; tanggal selesai tidak boleh mendahului tanggal mulai."),
        ("tasks", "id (PK), title, description, status, priority, due_date, project_id (FK), assignee_id (FK), timestamps", "Proyek wajib dan penghapusannya dibatasi saat masih memiliki tugas; assignee menjadi NULL saat anggota dihapus."),
        ("team_members", "id (PK), name, email (unik), job_title, department, status, timestamps", "Anggota dapat menjadi assignee pada banyak tugas."),
    ], [1.35, 2.8, 2.9])
    document.add_heading("Ringkasan ERD", level=2)
    erd = document.add_paragraph()
    erd.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = erd.add_run(
        "roles 1 ──< users\n"
        "roles >──< permissions (melalui role_permissions)\n"
        "users 1 ──< projects (owner)\n"
        "projects 1 ──< tasks >── 0..1 team_members (assignee)"
    )
    run.font.name = "Consolas"
    run.font.size = Pt(9)
    run.font.color.rgb = RGBColor.from_string(PURPLE)
    document.add_heading("Aturan status dan prioritas", level=2)
    add_table(document, ["Entitas", "Status", "Prioritas"], [
        ("Proyek", "planned, active, completed, on_hold", "low, medium, high"),
        ("Tugas", "todo, in_progress, blocked, done", "low, medium, high"),
        ("Anggota tim", "active, on_leave, inactive", "Tidak berlaku"),
    ], [1.35, 3.1, 2.6])
    document.add_paragraph(
        "Indeks tersedia untuk status proyek/anggota, status tugas, dan foreign key tugas. Migrasi pertama: "
        "database/migrations/001_initial_schema.sql. Jalankan composer setup untuk migrasi dan seed."
    )

    document.add_heading("3. Akun Demo", level=1)
    add_table(document, ["Nama", "Email", "Kata sandi", "Role dan kapabilitas"], [
        ("Ayu Pratama", "admin@projecthub.local", "Admin123!", "Administrator — seluruh CRUD, pengaturan izin, dan penetapan role."),
        ("Bima Santoso", "manager@projecthub.local", "Manager123!", "Manajer — CRUD proyek, tugas, dan anggota tim."),
        ("Citra Lestari", "staff@projecthub.local", "Staff123!", "Staf — lihat semua entitas serta membuat/memperbarui tugas."),
    ], [1.15, 1.8, 1.0, 3.1])
    document.add_paragraph(
        "Akun demo dibuat oleh scripts/setup.php dan hanya ditambahkan jika email belum terdaftar. "
        "Kata sandi di atas adalah kredensial demonstrasi; ganti sebelum aplikasi dibuka untuk publik."
    )

    document.add_heading("4. Informasi Hosting Web", level=1)
    add_table(document, ["Informasi deployment", "Nilai / tindakan"], [
        ("URL aplikasi / subdomain", "[ISI SETELAH HOSTING, contoh: https://projecthub.domain-anda.id]"),
        ("Penyedia hosting / server", "[ISI NAMA PENYEDIA DAN LOKASI SERVER]"),
        ("Document root", "Arahkan ke folder public/, bukan root proyek."),
        ("Versi runtime", "PHP 8.1 atau lebih baru; aktifkan PDO dan pdo_sqlite."),
        ("Lokasi database produksi", "[ISI PATH DI LUAR DOCUMENT ROOT; atur melalui APP_DB_PATH]"),
        ("Tanggal deployment", "[ISI TANGGAL DAN PENANGGUNG JAWAB]"),
    ], [2.0, 5.0])
    document.add_heading("Langkah deployment", level=2)
    for step in [
        "Siapkan hosting dengan PHP 8.1+, ekstensi PDO SQLite, HTTPS, dan folder database yang dapat ditulis oleh proses PHP.",
        "Unggah kode aplikasi; arahkan document root web server hanya ke folder public/ dan atur rewrite untuk meneruskan permintaan aplikasi ke router/front controller.",
        "Atur APP_DB_PATH ke lokasi SQLite yang tidak dapat diunduh melalui web.",
        "Jalankan composer setup satu kali untuk menerapkan migrasi dan membuat akun awal.",
        "Verifikasi halaman login, operasi API, izin tiap role, serta pencadangan/pemulihan file SQLite.",
        "Ganti semua kata sandi demo, terapkan HTTPS, matikan debug, batasi akses file konfigurasi/database, dan jadwalkan backup.",
        "Isi URL/subdomain, penyedia hosting, tanggal deployment, dan penanggung jawab pada tabel di atas.",
    ]:
        add_bullet(document, step)
    document.add_paragraph(
        "Status saat dokumen dibuat: aplikasi disiapkan untuk dijalankan lokal; URL hosting dan subdomain produksi belum tersedia. "
        "Jangan mencantumkan kredensial produksi di dokumen publik."
    )

    document.add_heading("5. Screenshot", level=1)
    document.add_paragraph(
        "Area di bawah ini merupakan placeholder untuk screenshot dari aplikasi yang sudah dijalankan. "
        "Ambil gambar menggunakan browser setelah data dan akun demo siap; ganti placeholder dengan gambar melalui "
        "Insert → Pictures di Microsoft Word/LibreOffice, atau perbarui generator scripts/generate_documentation.py "
        "agar menyisipkan gambar dari folder docs/screenshots/."
    )
    add_placeholder(document, "Halaman login", "Tampilkan layar masuk dan pilihan akun demo. Hindari menampilkan data rahasia.")
    add_placeholder(document, "Dashboard", "Tampilkan ringkasan proyek, tugas terbaru, dan navigasi aplikasi.")
    add_placeholder(document, "CRUD proyek / tugas", "Tampilkan daftar, pencarian, filter, atau dialog tambah/ubah data.")
    add_placeholder(document, "Anggota tim dan RBAC", "Tampilkan daftar anggota dan panel Akses & role untuk akun administrator.")
    document.add_heading("Cara mengambil dan menyisipkan screenshot", level=2)
    for step in [
        "Jalankan composer setup dan composer serve, lalu buka http://127.0.0.1:8000.",
        "Masuk dengan role yang sesuai; pilih data contoh yang aman untuk laporan akademik.",
        "Pada Windows gunakan Win+Shift+S untuk menangkap area aplikasi; simpan gambar PNG/JPG, misalnya di docs/screenshots/.",
        "Di Word/LibreOffice pilih placeholder yang sesuai, hapus teks placeholder, lalu gunakan Insert → Pictures untuk menyisipkan gambar.",
        "Tambahkan caption singkat di bawah setiap gambar, simpan dokumen, dan periksa kembali keterbacaan halaman.",
    ]:
        add_bullet(document, step)

    document.save(OUTPUT)
    print(OUTPUT)


if __name__ == "__main__":
    build_document()
