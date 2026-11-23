<!DOCTYPE html>
<html lang="id" class="h-full bg-gray-50 text-slate-900 scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Syarat dan Ketentuan | Dealer Pro (AUTO COMPANY)</title>
    <meta name="description" content="Syarat dan Ketentuan resmi penggunaan layanan showroom mobil, pengajuan test drive, dan pemesanan booking servis di bengkel resmi Dealer Pro AUTO COMPANY.">
    <link rel="canonical" href="{{ route('terms-of-service') }}">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="article">
    <meta property="og:url" content="{{ route('terms-of-service') }}">
    <meta property="og:title" content="Syarat dan Ketentuan | Dealer Pro AUTO COMPANY">
    <meta property="og:description" content="Syarat dan Ketentuan resmi penggunaan layanan showroom mobil, pengajuan test drive, dan pemesanan booking servis di bengkel resmi Dealer Pro AUTO COMPANY.">
    <meta property="og:image" content="{{ asset('images/logo.jpg') }}">

    <x-font-head />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full font-sans antialiased text-slate-800 bg-slate-50 selection:bg-blue-600 selection:text-white">
    <x-public-navbar />

    <main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
        <!-- Breadcrumbs -->
        <nav aria-label="Breadcrumb" class="mb-6">
            <ol class="flex items-center space-x-2 text-xs font-mono text-slate-600">
                <li><a href="{{ route('home') }}" class="hover:text-slate-900 transition">Beranda</a></li>
                <li><span class="text-slate-500">/</span></li>
                <li class="text-slate-900 font-semibold" aria-current="page">Syarat dan Ketentuan</li>
            </ol>
        </nav>

        <article class="bg-white border border-slate-200 rounded-xl p-6 sm:p-10 shadow-sm space-y-8">
            <header class="border-b border-slate-200 pb-6 space-y-2">
                <span class="inline-block px-2.5 py-1 text-[11px] font-mono uppercase tracking-wider font-semibold bg-slate-100 text-slate-700 rounded">
                    Ketentuan Layanan Resmi
                </span>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    Syarat dan Ketentuan
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 font-mono">
                    Terakhir diperbarui: 14 November 2026 &bull; AUTO COMPANY Indonesia
                </p>
            </header>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">1. Ketentuan Umum Portal</h2>
                <p>
                    Dengan mengakses portal Dealer Pro (AUTO COMPANY), pengguna menyetujui seluruh ketentuan operasional di bawah ini. Layanan digital mencakup penelusuran showroom visual, pemesanan jadwal uji coba kendaraan (test drive), pendaftaran booking perawatan servis berkala, serta pengecekan ketersediaan suku cadang resmi.
                </p>
            </section>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">2. Ketentuan Uji Coba Kendaraan (Test Drive)</h2>
                <div class="space-y-2 text-xs sm:text-sm text-slate-600">
                    <p>Setiap pemohon jadwal test drive wajib mematuhi persyaratan keselamatan berikut:</p>
                    <ul class="list-disc pl-5 space-y-1.5">
                        <li>Pemohon berusia minimal 17 tahun dan memiliki Surat Izin Mengemudi golongan A (SIM A) yang masih sah dan berlaku di wilayah Republik Indonesia.</li>
                        <li>Pemohon bersedia melampirkan foto dokumen fisik SIM A asli untuk proses verifikasi legalitas berkendara sebelum unit kendaraan dapat dicoba di jalan raya.</li>
                        <li>Sesi test drive didampingi langsung oleh Sales Executive resmi Dealer Pro (AUTO COMPANY) pada rute uji coba yang telah ditentukan demi keselamatan bersama.</li>
                        <li>Pengemudi wajib mematuhi rambu-rambu lalu lintas, batas kecepatan jalan umum, serta petunjuk keselamatan dari pendamping teknis.</li>
                        <li>Seluruh unit test drive dilindungi polis asuransi komprehensif dealer; kerusakan akibat pelanggaran lalu lintas berat atau mengemudi di bawah pengaruh zat terlarang menjadi tanggung jawab pemohon sesuai ketentuan hukum yang berlaku.</li>
                    </ul>
                </div>
            </section>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">3. Ketentuan Reservasi Servis Bengkel</h2>
                <div class="space-y-2 text-xs sm:text-sm text-slate-600">
                    <p>Untuk menjamin mutu pengerjaan mekanik dan ketepatan estimasi waktu pengerjaan:</p>
                    <ul class="list-disc pl-5 space-y-1.5">
                        <li>Bengkel resmi menerapkan batas kuota maksimal kendaraan pada setiap slot jam operasional (08:00 – 17:00 WIB).</li>
                        <li>Setiap pengajuan booking servis yang terkonfirmasi akan mendapatkan nomor tiket unik harian berformat <code class="bg-slate-100 px-1 py-0.5 rounded font-mono">SRV-YYYYMMDD-XXXX</code>.</li>
                        <li>Satu nomor polisi hanya dapat memesan satu slot pengerjaan pada tanggal dan jam yang sama untuk mencegah duplikasi antrean bengkel.</li>
                        <li>Penambahan suku cadang dan jasa perbaikan di luar estimasi awal akan dikonfirmasikan kepada pelanggan sebelum tindakan mekanik dilanjutkan.</li>
                    </ul>
                </div>
            </section>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">4. Pembatalan dan Penjadwalan Ulang</h2>
                <p class="text-xs sm:text-sm text-slate-600">
                    Pelanggan dapat membatalkan atau mengubah jadwal booking servis dan pengajuan test drive melalui panel akun pengguna sebelum status pengerjaan beralih ke tahap pelaksanaan mekanik atau penyerahan unit.
                </p>
            </section>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">5. Penyelesaian Perselisihan</h2>
                <p class="text-xs sm:text-sm text-slate-600">
                    Setiap perselisihan yang timbul dari penafsiran atau pelaksanaan ketentuan ini akan diselesaikan terlebih dahulu melalui musyawarah untuk mufakat. Apabila tidak tercapai kesepakatan, para pihak sepakat memilih domisili hukum pada Kepaniteraan Pengadilan Negeri Jakarta Selatan sesuai hukum Republik Indonesia.
                </p>
            </section>
        </article>
    </main>

    <x-public-footer />
</body>
</html>
