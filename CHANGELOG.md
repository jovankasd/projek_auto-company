# Changelog

Seluruh perubahan penting pada proyek **Dealer Pro (AUTO COMPANY)** didokumentasikan pada berkas ini. Format mengikuti standar [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) dan [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [1.2.0] - 2026-11-29 — Audit Menyeluruh Kesiapan Demo Client, Hardening Keamanan, E-Ticket PDF/QR, ECharts & QA Suite

### Ditambahkan
- **E-Ticket & Unduh PDF dengan QR SVG & Logo Dealer Pro**: Halaman bukti tiket (`/tiket/{ticket}/bukti`), unduhan PDF (`/tiket/{ticket}/pdf` via `barryvdh/laravel-dompdf`), generator QR murni PHP (`App\Services\QrSvgGenerator`), pemulihan riwayat tiket via `localStorage` dan pencarian nomor HP + plat (`/find-tickets`), serta tampilan catatan penolakan/pembatalan dan rekomendasi mekanik.
- **Analitik Dashboard Apache ECharts**: Integrasi `echarts` dan `resources/js/dashboard-charts.js` dengan payload analitik terkurasi di `DashboardController` untuk seluruh peran staf (`Owner`, `SuperAdmin`, `Sales`, `Mekanik`), hanya dimuat pada halaman yang membutuhkan (`$withCharts` di `App\View\Components\DashboardLayout`).
- **Suite QA Terautomasi Lengkap**:
  - `tests/Feature/ClientDemoAuditRegressionTest.php` (regresi audit fungsional, konkurensi slot, privasi E-Ticket, IDOR mekanik, keamanan upload/media, redirect, dan hardening — 16 passed, 195 assertions).
  - `tests/Feature/QaGreyBoxTest.php` (8 skenario, 131 assertions) & `tests/Unit/QaWhiteBoxTest.php` (7 skenario, 113 assertions), melengkapi 170 test suite Pest PHP (1.624 assertions).
  - E2E Blackbox suite dengan Cypress (`cypress.config.mjs`, `cypress/e2e/qa_blackbox.cy.js`, `scripts/run-cypress-qa.mjs`, skrip `npm run qa:cypress` dengan SQLite terisolasi — 7 skenario + 7 tangkapan layar), panduan perintah PowerShell (`docs/PANDUAN_TESTING.md`), serta pembaruan menyeluruh artefak laporan QA di `docs/qa/`, proposal/presentasi B2B & panduan penggunaan PDF di `docs/`, `README.md`, dan `CARA_MENJALANKAN.md`.
- **Penyelarasan Katalog Demo Porsche 911 Turbo S (992)**: Pembaruan `CarSeeder`, `PromoSeeder`, `TestDriveSeeder`, `ServiceSeeder`, dan aset WebP lokal (`public/images/cars/porsche-911-turbo-s-992-2026.webp`) untuk unit Porsche 911 Turbo S (992) serta pembersihan referensi unit demo lama.
- **Migrasi Indeks & Slot Servis (`2026_11_29_000001_fix_service_slot_constraint_and_add_indexes.php`)**: Menghapus constraint unik kaku `uq_services_slot` agar slot servis yang sudah dibatalkan dapat dipesan ulang, serta menambahkan indeks komposit pada `services`, `service_items`, `test_drives`, `spare_parts`, `audit_logs`, dan `users`.
- **Lokalisasi Bahasa Indonesia & Halaman Error Kustom**: Menambahkan `lang/id/{pagination,passwords,validation}.php` serta halaman error `resources/views/errors/{403,404,500}.blade.php` yang selaras dengan identitas **Dealer Pro (AUTO COMPANY)**.

### Diperbaiki & Diperkeras (*Hardened*)
- **Keamanan & Privasi E-Ticket Publik**: Data sensitif tamu yang belum login (nomor telepon & nomor SIM pada `TD-...`) kini dimasking pada tampilan HTML & PDF, serta dikirim bersama header `Cache-Control: private, no-store` dan `X-Robots-Tag: noindex, nofollow`; fallback pencarian tiket `'081200000000'` dan wildcard `LIKE '%...'` di `/find-tickets` dihapus.
- **Isolasi RBAC, Autentikasi & Audit**: Memperketat `ServicePolicy::view` agar mekanik hanya melihat unit miliknya atau yang belum ditugaskan, memperbaiki `ProfileController::destroy` (`is_active = false` + `revokeAccess()`), mencabut akses saat perubahan peran di `UserController`, meregenerasi sesi di `RegisteredUserController` & `PasswordController`, membatasi laju `confirm-password` & `password.update` (`throttle:6,1`), memblokir open-redirect backslash di `NotificationController`, serta menyamarkan `driver_license_id` / `driver_license_image` dan memotong `user_agent` di `AuditObserver`.
- **Konkurensi Slot, State Machine & Integritas Stok**: Membungkus validasi ketersediaan slot + plat nomor + pembuatan tiket di `ServiceBookingController` dan klaim promo di `TestDriveController` dengan `Cache::lock` + `DB::transaction`/`lockForUpdate()`; otomatis mengembalikan stok suku cadang terpasang saat Work Order dibatalkan (`restoreAttachedSparePartStock()`); membatasi `discount_value <= 100` pada promo persentase; mengecualikan mobil soft-deleted pada booking dan promo.
- **Keamanan Upload, `/media/{path}`, Proxy & Header**: Mengganti `trustProxies('*')` menjadi berbasis variabel lingkungan `TRUSTED_PROXIES`, menambahkan guard dimensi piksel `<= 8000px` di `ImageOptimizer`, memperketat `/media/{path}` (`DIRECTORY_SEPARATOR` boundary, allowlist ekstensi, `nosniff`, CSP `sandbox` untuk SVG, `ETag`, tanpa middleware sesi/CSRF), memperketat `.htaccess` (akar, `public/`, dan `storage/app/public/`), serta meng-escape JSON-LD dan tooltip ECharts (`JSON_HEX_*` & `escapeHtml`).
- **Performa, UI/UX & Branding**: Memperbaiki lingkup Alpine `itemModalOpen` pada detail Work Order (`services/show`), mencegah pengiriman email ke domain sintetis `@guest.*`, memoization statis pada `Setting::get()`, menghilangkan query N+1 pada penugasan sales round-robin dan `ReportController::index()`, memindai `./app/Enums/**/*.php` di `tailwind.config.js`, membersihkan transparansi `public/images/logo.jpg`, memperbaiki responsivitas kartu E-Ticket mobile, dan menambahkan state pencarian kosong di halaman suku cadang.

---

## [1.1.0] - 2026-11-15 — Rilis Final: Alur Tamu Tanpa Login, Portal 4 Peran Staf, SEO & Hardening Keamanan

### Diubah (Model Akses & Antarmuka Publik)
- **Penghapusan Login/Registrasi Pelanggan di Antarmuka Publik**:
  - Mengubah pengalaman showroom menjadi *guest-first*: tombol *Login/Register* pelanggan dihilangkan dari `public-navbar` & `public-footer`, digantikan navigasi langsung ke **Cek Tiket** (`/#lacak-tiket`).
  - Memfokuskan halaman masuk (`/logind` & alias `/login`) sebagai **"Masuk Portal Staf"** khusus personel internal (`Owner`, `Super Admin`, `Sales`, `Admin Mekanik`).
  - Menyaring `UserRole::Customer` dari manajemen akun staf di `UserController::staffRoles()` dan `/dashboard/users` sehingga antarmuka dasbor hanya mengelola 4 peran staf aktif.
  - Mempertahankan `User::resolveGuestCustomer()` (`is_active = false`) di lapisan database demi integritas relasi *foreign key* tanpa membuka akses login bagi tamu.
- **Pelacakan Tiket Publik Ganda (`SRV-` & `TD-`)**:
  - Menambahkan kolom `ticket_number` pada tabel `test_drives` (`2026_11_15_000001_add_ticket_number_to_test_drives_table`) serta generator otomatis `TicketNumberGenerator::generateTestDrive()` dengan format `TD-YYYYMMDD-XXXX`.
  - Menambahkan widget **Lacak Tiket Publik (`#lacak-tiket`)** dan endpoint `GET /track-ticket` (`HomeController::trackTicket`, `throttle:30,1`) agar pengunjung dapat memantau progres pengajuan `SRV-` maupun `TD-` beserta histori log status tanpa login.

### Ditambahkan (Halaman Publik, SEO & Dokumentasi Arsitektural)
- **Halaman Detail Unit (`/cars/{slug}`) & Hubungi Kami (`/contact`, `/kontak`)**: Halaman detail mobil dilengkapi Schema.org JSON-LD (`Product` + `Car`), Open Graph, promo aktif, dan formulir pemesanan langsung; halaman kontak dilengkapi *honeypot* `website_url` dan *rate limiting*.
- **Halaman Kepercayaan Legal**: Menambahkan halaman **Kebijakan Privasi** (`/privacy-policy`, `/kebijakan-privasi`) dan **Syarat & Ketentuan** (`/terms-of-service`, `/syarat-dan-ketentuan`).
- **SEO & Pengindeksan**: Menambahkan `SitemapController` (`GET /sitemap.xml`), memperketat `public/robots.txt`, serta menyematkan `<meta name="robots" content="noindex, nofollow">` di seluruh layout autentikasi dan dasbor staf.
- **Architecture Decision Records (ADRs)**: Menambahkan `ADR-006`, `ADR-007`, dan `ADR-008` pada `docs/decisions/` serta menyelaraskan seluruh dokumen Markdown proyek dengan perilaku website final.

### Keamanan & Integritas Data (Security Hardening)
- **Isolasi Foto SIM Privat & Otorisasi Lead**:
  - Mengalihkan penyimpanan unggahan foto SIM pengemudi dari disk `public` ke disk privat `local` (`licenses/`) di `TestDriveController`.
  - Menyediakan endpoint terotorisasi `GET /dashboard/test-drives/{testDrive}/license` (`TestDriveController::viewLicense`) dengan pemeriksaan `TestDrivePolicy::viewLicense`.
  - Memperketat `TestDrivePolicy` agar `Sales` hanya dapat memproses lead miliknya sendiri atau lead yang belum memiliki PIC (`sales_id`), serta menerapkan transisi state machine formal di enum `TestDriveStatus`.
- **Integritas Stok & Harga Work Order**:
  - Menambahkan relasi inventaris dan penguncian atomik (`DB::transaction` + `lockForUpdate()`) pada `ServiceController::addItem()` dan `removeItem()`, sekaligus mengunci harga satuan suku cadang berdasarkan master database `SparePart`.
- **Akun Demo, Keaktifan Akun & Header HTTP**:
  - Menghapus kartu kredensial demo dan autofill dari halaman login publik, memisahkan data demo ke `DemoSeeder` berpenjaga `local`/`testing`, serta membuat seeder idempoten (`firstOrCreate`). ([PR #1](https://github.com/jovankasd/projek_auto-company/pull/1))
  - Menambahkan `EnsureUserIsActive`, `User::revokeAccess()`, proteksi anti-self-disable/demote Super Admin, dan verifikasi `is_active` pada `LoginRequest::authenticate()`. ([PR #2](https://github.com/jovankasd/projek_auto-company/pull/2))
  - Menambahkan middleware `SecurityHeaders` (CSP, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS produksi), `trustProxies('*')`, dan rate limiter rute sensitif.
- **Showroom & Aksesibilitas**: Memperbaiki dukungan `prefers-reduced-motion` dan tombol jeda/putar carousel (`resources/js/showroom.js`), semantik tablist WAI-ARIA, kontras teks WCAG AA, dan dukungan form fallback non-JS.
- **Pengujian Otomatis**: **131 passed (1097 assertions)** pada suite Unit & Feature Pest (termasuk `DemoCredentialsSecurityTest`, `ActiveAccountEnforcementTest`, `SeoAndTrustPagesTest`, `RoleNavigationAuditTest`, dan `WorkOrderTest`), Pint bersih, serta PHPStan Level 6 bersih.

---

## [1.0.0] - 2026-11-08 — Rilis Awal MVP (Arsitektur Historis)

> **Catatan:** Pada rilis v1.0.0 awal, sistem masih menyediakan antarmuka dasbor untuk pelanggan yang login (`/dashboard/my-services`). Pada rilis final **v1.1.0 (2026-11-15)**, alur tersebut digantikan sepenuhnya oleh reservasi tamu tanpa login + pelacakan tiket publik (`#lacak-tiket` / `GET /track-ticket`) sementara portal dasbor dikhususkan bagi 4 peran staf internal.

### Ringkasan Fitur Awal v1.0.0
- **Fondasi Laravel 11 & Skema Database**: 11+ migrasi awal (`users`, `cars`, `promos`, `services`, `service_items`, `service_status_logs`, `test_drives`, `audit_logs`, `settings`, `notifications`, `cache`, serta penambahan `spare_parts`) dan enum backed PHP 8.2+.
- **Showroom 2.5D & Booking Engine**: Hero stage 2.5D Swiper + GSAP, filter kategori, `TicketNumberGenerator` (`SRV-YYYYMMDD-XXXX`), `BookingSlotValidator` (`3` kendaraan/jam), dan mencegah double-booking plat nomor.
- **Dashboard Operasional & Work Order**: Panel terpisah per peran, `ServiceCostCalculator`, CRUD `Car`/`Promo`/`SparePart`/`User` dengan `ImageOptimizer` (GD WebP) & `CarSlugGenerator`, serta `AuditObserver`.
- **Notifikasi Terantre & Pengingat Harian**: `ServiceObserver`, `TestDriveObserver`, `ServiceStatusChanged`/`TestDriveStatusChanged` listeners (`ShouldQueue`), `WhatsAppChannel` (`LogWhatsAppGateway`/`FonnteGateway`/`TwilioGateway`), serta command `services:remind-upcoming`, `test-drives:remind-upcoming`, dan `promos:deactivate-expired`.
- **Pengujian Awal**: 76 pengujian Pest awal (355 assertions) dengan kelulusan 100%.
