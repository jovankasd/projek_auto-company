# Panduan Perintah Testing PowerShell — Dealer Pro (AUTO COMPANY) v1.2.0

Panduan ini berisi daftar perintah siap salin untuk menjalankan seluruh pemeriksaan kualitas kode, automated test **Pest PHP**, pengujian browser **Cypress E2E**, dan pengelolaan server demo lokal pada lingkungan **Windows PowerShell** (`d:\xyz-motorsv2`).

Seluruh pengujian otomatis terisolasi dari database MySQL demo (`xyz_motors`) sehingga aman dijalankan kapan saja sebelum demonstrasi klien maupun sebelum push ke repositori.

---

## 1. Prasyarat Environment Windows PowerShell

Buka PowerShell di root proyek (`d:\xyz-motorsv2`) dan periksa perkakas serta ekstensi PHP yang dibutuhkan:

```powershell
# Cek versi runtime PHP, Composer, Node.js, dan npm
php -v
composer --version
node -v
npm -v

# Cek ekstensi PHP wajib untuk SQLite testing, MySQL demo, DomPDF, dan ImageOptimizer
php -m | Select-String -Pattern "pdo_sqlite|pdo_mysql|gd|fileinfo|mbstring|openssl|xml|zip"
```

Apabila Windows PowerShell memblokir eksekusi skrip `npm` atau `npx` dengan pesan `running scripts is disabled on this system`, jalankan perintah berikut satu kali untuk akun pengguna saat ini:

```powershell
Set-ExecutionPolicy -Scope CurrentUser -ExecutionPolicy RemoteSigned
```

---

## 2. Quality Gate & Static Analysis

Jalankan pemeriksaan aset frontend, kepatuhan gaya kode PSR-12 (**Laravel Pint**), dan analisis statis tipe data (**PHPStan / Larastan Level 6**):

```powershell
# 1. Build aset produksi Vite (Tailwind CSS, Alpine.js, Showroom, & Apache ECharts)
npm run build

# 2. Periksa format kode tanpa mengubah berkas (mode audit)
.\vendor\bin\pint --test

# 3. Perbaiki format kode otomatis bila Pint melaporkan pelanggaran
.\vendor\bin\pint

# 4. Jalankan analisis statis Larastan Level 6 pada seluruh berkas app/
.\vendor\bin\phpstan analyse --memory-limit=1G --no-progress
```

---

## 3. Automated Test Pest (SQLite `:memory:` — Aman untuk MySQL Demo)

Berdasarkan konfigurasi `phpunit.xml`, perintah `php artisan test` otomatis menimpa variabel lingkungan menjadi `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:`. Database MySQL demo lokal (`xyz_motors`) tidak tersentuh sama sekali.

### Menjalankan Seluruh Suite

```powershell
php artisan test --compact
```

### Menjalankan per Kategori QA & Audit Regresi

```powershell
# 1. QA White-Box (Basis Path / CFG & Branch Coverage — 7 skenario)
php artisan test tests/Unit/QaWhiteBoxTest.php --compact

# 2. QA Grey-Box (Matrix RBAC 4 Peran & DB/API Integrity — 8 skenario)
php artisan test tests/Feature/QaGreyBoxTest.php --compact

# 3. Regresi Audit Kesiapan Demo & Hardening Keamanan v1.2.0 (16 skenario)
php artisan test tests/Feature/ClientDemoAuditRegressionTest.php --compact
```

### Menjalankan Skenario atau Berkas Tertentu (`--filter`)

```powershell
# Contoh filter berdasarkan ID test case QA
php artisan test --filter="TC-WB-BC-04"
php artisan test --filter="TC-GB-MX-04"
php artisan test --filter="TC-GB-DB-04"

# Contoh menjalankan beberapa file test sekaligus
php artisan test tests/Unit/QaWhiteBoxTest.php tests/Feature/QaGreyBoxTest.php --compact
```

---

## 4. Black-Box E2E Cypress (SQLite Terisolasi `qa_e2e_test.sqlite`)

Pengujian Black-Box E2E dijalankan melalui skrip orkestrator `scripts/run-cypress-qa.mjs`:

1. Membuat berkas SQLite sementara `storage/app/qa_e2e_test.sqlite`.
2. Memilih port lokal bebas secara dinamis di `127.0.0.1` agar tidak bentrok dengan server demo yang mungkin sedang berjalan.
3. Menjalankan `php artisan migrate:fresh --seed --force` dan `DemoSeeder` pada SQLite sementara tersebut (MySQL `xyz_motors` tetap utuh).
4. Menjalankan Cypress headless (`1366x900`) atas `cypress/e2e/qa_blackbox.cy.js`, mencatat hasil ke `docs/qa/screenshots/blackbox_results.json`, dan menyimpan tangkapan layar ke `docs/qa/screenshots/*.png`.
5. Menghentikan proses server sementara dan menghapus `storage/app/qa_e2e_test.sqlite` pada blok `finally`.

### Mode Headless Penuh (Rekomendasi CI & Verifikasi Akhir)

