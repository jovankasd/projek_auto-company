<!DOCTYPE html>
<html lang="id" class="h-full bg-gray-50 text-slate-900 scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Kebijakan Privasi | Dealer Pro (AUTO COMPANY)</title>
    <meta name="description" content="Kebijakan Privasi resmi Dealer Pro AUTO COMPANY. Informasi transparan mengenai pengumpulan, perlindungan data booking servis, verifikasi foto SIM test drive, dan hak privasi pengguna.">
    <link rel="canonical" href="{{ route('privacy-policy') }}">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="article">
    <meta property="og:url" content="{{ route('privacy-policy') }}">
    <meta property="og:title" content="Kebijakan Privasi | Dealer Pro AUTO COMPANY">
    <meta property="og:description" content="Informasi transparan mengenai pengumpulan, perlindungan data booking servis, verifikasi foto SIM test drive, dan hak privasi pengguna.">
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
                <li class="text-slate-900 font-semibold" aria-current="page">Kebijakan Privasi</li>
            </ol>
        </nav>

        <article class="bg-white border border-slate-200 rounded-xl p-6 sm:p-10 shadow-sm space-y-8">
            <header class="border-b border-slate-200 pb-6 space-y-2">
                <span class="inline-block px-2.5 py-1 text-[11px] font-mono uppercase tracking-wider font-semibold bg-slate-100 text-slate-700 rounded">
                    Dokumen Tata Kelola Data
                </span>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    Kebijakan Privasi
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 font-mono">
                    Terakhir diperbarui: 14 November 2026 &bull; Berlaku untuk seluruh layanan digital AUTO COMPANY
                </p>
            </header>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">1. Pendahuluan</h2>
                <p>
                    Dealer Pro (AUTO COMPANY Indonesia) berkomitmen melindungi kerahasiaan dan keamanan data pribadi pelanggan. Kebijakan ini menjelaskan jenis informasi yang kami kumpulkan saat Anda menggunakan portal showroom, mengajukan uji coba kendaraan (test drive), menjadwalkan booking servis bengkel resmi, maupun mengirimkan pertanyaan melalui formulir kontak.
                </p>
            </section>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">2. Data Pribadi yang Kami Kumpulkan</h2>
                <p>
                    Kami hanya mengumpulkan data yang relevan dan dibutuhkan untuk menjalankan operasional otomotif dan layanan purnajual:
                </p>
                <div class="space-y-3 pl-2">
                    <div class="border-l-2 border-slate-300 pl-4 py-1">
                        <h3 class="font-bold text-slate-900">A. Formulir Booking Servis Bengkel</h3>
                        <p class="text-xs sm:text-sm text-slate-600 mt-1">
                            Nama lengkap, nomor telepon atau WhatsApp aktif, nomor polisi kendaraan, merek dan model kendaraan, keluhan atau kebutuhan servis berkala, serta alamat penjemputan apabila pelanggan memilih opsi layanan antar-jemput.
                        </p>
                    </div>

                    <div class="border-l-2 border-slate-300 pl-4 py-1">
                        <h3 class="font-bold text-slate-900">B. Formulir Pengajuan Test Drive</h3>
                        <p class="text-xs sm:text-sm text-slate-600 mt-1">
                            Nama lengkap, nomor telepon/WhatsApp, jadwal uji coba yang diinginkan, nomor Surat Izin Mengemudi (SIM A) yang sah, serta berkas digital foto SIM untuk keperluan verifikasi kepatuhan mengemudi sebelum unit kendaraan diserahkan di bawah pengawasan konsultan penjualan resmi.
                        </p>
                    </div>

                    <div class="border-l-2 border-slate-300 pl-4 py-1">
                        <h3 class="font-bold text-slate-900">C. Formulir Kontak dan Konsultasi Showroom</h3>
                        <p class="text-xs sm:text-sm text-slate-600 mt-1">
                            Nama pengirim, alamat surel (email), nomor telepon, subjek pertanyaan, dan rincian pesan konsultasi mengenai pembelian unit mobil atau ketersediaan suku cadang OEM.
                        </p>
                    </div>
                </div>
            </section>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">3. Keamanan dan Perlindungan Berkas Foto SIM</h2>
                <p>
                    Kami memperlakukan foto kartu identitas SIM pelanggan sebagai data sensitif berkeamanan tinggi:
                </p>
                <ul class="list-disc pl-5 space-y-2 text-xs sm:text-sm text-slate-600">
                    <li>Berkas foto SIM disimpan secara terisolasi pada media penyimpanan privat (private storage disk), bukan pada direktori publik web server.</li>
                    <li>Akses ke berkas foto hanya diizinkan melalui jalur terotentikasi dan terotorisasi ketat oleh pelanggan pemilik pengajuan, Sales Executive yang ditugaskan, atau Kepala Cabang yang berwenang.</li>
                    <li>Sistem tidak menyajikan tautan publik langsung ke foto identitas dan menerapkan respons HTTP dengan header keamanan protektif.</li>
                    <li>Berkas digital foto SIM disimpan selama masa proses verifikasi dan dihapus secara berkala maksimal 30 hari kalender setelah sesi test drive dinyatakan selesai atau dibatalkan.</li>
                </ul>
            </section>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">4. Pembatasan Berbagi Data Pihak Ketiga</h2>
                <p>
                    Data pribadi pelanggan digunakan semata-mata untuk penyelenggaraan transaksi, penyampaian notifikasi status tiket servis, konfirmasi jadwal test drive, dan layanan purnajual resmi. AUTO COMPANY tidak memperjualbelikan, menyewakan, atau mendistribusikan data pelanggan kepada jaringan pengiklan pihak ketiga mana pun.
                </p>
            </section>

            <section class="space-y-4 text-sm leading-relaxed text-slate-700">
                <h2 class="text-lg font-bold text-slate-900">5. Hak Akses dan Permohonan Koreksi</h2>
                <p>
                    Pengguna berhak memeriksa status pengajuan, memperbarui data profil akun, atau meminta penutupan data operasional dengan menghubungi kami melalui saluran resmi.
                </p>
                <div class="p-4 bg-slate-100 rounded-lg text-xs space-y-1 font-mono text-slate-700">
                    <p class="font-sans font-bold text-slate-900">Kontak Pengaduan Data Pribadi:</p>
                    <p>Surel: {{ \App\Models\Setting::get('contact.email', 'info@autocompany.id') }}</p>
                    <p>Telepon / WA: +{{ preg_replace('/^\+/', '', (string) \App\Models\Setting::get('contact.whatsapp', '6281234567890')) }}</p>
                    <p>Alamat: {{ \App\Models\Setting::get('contact.address', 'Jl. Sudirman No. 88, Jakarta Selatan 12190') }}</p>
                </div>
            </section>
        </article>
    </main>

    <x-public-footer />
</body>
</html>
