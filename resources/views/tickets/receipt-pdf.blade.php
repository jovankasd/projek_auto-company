<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>E-Ticket {{ $ticketNumber }} — {{ $dealer['name'] }}</title>
    <style>
        @page { margin: 14mm; }
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 11px;
            color: #0f172a;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }
        .header-box {
            background-color: #0f172a;
            color: #ffffff;
            padding: 16px 20px;
            border-radius: 8px 8px 0 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            vertical-align: middle;
        }
        .brand-kicker {
            font-size: 9px;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #93c5fd;
            font-weight: bold;
            margin: 0 0 2px 0;
        }
        .brand-name {
            font-size: 16px;
            font-weight: bold;
            margin: 0;
        }
        .brand-sub {
            font-size: 10px;
            color: #cbd5e1;
            margin: 3px 0 0 0;
        }
        .doc-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            background-color: #1e3a8a;
            color: #dbeafe;
        }
        .ticket-strip {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-top: none;
            border-bottom: 1px dashed #94a3b8;
            padding: 16px 20px;
        }
        .ticket-code-label {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            color: #64748b;
            font-weight: bold;
        }
        .ticket-code {
            font-family: DejaVu Sans Mono, Courier, monospace;
            font-size: 24px;
            font-weight: bold;
            color: #1d4ed8;
            letter-spacing: 1.5px;
            margin: 4px 0 6px 0;
        }
        .status-pill {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            background-color: #dbeafe;
            color: #1e40af;
            font-weight: bold;
            font-size: 10px;
        }
        .body-box {
            border: 1px solid #cbd5e1;
            border-top: none;
            padding: 16px 20px;
            border-radius: 0 0 8px 8px;
        }
        .info-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px;
            margin: -8px -8px 12px -8px;
        }
        .info-cell {
            width: 50%;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
            vertical-align: top;
        }
        .cell-label {
            font-size: 9px;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
            margin-bottom: 3px;
        }
        .cell-value {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
        }
        .cell-sub {
            font-size: 10px;
            color: #475569;
            margin-top: 2px;
        }
        .section-box {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
            margin-bottom: 12px;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        .items-table th {
            background-color: #f1f5f9;
            font-size: 9px;
            text-transform: uppercase;
            color: #475569;
            padding: 6px 8px;
            text-align: left;
            border-bottom: 1px solid #cbd5e1;
        }
        .items-table td {
            padding: 6px 8px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 10px;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .guide-box {
            background-color: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 6px;
            padding: 10px 14px;
            margin-top: 10px;
        }
        .guide-title {
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            color: #1e3a8a;
            margin: 0 0 6px 0;
        }
        .guide-list {
            margin: 0;
            padding-left: 16px;
            font-size: 10px;
            color: #1e3a8a;
        }
        .guide-list li {
            margin-bottom: 3px;
        }
        .footer {
            margin-top: 14px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            font-size: 9px;
            color: #64748b;
        }
    </style>
</head>
<body>
    @php
        $isService = $type === 'service' && $service !== null;
        $statusLabel = $isService ? $service->status->label() : $testDrive->status->label();
        $statusValue = $isService ? $service->status->value : $testDrive->status->value;
        [$statusBg, $statusFg] = match ($statusValue) {
            'completed' => ['#d1fae5', '#065f46'],
            'in_progress', 'approved', 'confirmed' => ['#dbeafe', '#1e40af'],
            'cancelled', 'rejected' => ['#fee2e2', '#991b1b'],
            default => ['#fef3c7', '#92400e'],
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
    @endphp

    <div class="header-box">
        <table class="header-table">
            <tr>
                @if(!empty($logoDataUri))
                    <td style="width: 74px; padding-right: 12px;">
                        <div style="background-color: #ffffff; border-radius: 6px; padding: 3px; width: 60px; height: 40px;">
                            <img src="{{ $logoDataUri }}" alt="Logo {{ $dealer['name'] }}" width="60" height="40" style="display: block;">
                        </div>
                    </td>
                @endif
                <td>
                    <p class="brand-kicker">Bukti Reservasi Resmi</p>
                    <p class="brand-name">{{ $dealer['name'] }}</p>
                    <p class="brand-sub">{{ $dealer['address'] }}</p>
                </td>
                <td class="text-right">
                    <span class="doc-badge">{{ $isService ? 'E-Ticket Servis Bengkel' : 'E-Ticket Test Drive' }}</span>
                    <p class="brand-sub" style="margin-top: 6px;">Telp/WA: +{{ preg_replace('/^\+/', '', $dealer['phone']) }}</p>
                    <p class="brand-sub">{{ $dealer['email'] }}</p>
                </td>
            </tr>
        </table>
    </div>

    <div class="ticket-strip">
        <table class="header-table">
            <tr>
                <td style="width: 72%;">
                    <div class="ticket-code-label">Nomor Tiket Reservasi</div>
                    <div class="ticket-code">{{ $ticketNumber }}</div>
                    <span class="status-pill" style="background-color: {{ $statusBg }}; color: {{ $statusFg }};">Status: {{ $statusLabel }}</span>
                    <div class="cell-sub" style="margin-top: 6px;">
                        Dicatat pada: {{ ($isService ? $service->created_at : $testDrive->created_at)?->translatedFormat('d M Y, H:i') }} WIB
                    </div>
                </td>
                <td class="text-right" style="width: 28%;">
                    <div style="display: inline-block; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 6px; padding: 6px; text-align: center;">
                        <img src="{{ $qrDataUri }}" width="96" height="96" alt="QR Code Tiket" style="display: block; margin: 0 auto;">
                        <div style="font-size: 8px; color: #475569; margin-top: 3px; font-weight: bold;">SCAN VERIFIKASI</div>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="body-box">
        <table class="info-table">
            <tr>
                <td class="info-cell">
                    <div class="cell-label">Data Pelanggan</div>
                    <div class="cell-value">{{ $customerName }}</div>
                    <div class="cell-sub">HP / WhatsApp: {{ $customerPhone }}</div>
                </td>
                <td class="info-cell">
                    <div class="cell-label">Jadwal Kehadiran</div>
                    <div class="cell-value">{{ $scheduleText }}</div>
                    <div class="cell-sub">
                        @if($isService)
                            Lokasi: Bengkel Resmi {{ $dealer['name'] }}
                        @else
                            Lokasi: {{ $testDrive->pickup_location ?: 'Showroom Pusat '.$dealer['name'] }}
                        @endif
                    </div>
                </td>
            </tr>
            <tr>
                @if($isService)
                    <td class="info-cell">
                        <div class="cell-label">Identitas Kendaraan</div>
                        <div class="cell-value">{{ $unitTitle }}</div>
                        <div class="cell-sub">
                            Plat Nomor: <strong>{{ $service->vehicle_plate_number }}</strong>
                            @if($service->odometer_km !== null)
                                • {{ number_format($service->odometer_km, 0, ',', '.') }} km
                            @endif
                        </div>
                    </td>
                    <td class="info-cell">
                        <div class="cell-label">Layanan &amp; Penanggung Jawab</div>
                        <div class="cell-value">{{ $service->service_type_label }}</div>
                        <div class="cell-sub">Teknisi Bengkel: {{ $service->mechanic->name ?? 'Menunggu Penugasan Teknisi' }}</div>
                    </td>
                @else
                    <td class="info-cell">
                        <div class="cell-label">Unit Test Drive</div>
                        <div class="cell-value">{{ $unitTitle }}</div>
                        <div class="cell-sub">Nomor SIM: {{ $driverLicenseDisplay }}</div>
                    </td>
                    <td class="info-cell">
                        <div class="cell-label">Sales Executive Pendamping</div>
                        <div class="cell-value">{{ $testDrive->sales->name ?? 'Menunggu Konfirmasi Sales Executive' }}</div>
                        @if($testDrive->sales?->phone_number)
                            <div class="cell-sub">Kontak Sales: {{ $testDrive->sales->phone_number }}</div>
                        @endif
                    </td>
                @endif
            </tr>
        </table>

        @if($isService)
            <div class="section-box">
                <div class="cell-label">Keluhan / Permintaan Pelanggan</div>
                <div style="font-size: 11px; color: #1e293b;">{{ $service->complaint_notes ?: '-' }}</div>
                @if($service->mechanic_notes)
                    <div class="cell-label" style="margin-top: 8px;">Catatan Teknisi Bengkel</div>
                    <div style="font-size: 10px; color: #334155;">{{ $service->mechanic_notes }}</div>
                @endif
                @if($service->recommendation)
                    <div class="cell-label" style="margin-top: 8px;">Rekomendasi Berikutnya</div>
                    <div style="font-size: 10px; color: #334155;">{{ $service->recommendation }}</div>
                @endif
                @if($service->cancellation_reason)
                    <div class="cell-label" style="margin-top: 8px; color: #b91c1c;">Alasan Pembatalan</div>
                    <div style="font-size: 10px; color: #991b1b;">{{ $service->cancellation_reason }}</div>
                @endif
            </div>

            @if($service->items->isNotEmpty())
                <div class="section-box">
                    <div class="cell-label">Rincian Jasa &amp; Suku Cadang</div>
                    <table class="items-table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th class="text-center">Qty</th>
                                <th class="text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($service->items as $item)
                                <tr>
                                    <td>{{ $item->name }}</td>
                                    <td class="text-center">{{ $item->quantity }}</td>
                                    <td class="text-right">Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td colspan="2" class="text-right" style="font-weight: bold; background: #f8fafc;">Total Biaya</td>
                                <td class="text-right" style="font-weight: bold; color: #1d4ed8; background: #f8fafc;">Rp {{ number_format((float) $service->total_cost, 0, ',', '.') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        @elseif($testDrive->sales_notes || $testDrive->rejection_reason)
            <div class="section-box">
                @if($testDrive->sales_notes)
                    <div class="cell-label">Catatan &amp; Promo</div>
                    <div style="font-size: 10px; color: #1e293b;">{!! nl2br(e($testDrive->sales_notes)) !!}</div>
                @endif
                @if($testDrive->rejection_reason)
                    <div class="cell-label" style="margin-top: 8px; color: #b91c1c;">Alasan Penolakan</div>
                    <div style="font-size: 10px; color: #991b1b;">{{ $testDrive->rejection_reason }}</div>
                @endif
            </div>
        @endif

        <div class="guide-box">
            <p class="guide-title">Panduan Saat Kedatangan</p>
            <ul class="guide-list">
                <li>Hadir 15 menit sebelum jadwal dan tunjukkan E-Ticket ini kepada petugas resepsionis.</li>
                @if($isService)
                    <li>Harap membawa STNK asli kendaraan dan memastikan tidak ada barang berharga tertinggal di kabin.</li>
                @else
                    <li>Wajib membawa SIM A asli yang masih berlaku dan KTP untuk verifikasi sesi test drive.</li>
                @endif
                <li>Verifikasi &amp; pantau progres secara online di: {{ $receiptUrl }}</li>
            </ul>
        </div>

        <table class="footer" style="width: 100%; border-collapse: collapse;">
            <tr>
                <td>Dokumen digital resmi {{ $dealer['name'] }}</td>
                <td class="text-right">Operasional: {{ sprintf('%02d:00 - %02d:00 WIB', $dealer['open_hour'], $dealer['close_hour']) }}</td>
            </tr>
        </table>
    </div>
</body>
</html>
