# Catatan Perintah PowerShell — Dealer Pro (AUTO COMPANY) v1.2.0

Referensi perintah Windows PowerShell harian untuk menjalankan, mengelola, memelihara, dan menguji aplikasi **Dealer Pro (AUTO COMPANY)** di workspace `d:\xyz-motorsv2`.

> **Aturan Dasar PowerShell 5.1:**
> - Buka PowerShell di root proyek (`Set-Location d:\xyz-motorsv2`).
> - PowerShell 5.1 tidak mendukung operator `&&`; gunakan titik koma (`;`) atau `; if ($LASTEXITCODE -eq 0) { ... }` bila ingin eksekusi berhenti saat terjadi error.
> - Gunakan kutip ganda bila jalur atau argumen mengandung spasi.

---

## 1. Prasyarat & Pemeriksaan Lingkungan

```powershell
# Masuk ke folder proyek
Set-Location d:\xyz-motorsv2

# Cek versi PHP, Composer, Node.js, dan npm
php -v
composer --version
node -v
npm -v

# Cek ekstensi PHP yang dibutuhkan Laravel, SQLite testing, MySQL, DomPDF, dan ImageOptimizer
php -m | Select-String -Pattern "pdo_sqlite|pdo_mysql|gd|fileinfo|mbstring|openssl|xml|zip"

# Izinkan eksekusi skrip npm/npx jika PowerShell memblokir policy lokal (jalankan sekali)
Set-ExecutionPolicy -Scope CurrentUser -ExecutionPolicy RemoteSigned
```

---

## 2. Pengaturan Awal (Setup Pertama Kali / Clone Baru)

```powershell
# 1. Pasang dependensi PHP dan JavaScript
composer install
npm install

# 2. Buat file konfigurasi .env dan App Key
Copy-Item .env.example .env
php artisan key:generate

# 3. Buat symlink storage publik (public/storage -> storage/app/public)
php artisan storage:link

# 4. Build aset CSS/JS produksi (Vite, Tailwind, Alpine.js, Showroom, Apache ECharts)
npm run build
```

---

## 3. Menjalankan Server Website & Aset Frontend

```powershell
# Mode standar: hanya server HTTP Laravel di http://127.0.0.1:8000
php artisan serve --host=127.0.0.1 --port=8000

# Mode pengembangan lengkap: HTTP server + queue listener + Pail logs + Vite HMR sekaligus
composer run dev

# Jalankan Vite dev server saja (hot-reload Tailwind CSS & JS saat mengedit frontend)
npm run dev

# Compile ulang aset produksi untuk /public/build sebelum demo atau deploy
npm run build
```

> **URL Penting Lokal:**
> - Beranda Publik & Showroom: `http://127.0.0.1:8000`
> - Portal Login Staf (Owner, Super Admin, Sales, Mekanik): `http://127.0.0.1:8000/logind`

---

## 4. Database, Migrasi, Seeder & Backup (`xyz_motors` / SQLite)

### Migrasi & Data Demo

```powershell
# Cek status seluruh migrasi database aktif (.env)
php artisan migrate:status

# Jalankan migrasi tabel baru tanpa menghapus data lama
php artisan migrate

# Isi data demo (Settings, 4 peran user, 5 mobil termasuk Porsche 911 Turbo S 992, 15 spare parts, promo, contoh tiket)
php artisan db:seed --class=DemoSeeder

# RESET TOTAL: Hapus seluruh tabel lalu isi ulang data demo bersih (HATI-HATI: menghapus data transaksi di DB aktif)
php artisan migrate:fresh --seeder=DemoSeeder --force
```

> **Catatan Keamanan Data:** Jangan menjalankan `php artisan migrate:fresh` ketika `.env` mengarah ke database MySQL demo (`xyz_motors`) yang berisi data klien atau sesi demo yang ingin dipertahankan.

### Backup Database MySQL (`xyz_motors` via XAMPP)

```powershell
# Buat folder backup sementara di luar atau dalam backup aman, lalu ekspor SQL
$stamp = Get-Date -Format "yyyyMMdd_HHmmss"
& "C:\xampp\mysql\bin\mysqldump.exe" -h 127.0.0.1 -P 3306 -u root xyz_motors > "storage\app\backup_xyz_motors_$stamp.sql"
```

---

## 5. Pengujian Otomatis (Pest, Quality Gate & Cypress E2E)

Seluruh pengujian otomatis berikut **tidak menyentuh database MySQL demo (`xyz_motors`)**:
- **Pest** menggunakan SQLite `:memory:` (`phpunit.xml`).
- **Cypress** (`npm run qa:cypress*`) menggunakan file SQLite sementara `storage\app\qa_e2e_test.sqlite` yang otomatis dihapus setelah selesai.

### A. Quality Gate & Analisis Kode

```powershell
# 1. Build aset frontend
npm run build

# 2. Audit gaya kode PSR-12 tanpa mengubah file
.\vendor\bin\pint --test

# 3. Perbaiki format kode otomatis sesuai aturan Laravel Pint
.\vendor\bin\pint

# 4. Analisis statis tipe data Larastan Level 6 (folder app/)
.\vendor\bin\phpstan analyse --memory-limit=1G --no-progress
```

