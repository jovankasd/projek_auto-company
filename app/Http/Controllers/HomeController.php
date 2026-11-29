<?php

namespace App\Http\Controllers;

use App\Enums\ServiceStatus;
use App\Enums\TestDriveStatus;
use App\Models\Car;
use App\Models\Promo;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\ServiceStatusLog;
use App\Models\Setting;
use App\Models\SparePart;
use App\Models\TestDrive;
use App\Models\User;
use App\Services\QrSvgGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class HomeController extends Controller
{
    public function index(): View
    {
        $cars = Cache::remember('showroom_cars', 300, function () {
            return Car::available()
                ->orderBy('sort_order')
                ->with(['promos' => fn ($q) => $q->active()])
                ->get();
        });

        $spareParts = SparePart::available()
            ->ordered()
            ->get();

        $promos = Promo::active()
            ->with('car')
            ->latest('starts_at')
            ->get();

        $pendingTestDrive = session('pending_test_drive');
        $pendingServiceBooking = session('pending_service_booking');

        return view('showroom.index', compact(
            'cars',
            'spareParts',
            'promos',
            'pendingTestDrive',
            'pendingServiceBooking'
        ));
    }

    public function privacyPolicy(): View
    {
        return view('pages.privacy-policy');
    }

    public function termsOfService(): View
    {
        return view('pages.terms-of-service');
    }

    public function showCar(Car $car): View
    {
        if (! $car->is_available) {
            abort(404);
        }

        Car::whereKey($car->id)->increment('view_count');

        $car->loadMissing([
            'promos' => fn ($q) => $q->active(),
        ]);

        $relatedCars = Car::available()
            ->where('id', '!=', $car->id)
            ->ordered()
            ->take(3)
            ->get();

        $pendingTestDrive = session('pending_test_drive');
        $pendingServiceBooking = session('pending_service_booking');

        return view('cars.show', compact('car', 'relatedCars', 'pendingTestDrive', 'pendingServiceBooking'));
    }

    /**
     * Fallback media server untuk berkas public disk apabila symlink public/storage belum aktif.
     */
    public function servePublicMedia(string $path): BinaryFileResponse
    {
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        if ($normalized === '' || str_contains($normalized, '..') || str_contains($normalized, "\0")) {
            abort(404);
        }

        $allowedPrefixes = ['cars/', 'spare-parts/', 'promos/'];
        $matchedPrefix = null;
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                $matchedPrefix = $prefix;
                break;
            }
        }

        if ($matchedPrefix === null) {
            abort(404);
        }

        $allowedBaseDir = realpath(storage_path('app/public/'.rtrim($matchedPrefix, '/')));
        $fullPath = realpath(storage_path('app/public/'.$normalized));

        if (
            ! $allowedBaseDir
            || ! $fullPath
            || ! str_starts_with($fullPath, $allowedBaseDir.DIRECTORY_SEPARATOR)
            || ! is_file($fullPath)
        ) {
            abort(404);
        }

        $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $allowedExtensions = ['webp', 'png', 'jpg', 'jpeg', 'svg'];
        if (! in_array($extension, $allowedExtensions, true)) {
            abort(404);
        }

        $headers = [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($extension === 'svg') {
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        $response = response()->file($fullPath, $headers);
        $response->setAutoEtag();

        return $response;
    }

    public function contact(): View
    {
        return view('contact.index');
    }

    public function storeContact(Request $request): JsonResponse|RedirectResponse
    {
        // Anti-bot honeypot check
        if (! empty($request->input('website_url'))) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pesan Anda berhasil dikirim. Tim kami akan segera menghubungi Anda.',
                ]);
            }

            return back()->with('success', 'Pesan Anda berhasil dikirim. Tim kami akan segera menghubungi Anda.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'min:9', 'max:30'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'phone.required' => 'Nomor telepon/WhatsApp wajib diisi.',
            'phone.min' => 'Nomor telepon minimal 9 digit.',
            'subject.required' => 'Subjek/topik konsultasi wajib dipilih.',
            'message.required' => 'Pesan atau kebutuhan wajib diisi.',
            'message.min' => 'Pesan minimal berisi 10 karakter.',
        ]);

        Log::info('Inquiry kontak pelanggan diterima', [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'subject' => $validated['subject'],
        ]);

        $message = 'Pesan Anda berhasil dikirim. Tim konsultan Dealer Pro (AUTO COMPANY) akan segera menghubungi Anda.';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function trackTicket(Request $request): JsonResponse
    {
        $ticket = strtoupper(trim((string) $request->query('ticket', '')));

        if ($ticket === '') {
            return response()->json([
                'found' => false,
                'message' => 'Masukkan nomor tiket terlebih dahulu (contoh: SRV-20261115-0001 atau TD-20261115-0001).',
            ], 422);
        }

        $service = Service::where('ticket_number', $ticket)
            ->with(['customer', 'mechanic', 'items', 'statusLogs'])
            ->first();

        if ($service) {
            return response()->json([
                'found' => true,
                'type' => 'service',
                'ticket_number' => $service->ticket_number,
                'customer_name' => $service->customer->name ?? 'Pelanggan Showroom',
                'vehicle_model' => $service->vehicle_model.' ('.$service->vehicle_year.')',
                'vehicle_plate_number' => $service->vehicle_plate_number,
                'service_type_label' => $service->service_type_label,
                'service_date_formatted' => $service->service_date->translatedFormat('d M Y').' • '.sprintf('%02d:00 WIB', (int) $service->slot_hour),
                'status' => $service->status->value,
                'status_label' => $service->status->label(),
                'progress_percent' => $service->progressPercent(),
                'mechanic_name' => $service->mechanic->name ?? 'Menunggu Penugasan Teknisi',
                'complaint_notes' => $service->complaint_notes,
                'mechanic_notes' => $service->mechanic_notes,
                'recommendation' => $service->recommendation,
                'cancellation_reason' => $service->cancellation_reason,
                'total_cost_formatted' => 'Rp '.number_format((float) $service->total_cost, 0, ',', '.'),
                'receipt_url' => route('ticket.receipt', ['ticket' => $service->ticket_number]),
                'pdf_url' => route('ticket.pdf', ['ticket' => $service->ticket_number]),
                'created_at_formatted' => $service->created_at?->translatedFormat('d M Y, H:i').' WIB',
                'items' => $service->items->toBase()->map(fn (ServiceItem $item): array => [
                    'name' => $item->name,
                    'type' => $item->item_type instanceof \BackedEnum ? $item->item_type->value : (string) $item->item_type,
                    'quantity' => $item->quantity,
                    'subtotal_formatted' => 'Rp '.number_format((float) $item->subtotal, 0, ',', '.'),
                ])->values(),
                'logs' => $service->statusLogs->toBase()->map(fn (ServiceStatusLog $log): array => [
                    'to_status_label' => ServiceStatus::tryFrom((string) $log->to_status)?->label() ?? (string) $log->to_status,
                    'notes' => $log->notes,
                    'created_at' => $log->created_at?->format('d M Y, H:i'),
                ])->values(),
            ]);
        }

        $testDrive = TestDrive::where('ticket_number', $ticket)
            ->with(['customer', 'car' => fn ($q) => $q->withTrashed(), 'sales'])
            ->first();

        if ($testDrive) {
            $carName = $testDrive->car
                ? trim($testDrive->car->brand.' '.$testDrive->car->model_name.' ('.$testDrive->car->year.')')
                : 'Unit Showroom';

            return response()->json([
                'found' => true,
                'type' => 'test_drive',
                'ticket_number' => $testDrive->ticket_number,
                'customer_name' => $testDrive->customer->name ?? 'Pelanggan Showroom',
                'car_name' => $carName,
                'preferred_date_formatted' => $testDrive->preferred_date->translatedFormat('d M Y • H:i').' WIB',
                'pickup_location' => $testDrive->pickup_location ?: 'Showroom Pusat Dealer Pro',
                'status' => $testDrive->status->value,
                'status_label' => $testDrive->status->label(),
                'progress_percent' => match ($testDrive->status) {
                    TestDriveStatus::Requested => 35,
                    TestDriveStatus::Approved => 75,
                    TestDriveStatus::Completed => 100,
                    TestDriveStatus::Rejected, TestDriveStatus::Cancelled => 0,
                },
                'sales_name' => $testDrive->sales->name ?? 'Menunggu Konfirmasi Sales Executive',
                'sales_phone' => $testDrive->sales?->phone_number,
                'sales_notes' => $testDrive->sales_notes,
                'rejection_reason' => $testDrive->rejection_reason,
                'receipt_url' => route('ticket.receipt', ['ticket' => (string) $testDrive->ticket_number]),
                'pdf_url' => route('ticket.pdf', ['ticket' => (string) $testDrive->ticket_number]),
                'created_at_formatted' => $testDrive->created_at?->translatedFormat('d M Y, H:i').' WIB',
            ]);
        }

        return response()->json([
            'found' => false,
            'message' => 'Nomor tiket tidak ditemukan. Pastikan format nomor tiket benar (contoh: SRV-20261115-0001 atau TD-20261115-0001).',
        ], 404);
    }

    /**
     * Fitur "Lupa Nomor Tiket?" — cari riwayat tiket berdasarkan nomor HP/WhatsApp (dan opsional plat nomor).
     */
    public function findTickets(Request $request): JsonResponse
    {
        $rawPhone = (string) $request->query('phone', '');
        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
        $plateFilter = strtoupper(preg_replace('/\s+/', '', (string) $request->query('plate', '')) ?? '');

        if (strlen($digits) < 8) {
            return response()->json([
                'found' => false,
                'tickets' => [],
                'message' => 'Masukkan minimal 8 digit nomor WhatsApp/HP yang digunakan saat mendaftar.',
            ], 422);
        }

        // Normalisasi awalan 08 / 628 agar pencarian fleksibel
        $coreDigits = str_starts_with($digits, '62')
            ? substr($digits, 2)
            : (str_starts_with($digits, '0') ? substr($digits, 1) : $digits);

        $phoneVariants = array_values(array_unique(array_filter([
            $digits,
            '0'.$coreDigits,
            '62'.$coreDigits,
            '+62'.$coreDigits,
        ])));

        $matchingCustomerIds = User::query()
            ->whereNotNull('phone_number')
            ->whereIn('phone_number', $phoneVariants)
            ->pluck('id');

        if ($matchingCustomerIds->isEmpty()) {
            return response()->json([
                'found' => false,
                'tickets' => [],
                'message' => 'Tidak ditemukan reservasi dengan nomor HP tersebut. Periksa kembali nomor yang Anda gunakan.',
            ]);
        }

        $services = Service::whereIn('customer_id', $matchingCustomerIds)
            ->with('customer')
            ->latest('created_at')
            ->take(10)
            ->get()
            ->filter(function (Service $srv) use ($plateFilter): bool {
                if ($plateFilter === '') {
                    return true;
                }
                $srvPlate = strtoupper(preg_replace('/\s+/', '', $srv->vehicle_plate_number) ?? '');

                return str_contains($srvPlate, $plateFilter);
            })
            ->map(fn (Service $srv): array => [
                'type' => 'service',
                'type_label' => 'Booking Servis',
                'ticket_number' => $srv->ticket_number,
                'customer_name_masked' => self::maskName($srv->customer->name ?? 'Pelanggan'),
                'title' => $srv->vehicle_model.' ('.$srv->vehicle_plate_number.')',
                'schedule_formatted' => $srv->service_date->translatedFormat('d M Y').' • '.sprintf('%02d:00 WIB', (int) $srv->slot_hour),
                'status_label' => $srv->status->label(),
                'receipt_url' => route('ticket.receipt', ['ticket' => $srv->ticket_number]),
                'pdf_url' => route('ticket.pdf', ['ticket' => $srv->ticket_number]),
                'created_at_ts' => $srv->created_at !== null ? $srv->created_at->timestamp : 0,
            ]);

        $testDrives = collect();
        if ($plateFilter === '') {
            $testDrives = TestDrive::whereIn('customer_id', $matchingCustomerIds)
                ->with(['customer', 'car' => fn ($q) => $q->withTrashed()])
                ->latest('created_at')
                ->take(10)
                ->get()
                ->map(fn (TestDrive $td): array => [
                    'type' => 'test_drive',
                    'type_label' => 'Test Drive',
                    'ticket_number' => (string) $td->ticket_number,
                    'customer_name_masked' => self::maskName($td->customer->name ?? 'Pelanggan'),
                    'title' => $td->car
                        ? trim($td->car->brand.' '.$td->car->model_name.' ('.$td->car->year.')')
                        : 'Unit Showroom',
                    'schedule_formatted' => $td->preferred_date->translatedFormat('d M Y • H:i').' WIB',
                    'status_label' => $td->status->label(),
                    'receipt_url' => route('ticket.receipt', ['ticket' => (string) $td->ticket_number]),
                    'pdf_url' => route('ticket.pdf', ['ticket' => (string) $td->ticket_number]),
                    'created_at_ts' => $td->created_at !== null ? $td->created_at->timestamp : 0,
                ]);
        }

        $tickets = $services->concat($testDrives)
            ->sortByDesc('created_at_ts')
            ->take(10)
            ->map(function (array $row): array {
                unset($row['created_at_ts']);

                return $row;
            })
            ->values();

        if ($tickets->isEmpty()) {
            return response()->json([
                'found' => false,
                'tickets' => [],
                'message' => 'Tidak ditemukan tiket yang cocok dengan kriteria pencarian tersebut.',
            ]);
        }

        return response()->json([
            'found' => true,
            'tickets' => $tickets,
            'message' => 'Ditemukan '.$tickets->count().' tiket reservasi.',
        ]);
    }

    /**
     * Halaman E-Ticket / Bukti Reservasi resmi yang siap cetak (Print & QR Code).
     */
    public function ticketReceipt(string $ticket): Response
    {
        $data = $this->resolveTicketViewData($ticket, includePdfAssets: false);

        return response()
            ->view('tickets.receipt', $data)
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * Unduh Bukti Reservasi / E-Ticket dalam format PDF (DomPDF).
     */
    public function ticketPdf(string $ticket): Response
    {
        $data = $this->resolveTicketViewData($ticket, includePdfAssets: true);
        $cleanFilename = preg_replace('/[^A-Za-z0-9\-]/', '', $data['ticketNumber']) ?: 'TIKET';

        $pdf = Pdf::loadView('tickets.receipt-pdf', $data)
            ->setPaper('a4', 'portrait');

        $response = $pdf->download("E-Ticket-{$cleanFilename}.pdf");
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveTicketViewData(string $ticket, bool $includePdfAssets = false): array
    {
        $cleanTicket = strtoupper(trim($ticket));

        $dealerInfo = [
            'name' => (string) Setting::get('seo.site_name', 'Dealer Pro (AUTO COMPANY)'),
            'tagline' => (string) Setting::get('seo.tagline', 'Showroom Otomotif & Bengkel Resmi'),
            'address' => (string) Setting::get('contact.address', 'Jl. Sudirman No. 88, Jakarta Selatan 12190'),
            'phone' => (string) Setting::get('contact.whatsapp', config('services.whatsapp.contact', '6281234567890')),
            'email' => (string) Setting::get('contact.email', 'info@autocompany.id'),
            'open_hour' => (int) Setting::get('booking.open_hour', 8),
            'close_hour' => (int) Setting::get('booking.close_hour', 17),
        ];

        $logoDataUri = null;
        if ($includePdfAssets) {
            $logoPath = public_path('images/logo.jpg');
            $logoDataUri = is_file($logoPath)
                ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logoPath))
                : null;
        }

        /** @var User|null $viewer */
        $viewer = auth()->user();

        $service = Service::where('ticket_number', $cleanTicket)
            ->with(['customer', 'mechanic', 'items', 'statusLogs'])
            ->first();

        if ($service) {
            $receiptUrl = route('ticket.receipt', ['ticket' => $service->ticket_number]);
            $canViewFullPii = $viewer !== null && (! $viewer->isCustomer() || $viewer->id === $service->customer_id);
            $rawPhone = $service->customer?->phone_number;

            return [
                'type' => 'service',
                'ticketNumber' => $service->ticket_number,
                'service' => $service,
                'testDrive' => null,
                'dealer' => $dealerInfo,
                'canViewFullPii' => $canViewFullPii,
                'displayCustomerPhone' => $canViewFullPii
                    ? ($rawPhone ?: '-')
                    : self::maskSensitiveDigits($rawPhone),
                'displayDriverLicenseId' => '-',
                'logoDataUri' => $logoDataUri,
                'receiptUrl' => $receiptUrl,
                'pdfUrl' => route('ticket.pdf', ['ticket' => $service->ticket_number]),
                'qrSvg' => $includePdfAssets ? '' : QrSvgGenerator::svg($receiptUrl, 132),
                'qrDataUri' => $includePdfAssets ? QrSvgGenerator::dataUri($receiptUrl, 128) : '',
            ];
        }

        $testDrive = TestDrive::where('ticket_number', $cleanTicket)
            ->with(['customer', 'car' => fn ($q) => $q->withTrashed(), 'sales'])
            ->first();

        if ($testDrive) {
            $ticketCode = (string) $testDrive->ticket_number;
            $receiptUrl = route('ticket.receipt', ['ticket' => $ticketCode]);
            $canViewFullPii = $viewer !== null && (! $viewer->isCustomer() || $viewer->id === $testDrive->customer_id);
            $rawPhone = $testDrive->customer?->phone_number;
            $rawSim = $testDrive->driver_license_id;

            return [
                'type' => 'test_drive',
                'ticketNumber' => $ticketCode,
                'service' => null,
                'testDrive' => $testDrive,
                'dealer' => $dealerInfo,
                'canViewFullPii' => $canViewFullPii,
                'displayCustomerPhone' => $canViewFullPii
                    ? ($rawPhone ?: '-')
                    : self::maskSensitiveDigits($rawPhone),
                'displayDriverLicenseId' => $canViewFullPii
                    ? ($rawSim ?: '-')
                    : self::maskSensitiveDigits($rawSim),
                'logoDataUri' => $logoDataUri,
                'receiptUrl' => $receiptUrl,
                'pdfUrl' => route('ticket.pdf', ['ticket' => $ticketCode]),
                'qrSvg' => $includePdfAssets ? '' : QrSvgGenerator::svg($receiptUrl, 132),
                'qrDataUri' => $includePdfAssets ? QrSvgGenerator::dataUri($receiptUrl, 128) : '',
            ];
        }

        abort(404, 'Nomor tiket reservasi tidak ditemukan.');
    }

    private static function maskSensitiveDigits(?string $value): string
    {
        $clean = trim((string) $value);
        if ($clean === '') {
            return '-';
        }

        $len = strlen($clean);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        if ($len <= 8) {
            return substr($clean, 0, 2).str_repeat('*', $len - 4).substr($clean, -2);
        }

        return substr($clean, 0, 3).str_repeat('*', $len - 7).substr($clean, -4);
    }

    private static function maskName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $masked = [];

        foreach ($parts as $part) {
            $len = mb_strlen($part);
            if ($len <= 2) {
                $masked[] = mb_substr($part, 0, 1).'*';
            } else {
                $masked[] = mb_substr($part, 0, 2).str_repeat('*', min(4, $len - 2));
            }
        }

        return implode(' ', $masked) ?: 'Pelanggan';
    }
}
