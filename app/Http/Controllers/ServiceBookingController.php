<?php

namespace App\Http\Controllers;

use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreServiceBookingRequest;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ServiceBookingCreatedNotification;
use App\Services\BookingSlotValidator;
use App\Services\TicketNumberGenerator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ServiceBookingController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private BookingSlotValidator $slotValidator,
        private TicketNumberGenerator $ticketGenerator,
    ) {}

    public function store(StoreServiceBookingRequest $request): JsonResponse|RedirectResponse
    {
        if (auth()->check()) {
            $this->authorize('create', Service::class);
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

        $serviceDateTime = Carbon::parse($validated['service_date']);
        $slotHour = isset($validated['slot_hour']) && (int) $validated['slot_hour'] > 0
            ? (int) $validated['slot_hour']
            : (int) $serviceDateTime->hour;

        $openHour = (int) Setting::get('booking.open_hour', 8);
        $closeHour = (int) Setting::get('booking.close_hour', 17);
        if ($closeHour < $openHour) {
            $openHour = 8;
            $closeHour = 17;
        }

        if ($slotHour < $openHour || $slotHour > $closeHour) {
            throw ValidationException::withMessages([
                'service_date' => 'Jam operasional servis adalah '.sprintf('%02d:00 - %02d:00 WIB.', $openHour, $closeHour),
            ]);
        }

        $cleanPlate = strtoupper(preg_replace('/\s+/', ' ', trim($validated['vehicle_plate_number'])));
        $serviceDateString = $serviceDateTime->toDateString();
        $slotLockKey = "service-booking-slot:{$serviceDateString}:{$slotHour}";

        // 2-5. Validasi kuota slot, anti double-booking, generate tiket, & insert dalam satu transaksi terkunci
        $service = Cache::lock($slotLockKey, 10)->block(5, function () use ($user, $validated, $cleanPlate, $serviceDateTime, $serviceDateString, $slotHour) {
            return DB::transaction(function () use ($user, $validated, $cleanPlate, $serviceDateTime, $serviceDateString, $slotHour) {
                if (! $this->slotValidator->isSlotAvailable($serviceDateString, $slotHour, true)) {
                    $maxPerSlot = $this->slotValidator->getMaxPerSlot();

                    throw ValidationException::withMessages([
                        'service_date' => 'Kuota servis untuk slot jam '.sprintf('%02d:00', $slotHour)." sudah penuh (maksimal {$maxPerSlot} kendaraan). Silakan pilih jam lain.",
                    ]);
                }

                if (! $this->slotValidator->isPlateAvailable($serviceDateString, $slotHour, $cleanPlate, true)) {
                    throw ValidationException::withMessages([
                        'vehicle_plate_number' => 'Kendaraan dengan nomor plat ini sudah terdaftar servis pada jam yang sama.',
                    ]);
                }

                $ticketNumber = $this->ticketGenerator->generate();

                return Service::create([
                    'ticket_number' => $ticketNumber,
                    'customer_id' => $user->id,
                    'vehicle_plate_number' => $cleanPlate,
                    'vehicle_model' => $validated['vehicle_model'],
                    'vehicle_year' => $validated['vehicle_year'],
                    'odometer_km' => $validated['odometer_km'],
                    'service_type' => $validated['service_type'],
                    'service_date' => $serviceDateTime,
                    'slot_hour' => $slotHour,
                    'complaint_notes' => $validated['complaint_notes'],
                    'status' => ServiceStatus::Pending,
                    'total_cost' => 0,
                ]);
            });
        });

        $ticketNumber = (string) $service->ticket_number;

        // 6. Notify Super Admins
        $superAdmins = User::where('role', UserRole::SuperAdmin)->where('is_active', true)->get();
        if ($superAdmins->isNotEmpty()) {
            Notification::send($superAdmins, new ServiceBookingCreatedNotification($service));
        }

        session()->forget('pending_service_booking');

        $message = "Booking servis berhasil! Nomor tiket: {$ticketNumber}";
        $receiptUrl = route('ticket.receipt', ['ticket' => $ticketNumber]);
        $pdfUrl = route('ticket.pdf', ['ticket' => $ticketNumber]);
        $summary = [
            'type' => 'service',
            'type_label' => 'Booking Servis Bengkel',
            'ticket_number' => $ticketNumber,
            'customer_name' => $user->name,
            'customer_phone' => $user->phone_number,
            'title' => $service->vehicle_model.' ('.$service->vehicle_year.')',
            'subtitle' => $service->service_type_label,
            'plate_number' => $service->vehicle_plate_number,
            'schedule_formatted' => $service->service_date->translatedFormat('d M Y').' • '.sprintf('%02d:00 WIB', (int) $service->slot_hour),
            'location' => (string) Setting::get('contact.address', 'Bengkel Resmi Dealer Pro (AUTO COMPANY)'),
            'status_label' => $service->status->label(),
            'receipt_url' => $receiptUrl,
            'pdf_url' => $pdfUrl,
        ];

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'type' => 'service',
                'ticket_number' => $ticketNumber,
                'message' => $message,
                'receipt_url' => $receiptUrl,
                'pdf_url' => $pdfUrl,
                'summary' => $summary,
                'data' => $service,
            ]);
        }

        return redirect()->back()
            ->with('success', $message)
            ->with('booking_ticket', $ticketNumber)
            ->with('booking_receipt', $summary);
    }
}
