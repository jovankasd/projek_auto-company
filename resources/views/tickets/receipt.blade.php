<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>E-Ticket {{ $ticketNumber }} — {{ $dealer['name'] }}</title>
    <x-font-head />
    @vite(['resources/css/app.css'])
    <style>
        @media print {
            @page {
                size: A4 portrait;
                margin: 12mm;
            }
            body {
                background: #ffffff !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print {
                display: none !important;
            }
            .ticket-sheet {
                box-shadow: none !important;
                border: 1px solid #cbd5e1 !important;
                margin: 0 !important;
                max-width: 100% !important;
                border-radius: 12px !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 font-sans antialiased min-h-screen py-6 px-4 sm:px-6 print:bg-white print:p-0">
    @php
        $isService = $type === 'service' && $service !== null;
        $statusLabel = $isService ? $service->status->label() : $testDrive->status->label();
        $statusValue = $isService ? $service->status->value : $testDrive->status->value;
        $progress = $isService
            ? $service->progressPercent()
            : match ($testDrive->status) {
                \App\Enums\TestDriveStatus::Requested => 35,
                \App\Enums\TestDriveStatus::Approved => 75,
                \App\Enums\TestDriveStatus::Completed => 100,
                default => 0,
            };
        $statusBadgeClasses = match ($statusValue) {
            'completed' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'in_progress', 'approved', 'confirmed' => 'bg-blue-100 text-blue-800 border-blue-200',
            'cancelled', 'rejected' => 'bg-red-100 text-red-800 border-red-200',
            default => 'bg-amber-100 text-amber-800 border-amber-200',
        };
        $customerName = $isService ? ($service->customer->name ?? 'Pelanggan Showroom') : ($testDrive->customer->name ?? 'Pelanggan Showroom');
        $customerPhone = $displayCustomerPhone ?? ($isService ? ($service->customer->phone_number ?? '-') : ($testDrive->customer->phone_number ?? '-'));
        $driverLicenseDisplay = $displayDriverLicenseId ?? ($testDrive?->driver_license_id ?: '-');
        $scheduleText = $isService
            ? $service->service_date->translatedFormat('l, d F Y').' • '.sprintf('%02d:00 WIB', (int) $service->slot_hour)
            : $testDrive->preferred_date->translatedFormat('l, d F Y • H:i').' WIB';
        $unitTitle = $isService
            ? $service->vehicle_model.' ('.$service->vehicle_year.')'
            : ($testDrive->car ? trim($testDrive->car->brand.' '.$testDrive->car->model_name.' ('.$testDrive->car->year.')') : 'Unit Showroom');

        $waShareLines = [
            "*E-TICKET RESMI — {$dealer['name']}*",
            'Jenis: '.($isService ? 'Booking Servis Bengkel' : 'Pengajuan Test Drive'),
            "No. Tiket: *{$ticketNumber}*",
            "Nama: {$customerName}",
            "Unit: {$unitTitle}".($isService ? " ({$service->vehicle_plate_number})" : ''),
            "Jadwal: {$scheduleText}",
            "Status: {$statusLabel}",
            '',
            "Link Bukti & Cek Status:\n{$receiptUrl}",
        ];
        $waShareUrl = 'https://wa.me/?text='.rawurlencode(implode("\n", $waShareLines));
    @endphp

    <div class="max-w-3xl mx-auto">
        {{-- Action Bar (disembunyikan saat dicetak) --}}
        <div class="no-print mb-5 flex flex-wrap items-center justify-between gap-3 bg-white border border-slate-200 rounded-2xl p-3.5 shadow-sm">
            <a href="{{ route('home') }}#lacak-tiket"
                class="inline-flex items-center gap-2 text-xs font-bold text-slate-600 hover:text-slate-900 px-3 py-2 rounded-xl hover:bg-slate-100 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali ke Showroom
            </a>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="copyTicketBtn" data-ticket="{{ $ticketNumber }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                    </svg>
                    <span id="copyTicketLabel">Salin Kode</span>
                </button>

                <a href="{{ $waShareUrl }}" target="_blank" rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white transition shadow-sm">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M20.52 3.48A11.86 11.86 0 0012.06 0C5.46 0 .1 5.36.1 11.96c0 2.1.55 4.16 1.6 5.97L0 24l6.24-1.64a11.93 11.93 0 005.82 1.49h.01c6.6 0 11.96-5.36 11.96-11.96 0-3.2-1.24-6.2-3.51-8.41zM12.07 21.8h-.01a9.9 9.9 0 01-5.05-1.38l-.36-.22-3.7.97.99-3.6-.24-.37a9.89 9.89 0 01-1.52-5.24c0-5.46 4.44-9.9 9.91-9.9 2.65 0 5.13 1.03 7 2.9a9.84 9.84 0 012.89 7.01c0 5.46-4.44 9.83-9.91 9.83zm5.43-7.42c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.21 5.08 4.5.71.31 1.27.49 1.7.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35z"/>
                    </svg>
                    Simpan ke WA
                </a>

                <a href="{{ $pdfUrl }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-xs font-bold text-white transition shadow-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Unduh PDF
                </a>

                <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-bold text-white transition shadow-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Cetak Bukti
                </button>
            </div>
        </div>

        {{-- Lembar E-Ticket Resmi --}}
        <article class="ticket-sheet bg-white rounded-3xl border border-slate-200 shadow-xl overflow-hidden">
            {{-- Kop Dealer --}}
            <header class="bg-slate-900 text-white px-6 sm:px-8 py-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-12 sm:w-[72px] sm:h-12 rounded-2xl bg-white p-1 border border-white/20 shadow-sm flex items-center justify-center shrink-0 overflow-hidden">
                        <img src="{{ asset('images/logo.jpg') }}"
                             alt="Logo {{ $dealer['name'] }}"
                             class="w-full h-full object-contain">
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-blue-300">Bukti Reservasi Resmi</p>
                        <h1 class="text-lg sm:text-xl font-extrabold tracking-tight">{{ $dealer['name'] }}</h1>
                        @if(!empty($dealer['tagline']))
                            <p class="text-[11px] text-blue-200/90 font-medium">{{ $dealer['tagline'] }}</p>
                        @endif
                        <p class="text-xs text-slate-300 mt-0.5">{{ $dealer['address'] }}</p>
                    </div>
                </div>
                <div class="sm:text-right">
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider {{ $isService ? 'bg-blue-500/20 text-blue-200 border border-blue-400/30' : 'bg-emerald-500/20 text-emerald-200 border border-emerald-400/30' }}">
                        {{ $isService ? 'E-Ticket Servis Bengkel' : 'E-Ticket Test Drive' }}
                    </span>
                    <p class="text-[11px] text-slate-400 mt-1.5">Telp/WA: +{{ preg_replace('/^\+/', '', $dealer['phone']) }}</p>
                    <p class="text-[11px] text-slate-400">{{ $dealer['email'] }}</p>
                </div>
            </header>

            {{-- Strip Nomor Tiket & QR Code --}}
            <div class="px-6 sm:px-8 py-6 bg-slate-50 border-b border-dashed border-slate-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-6">
                <div class="flex-1">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-slate-500">Nomor Tiket Reservasi</p>
                    <p class="text-2xl sm:text-4xl font-mono font-black tracking-wide sm:tracking-wider text-blue-700 mt-1 break-all">
                        {{ $ticketNumber }}
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-2.5">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border {{ $statusBadgeClasses }}">
                            Status: {{ $statusLabel }}
                        </span>
                        <span class="text-xs text-slate-500">
                            Dicatat: {{ ($isService ? $service->created_at : $testDrive->created_at)?->translatedFormat('d M Y, H:i') }} WIB
                        </span>
                    </div>
                    {{-- Progress Bar --}}
                    <div class="mt-4 max-w-md">
                        <div class="flex items-center justify-between text-[11px] font-semibold text-slate-500 mb-1">
                            <span>Progres Reservasi</span>
                            <span class="text-slate-800 font-bold">{{ $progress }}%</span>
                        </div>
                        <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                            <div class="h-full rounded-full {{ in_array($statusValue, ['cancelled', 'rejected'], true) ? 'bg-red-500' : 'bg-blue-600' }}" style="width: {{ $progress }}%"></div>
                        </div>
                    </div>
                </div>

                {{-- QR Code Verifikasi --}}
                <div class="flex flex-row sm:flex-col items-center gap-3 sm:gap-1.5 bg-white border border-slate-200 rounded-2xl p-3 shrink-0 self-start sm:self-auto">
                    <div class="w-[120px] h-[120px] flex items-center justify-center [&>svg]:w-full [&>svg]:h-full">
                        {!! $qrSvg !!}
                    </div>
                    <div class="sm:text-center">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-700">Scan QR Verifikasi</p>
                        <p class="text-[10px] text-slate-500 max-w-[130px] leading-tight mt-0.5">Tunjukkan ke resepsionis atau scan untuk pantau status</p>
                    </div>
                </div>
            </div>

            {{-- Detail Informasi --}}
            <div class="px-6 sm:px-8 py-6 space-y-6">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="bg-slate-50 rounded-2xl p-4 border border-slate-100">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Data Pelanggan</p>
                        <p class="text-sm font-extrabold text-slate-900 mt-1">{{ $customerName }}</p>
                        <p class="text-xs text-slate-600 mt-0.5">HP / WhatsApp: <span class="font-semibold text-slate-800">{{ $customerPhone }}</span></p>
                    </div>

                    <div class="bg-slate-50 rounded-2xl p-4 border border-slate-100">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Jadwal Kehadiran</p>
                        <p class="text-sm font-extrabold text-slate-900 mt-1">{{ $scheduleText }}</p>
                        <p class="text-xs text-slate-600 mt-0.5">
                            @if($isService)
                                Lokasi: Bengkel Resmi {{ $dealer['name'] }}
                            @else
                                Lokasi: {{ $testDrive->pickup_location ?: 'Showroom Pusat '.$dealer['name'] }}
                            @endif
                        </p>
                    </div>

                    @if($isService)
                        <div class="bg-slate-50 rounded-2xl p-4 border border-slate-100">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Identitas Kendaraan</p>
                            <p class="text-sm font-extrabold text-slate-900 mt-1">{{ $unitTitle }}</p>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Plat Nomor: <span class="font-mono font-bold text-slate-900 bg-white px-2 py-0.5 rounded border border-slate-200">{{ $service->vehicle_plate_number }}</span>
                                @if($service->odometer_km !== null)
                                    • {{ number_format($service->odometer_km, 0, ',', '.') }} km
                                @endif
                            </p>
                        </div>

                        <div class="bg-slate-50 rounded-2xl p-4 border border-slate-100">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Layanan & Penanggung Jawab</p>
                            <p class="text-sm font-extrabold text-slate-900 mt-1">{{ $service->service_type_label }}</p>
                            <p class="text-xs text-slate-600 mt-0.5">Teknisi Bengkel: <span class="font-semibold text-slate-800">{{ $service->mechanic->name ?? 'Menunggu Penugasan Teknisi' }}</span></p>
                        </div>
                    @else
                        <div class="bg-slate-50 rounded-2xl p-4 border border-slate-100">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Unit Test Drive</p>
                            <p class="text-sm font-extrabold text-slate-900 mt-1">{{ $unitTitle }}</p>
                            <p class="text-xs text-slate-600 mt-0.5">Nomor SIM Terdaftar: <span class="font-mono font-semibold text-slate-800">{{ $driverLicenseDisplay }}</span></p>
                        </div>

                        <div class="bg-slate-50 rounded-2xl p-4 border border-slate-100">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Sales Executive Pendamping</p>
                            <p class="text-sm font-extrabold text-slate-900 mt-1">{{ $testDrive->sales->name ?? 'Menunggu Konfirmasi Sales Executive' }}</p>
                            @if($testDrive->sales?->phone_number)
                                <p class="text-xs text-slate-600 mt-0.5">Kontak Sales: <span class="font-semibold text-slate-800">{{ $testDrive->sales->phone_number }}</span></p>
                            @endif
                        </div>
                    @endif
                </div>

                {{-- Keluhan / Catatan --}}
                @if($isService)
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Keluhan / Permintaan Pelanggan</p>
                        <p class="text-sm text-slate-700 mt-1 leading-relaxed">{{ $service->complaint_notes ?: '-' }}</p>

                        @if($service->mechanic_notes || $service->recommendation)
                            <div class="mt-3 pt-3 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @if($service->mechanic_notes)
                                    <div>
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Catatan Teknisi Bengkel</p>
                                        <p class="text-xs text-slate-700 mt-1">{{ $service->mechanic_notes }}</p>
                                    </div>
                                @endif
                                @if($service->recommendation)
                                    <div>
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Rekomendasi Berikutnya</p>
                                        <p class="text-xs text-slate-700 mt-1">{{ $service->recommendation }}</p>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>

                    @if($service->items->isNotEmpty())
                        <div class="rounded-2xl border border-slate-200 overflow-hidden">
                            <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 flex items-center justify-between">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Rincian Jasa & Suku Cadang</p>
                                <span class="text-xs font-bold text-slate-500">{{ $service->items->count() }} item</span>
                            </div>
                            <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-white border-b border-slate-100 text-slate-600 uppercase text-[10px]">
                                    <tr>
                                        <th class="px-4 py-2.5">Item</th>
                                        <th class="px-4 py-2.5 text-center">Qty</th>
                                        <th class="px-4 py-2.5 text-right">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($service->items as $item)
                                        <tr>
                                            <td class="px-4 py-2.5 font-semibold text-slate-800">{{ $item->name }}</td>
                                            <td class="px-4 py-2.5 text-center text-slate-600">{{ $item->quantity }}</td>
                                            <td class="px-4 py-2.5 text-right font-semibold text-slate-900">Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="bg-slate-50 border-t border-slate-200">
                                    <tr>
                                        <td colspan="2" class="px-4 py-3 font-extrabold text-slate-900 text-right">Total Estimasi / Biaya</td>
                                        <td class="px-4 py-3 font-black text-blue-700 text-right text-sm">Rp {{ number_format((float) $service->total_cost, 0, ',', '.') }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                            </div>
                        </div>
                    @endif
                @else
                    @if($testDrive->sales_notes || $testDrive->rejection_reason)
                        <div class="rounded-2xl border border-slate-200 p-4 space-y-2">
                            @if($testDrive->sales_notes)
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Catatan & Promo</p>
                                    <p class="text-sm text-slate-700 mt-1 whitespace-pre-line">{{ $testDrive->sales_notes }}</p>
                                </div>
                            @endif
                            @if($testDrive->rejection_reason)
                                <div class="p-3 rounded-xl bg-red-50 border border-red-200">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-red-600">Alasan Penolakan</p>
                                    <p class="text-xs text-red-800 mt-0.5">{{ $testDrive->rejection_reason }}</p>
                                </div>
                            @endif
                        </div>
                    @endif
                @endif

                {{-- Panduan Kedatangan --}}
                <div class="rounded-2xl bg-blue-50/70 border border-blue-100 p-4 sm:p-5">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-blue-900 mb-2.5">Panduan Saat Kedatangan</h2>
                    <ul class="space-y-1.5 text-xs text-blue-950/80 list-disc pl-4">
                        <li>Mohon hadir <strong>15 menit sebelum jadwal</strong> agar proses registrasi berjalan lancar.</li>
                        <li>Tunjukkan <strong>E-Ticket ini (versi cetak / PDF / layar HP)</strong> kepada petugas resepsionis kami.</li>
                        @if($isService)
                            <li>Bawa <strong>STNK kendaraan</strong> dan kosongkan barang berharga dari kabin sebelum pengerjaan.</li>
                        @else
                            <li>Wajib membawa <strong>SIM A asli yang masih berlaku</strong> dan KTP sebagai syarat verifikasi sesi test drive.</li>
                        @endif
                        <li>Lupa kode tiket di kemudian hari? Gunakan fitur <strong>"Lupa Nomor Tiket?"</strong> di halaman Cek Status dengan nomor HP Anda.</li>
                    </ul>
                </div>
            </div>

            {{-- Footer Bukti --}}
            <footer class="px-6 sm:px-8 py-4 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-[11px] text-slate-500">
                <span>Dokumen digital sah diterbitkan oleh sistem {{ $dealer['name'] }}.</span>
                <span>Jam Operasional: {{ sprintf('%02d:00 - %02d:00 WIB', $dealer['open_hour'], $dealer['close_hour']) }}</span>
            </footer>
        </article>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Simpan otomatis ke localStorage perangkat ini agar pelanggan tidak pernah lupa nomor tiket
            try {
                const storageKey = 'dealerpro_saved_tickets';
                const current = {
                    ticket_number: @json($ticketNumber),
                    type: @json($type),
                    type_label: @json($isService ? 'Booking Servis' : 'Test Drive'),
                    title: @json($unitTitle),
                    schedule_formatted: @json($scheduleText),
                    receipt_url: @json($receiptUrl),
                    pdf_url: @json($pdfUrl),
                    saved_at: new Date().toISOString(),
                };
                const existing = JSON.parse(localStorage.getItem(storageKey) || '[]');
                const filtered = Array.isArray(existing)
                    ? existing.filter(item => item && item.ticket_number !== current.ticket_number)
                    : [];
                filtered.unshift(current);
                localStorage.setItem(storageKey, JSON.stringify(filtered.slice(0, 10)));
            } catch (e) {}

            const copyBtn = document.getElementById('copyTicketBtn');
            const copyLabel = document.getElementById('copyTicketLabel');
            if (copyBtn) {
                copyBtn.addEventListener('click', function () {
                    const code = copyBtn.getAttribute('data-ticket') || '';
                    if (!code) return;
                    const markCopied = function () {
                        if (copyLabel) {
                            copyLabel.textContent = 'Tersalin!';
                            setTimeout(function () { copyLabel.textContent = 'Salin Kode'; }, 1800);
                        }
                    };
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(code).then(markCopied).catch(function () {});
                    } else {
                        const ta = document.createElement('textarea');
                        ta.value = code;
                        ta.style.position = 'fixed';
                        ta.style.opacity = '0';
                        document.body.appendChild(ta);
                        ta.select();
                        try {
                            if (document.execCommand('copy')) {
                                markCopied();
                            }
                        } catch (e) {}
                        document.body.removeChild(ta);
                    }
                });
            }

            if (new URLSearchParams(window.location.search).get('print') === '1') {
                setTimeout(function () { window.print(); }, 350);
            }
        });
    </script>
</body>
</html>