### B. Automated Test Suite (Pest PHP)

```powershell
# Jalankan seluruh test Unit & Feature proyek
php artisan test --compact

# Jalankan per kategori QA & Audit v1.2.0
php artisan test tests/Unit/QaWhiteBoxTest.php --compact
php artisan test tests/Feature/QaGreyBoxTest.php --compact
php artisan test tests/Feature/ClientDemoAuditRegressionTest.php --compact

# Jalankan kombinasi White-Box & Grey-Box sekaligus
php artisan test tests/Unit/QaWhiteBoxTest.php tests/Feature/QaGreyBoxTest.php --compact

# Jalankan satu test case spesifik berdasarkan ID / nama test
php artisan test --filter="TC-WB-BC-04"
php artisan test --filter="TC-GB-MX-04"
php artisan test --filter="TC-GB-DB-04"
```

### C. Black-Box E2E Browser (Cypress)

```powershell
# 1. Mode Headless penuh (menyimpan 7 screenshot 1366x900 ke docs\qa\screenshots\ & blackbox_results.json)
npm run qa:cypress

# 2. Mode GUI Interaktif (membuka Cypress Test Runner dengan server SQLite terisolasi — aman untuk live testing)
npm run qa:cypress:open

# 3. Mode Rekam Video .mp4 (menyimpan rekaman ke cypress\videos\qa_blackbox.cy.js.mp4)
npm run qa:cypress:video

# 4. Cek daftar browser yang terdeteksi Cypress di Windows
npx cypress info
```

> **Penting:** Untuk live testing di jendela Cypress GUI, selalu gunakan `npm run qa:cypress:open`, bukan `npx cypress open` biasa. Perintah `npm run qa:cypress:open` menyiapkan port dan SQLite bersih secara otomatis agar tidak bentrok dengan data lama di MySQL maupun gagal karena port `8000` belum aktif.

### D. Rangkaian Verifikasi Lengkap Satu Baris (Pra-Demo / Pra-Push)

```powershell
npm run build; if ($LASTEXITCODE -eq 0) { .\vendor\bin\pint --test }; if ($LASTEXITCODE -eq 0) { .\vendor\bin\phpstan analyse --memory-limit=1G --no-progress }; if ($LASTEXITCODE -eq 0) { php artisan test --compact }; if ($LASTEXITCODE -eq 0) { npm run qa:cypress }
```

---

## 6. Perintah Scheduler, Queue & Optimasi Media Aplikasi

Daftar perintah Artisan khusus milik **Dealer Pro** (`app/Console/Commands/` dan `routes/console.php`):

```powershell
# Mengonversi gambar PNG/JPG di storage\app\public ke format WebP teroptimasi
php artisan media:optimize

# Memicu pengiriman log/pengingat servis jadwal besok (jadwal produksi: 08:00 WIB)
php artisan services:remind-upcoming

# Memicu pengiriman pengingat test drive jadwal besok (jadwal produksi: 08:30 WIB)
php artisan test-drives:remind-upcoming

# Menonaktifkan promo yang melewati tanggal berakhir ends_at (jadwal produksi: setiap jam)
php artisan promos:deactivate-expired

# Melihat jadwal cron Laravel & memicu seluruh tugas yang jatuh tempo sekarang
php artisan schedule:list
php artisan schedule:run

# Menjalankan worker antrean notifikasi/email (mode produksi atau lokal)
php artisan queue:listen --tries=1
php artisan queue:work --stop-when-empty
```

---

## 7. Cache, Rute, Log & Pemecahan Masalah

```powershell
# Bersihkan semua cache Laravel (config, route, view, event, cache aplikasi)
php artisan optimize:clear

# Tampilkan daftar seluruh rute aplikasi beserta middleware-nya
php artisan route:list

# Buka shell interaktif Laravel untuk mengecek model/data secara cepat
php artisan tinker

# Pantau 50 baris terakhir log aplikasi Laravel
Get-Content storage\logs\laravel.log -Tail 50

# Pantau log Laravel secara live (real-time streaming di PowerShell)
Get-Content storage\logs\laravel.log -Wait -Tail 30

# Atau gunakan Laravel Pail untuk log real-time terformat
php artisan pail --timeout=0

# Cek apakah port 8000 (Laravel) atau 3306 (MySQL) sedang dipakai proses tertentu
netstat -ano | Select-String ":8000 |:3306 "

# Paksa hentikan proses PHP jika ada server lokal yang nyangkut
Get-Process php -ErrorAction SilentlyContinue | Stop-Process -Force
```

---

## 8. Git & Graphify (Graf Pengetahuan Kode)

```powershell
# Cek status file yang berubah di working tree
git status --short

# Cek ringkasan perubahan sebelum commit
git diff --stat

# Perbarui graf pengetahuan kode lokal di graphify-out\ setelah perubahan kode besar
graphify update .
```
