<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>404 — Halaman Tidak Ditemukan | Dealer Pro (AUTO COMPANY)</title>
    <x-font-head />
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full font-sans text-slate-900 antialiased flex flex-col">
    <main class="flex-1 flex items-center justify-center px-4 py-16">
        <div class="max-w-md w-full bg-white rounded-3xl border border-slate-200/80 shadow-sm p-8 text-center">
            <img src="{{ asset('images/logo.jpg') }}" alt="Dealer Pro" class="h-12 w-auto mx-auto mb-5 rounded-xl object-contain bg-white p-1 border border-slate-200">
            <p class="font-mono text-xs font-bold uppercase tracking-[0.2em] text-blue-600">Error 404</p>
            <h1 class="font-display text-2xl font-extrabold text-slate-900 mt-2">Halaman Tidak Ditemukan</h1>
            <p class="text-sm text-slate-600 mt-3 leading-relaxed">
                Maaf, halaman, unit kendaraan, atau tiket yang Anda cari tidak tersedia atau telah dipindahkan.
            </p>
            <div class="mt-6 flex flex-col sm:flex-row items-center justify-center gap-3">
                <a href="{{ route('home') }}" class="w-full sm:w-auto inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-xl bg-slate-900 text-white text-xs font-bold uppercase tracking-wider hover:bg-blue-600 transition">
                    Kembali ke Showroom
                </a>
                <a href="{{ route('contact.index') }}" class="w-full sm:w-auto inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-800 text-xs font-bold uppercase tracking-wider hover:bg-slate-50 transition">
                    Hubungi Kami
                </a>
            </div>
        </div>
    </main>
</body>
</html>