```powershell
npm run qa:cypress
```

### Mode GUI Interaktif (`cypress open`) dengan SQLite Terisolasi (Rekomendasi Live Testing)

Perintah berikut otomatis menyiapkan SQLite sementara + `DemoSeeder`, menyalakan server Laravel sementara di port bebas, lalu membuka **Cypress Test Runner** interaktif tanpa menyentuh MySQL demo `xyz_motors`:

```powershell
npm run qa:cypress:open
```

Pilih **Electron** (atau Chrome/Edge), klik **`qa_blackbox.cy.js`**, lalu tutup jendela Cypress setelah selesai agar server sementara dan berkas SQLite uji otomatis dibersihkan.

### Mode Rekam Video `.mp4` Terisolasi

```powershell
npm run qa:cypress:video
```

Hasil rekaman video tersimpan di `cypress/videos/qa_blackbox.cy.js.mp4`.

> **Catatan:** Jangan menjalankan `npx cypress open` langsung apabila port `8000` belum aktif atau masih terhubung ke database MySQL demo yang belum diseed ulang sesuai v1.2.0 (`TC-BB-EP-01` menolak sisa data unit lama seperti `BMW M4`). Selalu gunakan `npm run qa:cypress:open` agar pengujian live berjalan terhadap `DemoSeeder` terisolasi.

---

## 5. Pengelolaan & Reset Server Demo Lokal (MySQL `xyz_motors`)

Perintah berikut dipakai saat menjalankan atau memulihkan database demo lokal pada port `8000` (pastikan MySQL aktif di XAMPP/Laragon bila `.env` memakai `DB_CONNECTION=mysql`):

```powershell
# 1. Jalankan server Laravel saja
php artisan serve --host=127.0.0.1 --port=8000

# Atau jalankan mode lengkap (HTTP server + queue worker + Pail logs + Vite)
composer run dev
```

```powershell
# 2. Reset bersih seluruh tabel dan isi ulang data demo (hanya jika memang ingin mereset demo)
php artisan migrate:fresh --seeder=DemoSeeder --force

# 3. Bersihkan cache konfigurasi, rute, dan view Blade
php artisan optimize:clear

# 4. Pastikan symlink media publik aktif
php artisan storage:link

# 5. Pantau 50 baris terakhir log aplikasi Laravel
Get-Content storage\logs\laravel.log -Tail 50
```

### Akun Demo Portal Staf (`http://127.0.0.1:8000/logind`)

Seluruh akun demo bawaan `UserSeeder` memakai kata sandi `password` dan hanya dibuat pada lingkungan `local` atau `testing`:

| Peran Staf | Email | Kata Sandi | Ruang Kerja & Batasan Akses |
| :--- | :--- | :--- | :--- |
| **Owner** | `owner@xyzmotors.id` | `password` | Ringkasan eksekutif, dasbor Apache ECharts 6 bulan, dan laporan 3 divisi (`read-only`). |
| **Super Admin (Kepala Cabang)** | `superadmin@xyzmotors.id` | `password` | Kendali penuh katalog mobil, promo, suku cadang, penugasan mekanik, pengguna staf (`/dashboard/users`), audit log, pengaturan slot, dan kirim rekap ke Owner. |
| **Sales Executive** | `sales@xyzmotors.id` | `password` | Lead Test Drive, verifikasi foto SIM privat, kontak WhatsApp pelanggan, katalog mobil, dan promo (diblokir `403` pada `/dashboard/spare-parts`). |
| **Teknisi Bengkel (Admin Mekanik)** | `mekanik1@xyzmotors.id`, `mekanik2@xyzmotors.id`, `mekanik@xyzmotors.id` | `password` | Antrean Work Order terisolasi (`ServicePolicy::view`), update status pengerjaan, tambah item jasa/onderdil, dan kelola gudang suku cadang. |

---

## 6. Checklist Perintah Satu Baris Pra-Demo & Pra-Push

Windows PowerShell 5.1 tidak mendukung operator `&&`. Gunakan pemisah `; if ($LASTEXITCODE -eq 0)` agar rangkaian perintah langsung berhenti jika ada satu tahap yang gagal:

```powershell
npm run build; if ($LASTEXITCODE -eq 0) { .\vendor\bin\pint --test }; if ($LASTEXITCODE -eq 0) { .\vendor\bin\phpstan analyse --memory-limit=1G --no-progress }; if ($LASTEXITCODE -eq 0) { php artisan test --compact }; if ($LASTEXITCODE -eq 0) { npm run qa:cypress }
```

Jika seluruh tahap selesai dengan exit code `0`, artefak berikut siap diverifikasi sebelum commit dan push:

- `docs/qa/screenshots/blackbox_results.json` dan `docs/qa/screenshots/*.png`
- `docs/qa/Spesifikasi_Hasil_QA_Auto_Company.xlsx`
- `docs/qa/Laporan_Test_Case_QA_Auto_Company.pdf`
- `docs/qa/Presentasi_QA_Auto_Company.pptx`
