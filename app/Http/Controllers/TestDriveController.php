<?php

namespace App\Http\Controllers;

use App\Enums\TestDriveStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreTestDriveRequest;
use App\Models\Promo;
use App\Models\TestDrive;
use App\Models\User;
use App\Notifications\TestDriveRequestedNotification;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TestDriveController extends Controller
{
    use AuthorizesRequests;

    public function store(StoreTestDriveRequest $request): JsonResponse|RedirectResponse
    {
        if (auth()->check()) {
            $this->authorize('create', TestDrive::class);
            /** @var User $authUser */
            $authUser = auth()->user();

            if ($authUser->isCustomer()) {
                $user = $authUser;
            } elseif (filled($request->input('customer_name'))) {
                $user = User::resolveGuestCustomer(
                    $request->input('customer_name'),
                    $request->input('customer_phone'),
                    $request->input('customer_email'),
                );
            } else {
                $user = $authUser;
            }
        } else {
            $user = User::resolveGuestCustomer(
                $request->input('customer_name'),
                $request->input('customer_phone'),
                $request->input('customer_email'),
            );
        }

        $validated = $request->validated();

        $rawPromoCode = strtoupper(trim((string) ($validated['promo_code'] ?? '')));

        // Round-robin sales assignment tanpa N+1 query
        $assignedSales = User::where('role', UserRole::Sales)
            ->where('is_active', true)
            ->withCount('assignedTestDrives')
            ->orderBy('assigned_test_drives_count')
            ->orderBy('id')
            ->first();

        $imagePath = null;
        if ($request->hasFile('driver_license_image')) {
            $imagePath = $request->file('driver_license_image')->store('licenses', 'local');
        }

        $baseNotes = trim((string) ($validated['notes'] ?? ''));

        /** @var array{testDrive: TestDrive, promo: Promo|null} $txResult */
        $txResult = DB::transaction(function () use ($user, $validated, $assignedSales, $imagePath, $baseNotes, $rawPromoCode): array {
            $appliedPromo = null;
            if ($rawPromoCode !== '') {
                $appliedPromo = Promo::active()
                    ->whereRaw('UPPER(code) = ?', [$rawPromoCode])
                    ->lockForUpdate()
                    ->first();

                if (! $appliedPromo) {
                    throw ValidationException::withMessages([
                        'promo_code' => 'Kode promo tidak ditemukan atau sudah berakhir.',
                    ]);
                }

                if ($appliedPromo->max_usage !== null && (int) $appliedPromo->used_count >= (int) $appliedPromo->max_usage) {
                    throw ValidationException::withMessages([
                        'promo_code' => 'Kuota penggunaan kode promo ini sudah habis.',
                    ]);
                }

                if ($appliedPromo->car_id !== null && (int) $appliedPromo->car_id !== (int) $validated['car_id']) {
                    throw ValidationException::withMessages([
                        'promo_code' => 'Kode promo ini tidak berlaku untuk unit mobil yang dipilih.',
                    ]);
                }

                $appliedPromo->increment('used_count');
            }

            $notes = $baseNotes;
            if ($appliedPromo) {
                $promoTag = "[Promo: {$appliedPromo->code} - {$appliedPromo->title}]";
                $notes = $notes !== '' ? $promoTag."\n".$notes : $promoTag;
            }

            $testDrive = TestDrive::create([
                'customer_id' => $user->id,
                'car_id' => $validated['car_id'],
                'sales_id' => $assignedSales?->id,
                'preferred_date' => $validated['preferred_date'],
                'driver_license_id' => $validated['driver_license_id'],
                'driver_license_image' => $imagePath,
                'pickup_location' => $validated['pickup_location'] ?? null,
                'status' => TestDriveStatus::Requested,
                'sales_notes' => $notes !== '' ? $notes : null,
            ]);

            return ['testDrive' => $testDrive, 'promo' => $appliedPromo];
        });

        $testDrive = $txResult['testDrive'];
        $appliedPromo = $txResult['promo'];

        $testDrive->loadMissing(['car', 'sales']);

        // Send notification to Sales
        if ($assignedSales) {
            $assignedSales->notify(new TestDriveRequestedNotification($testDrive));
        }

        session()->forget('pending_test_drive');

        $ticketNumber = (string) $testDrive->ticket_number;
        $message = "Pengajuan test drive terkirim! Nomor tiket Anda: {$ticketNumber}";
        $receiptUrl = route('ticket.receipt', ['ticket' => $ticketNumber]);
        $pdfUrl = route('ticket.pdf', ['ticket' => $ticketNumber]);
        $carLabel = $testDrive->car
            ? trim($testDrive->car->brand.' '.$testDrive->car->model_name.' ('.$testDrive->car->year.')')
            : 'Unit Showroom';

        $summary = [
            'type' => 'test_drive',
            'type_label' => 'Pengajuan Test Drive',
            'ticket_number' => $ticketNumber,
            'customer_name' => $user->name,
            'customer_phone' => $user->phone_number,
            'title' => $carLabel,
            'subtitle' => $appliedPromo ? "Promo {$appliedPromo->code} diterapkan" : 'Sesi Test Drive Showroom',
            'plate_number' => null,
            'schedule_formatted' => $testDrive->preferred_date->translatedFormat('d M Y • H:i').' WIB',
            'location' => $testDrive->pickup_location ?: 'Showroom Pusat Dealer Pro',
            'status_label' => $testDrive->status->label(),
            'promo_code' => $appliedPromo?->code,
            'sales_name' => $testDrive->sales !== null ? $testDrive->sales->name : 'Menunggu Konfirmasi Sales Executive',
            'receipt_url' => $receiptUrl,
            'pdf_url' => $pdfUrl,
        ];

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'type' => 'test_drive',
                'ticket_number' => $ticketNumber,
                'message' => $message,
                'receipt_url' => $receiptUrl,
                'pdf_url' => $pdfUrl,
                'summary' => $summary,
                'data' => $testDrive,
            ]);
        }

        return redirect()->back()
            ->with('success', $message)
            ->with('booking_ticket', $ticketNumber)
            ->with('booking_receipt', $summary);
    }

    /**
     * Tampilkan riwayat pengajuan test drive milik customer yang login.
     */
    public function myTestDrives(Request $request): View
    {
        $user = $request->user();

        $testDrives = TestDrive::where('customer_id', $user->id)
            ->with(['car' => fn ($q) => $q->withTrashed(), 'sales'])
            ->latest('preferred_date')
            ->paginate(10);

        return view('dashboard.test-drives.my', compact('testDrives'));
    }

    /**
     * Setujui pengajuan test drive oleh Sales atau Super Admin.
     */
    public function approve(Request $request, TestDrive $testDrive): JsonResponse|RedirectResponse
    {
        $this->authorize('approve', $testDrive);

        if (! $testDrive->status->canTransitionTo(TestDriveStatus::Approved)) {
            abort(422, 'Transisi status ke Disetujui tidak diizinkan untuk status saat ini.');
        }

        $validated = $request->validate([
            'sales_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updateData = [
            'status' => TestDriveStatus::Approved,
            'approved_at' => now(),
            'sales_notes' => $validated['sales_notes'] ?? $testDrive->sales_notes,
        ];
        if (auth()->user()?->isSales() && is_null($testDrive->sales_id)) {
            $updateData['sales_id'] = auth()->id();
        }
        $testDrive->update($updateData);

        $customerName = $testDrive->customer->name ?? 'Pelanggan';
        $message = "Test drive untuk {$customerName} berhasil disetujui.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'test_drive' => $testDrive->fresh(['car', 'customer', 'sales']),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Tolak pengajuan test drive dengan alasan penolakan.
     */
    public function reject(Request $request, TestDrive $testDrive): JsonResponse|RedirectResponse
    {
        $this->authorize('reject', $testDrive);

        if (! $testDrive->status->canTransitionTo(TestDriveStatus::Rejected)) {
            abort(422, 'Transisi status ke Ditolak tidak diizinkan untuk status saat ini.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan pengajuan test drive wajib diisi.',
        ]);

        $updateData = [
            'status' => TestDriveStatus::Rejected,
            'rejection_reason' => $validated['rejection_reason'],
        ];
        if (auth()->user()?->isSales() && is_null($testDrive->sales_id)) {
            $updateData['sales_id'] = auth()->id();
        }
        $testDrive->update($updateData);

        $customerName = $testDrive->customer->name ?? 'Pelanggan';
        $message = "Test drive untuk {$customerName} telah ditolak.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'test_drive' => $testDrive->fresh(['car', 'customer', 'sales']),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Tandai test drive telah selesai dilaksanakan oleh Sales atau Super Admin.
     */
    public function complete(Request $request, TestDrive $testDrive): JsonResponse|RedirectResponse
    {
        $this->authorize('complete', $testDrive);

        if (! $testDrive->status->canTransitionTo(TestDriveStatus::Completed)) {
            abort(422, 'Transisi status ke Selesai tidak diizinkan untuk status saat ini.');
        }

        $validated = $request->validate([
            'sales_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updateData = [
            'status' => TestDriveStatus::Completed,
            'completed_at' => now(),
            'sales_notes' => $validated['sales_notes'] ?? $testDrive->sales_notes,
        ];
        if (auth()->user()?->isSales() && is_null($testDrive->sales_id)) {
            $updateData['sales_id'] = auth()->id();
        }
        $testDrive->update($updateData);

        $customerName = $testDrive->customer->name ?? 'Pelanggan';
        $message = "Test drive untuk {$customerName} ditandai selesai.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'test_drive' => $testDrive->fresh(['car', 'customer', 'sales']),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Batalkan pengajuan test drive oleh Pelanggan pemilik pengajuan atau Super Admin.
     */
    public function cancel(Request $request, TestDrive $testDrive): JsonResponse|RedirectResponse
    {
        $this->authorize('cancel', $testDrive);

        if (! $testDrive->status->canTransitionTo(TestDriveStatus::Cancelled)) {
            abort(422, 'Pengajuan test drive pada status saat ini tidak dapat dibatalkan.');
        }

        $testDrive->update([
            'status' => TestDriveStatus::Cancelled,
        ]);

        $message = 'Pengajuan test drive berhasil dibatalkan.';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'test_drive' => $testDrive->fresh(['car', 'customer', 'sales']),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Akses dokumen foto SIM yang dilindungi hak akses.
     */
    public function viewLicense(TestDrive $testDrive): Response
    {
        $this->authorize('viewLicense', $testDrive);

        $path = str_replace('\\', '/', (string) $testDrive->driver_license_image);
        if (
            $path === ''
            || ! str_starts_with($path, 'licenses/')
            || str_contains($path, '..')
            || str_contains($path, "\0")
            || ! Storage::disk('local')->exists($path)
        ) {
            abort(404, 'Dokumen SIM tidak ditemukan.');
        }

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
