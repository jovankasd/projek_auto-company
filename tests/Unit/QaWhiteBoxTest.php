<?php

use App\Enums\CarCategory;
use App\Enums\ServiceStatus;
use App\Enums\TestDriveStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreServiceBookingRequest;
use App\Models\Car;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TestDrive;
use App\Models\User;
use App\Policies\ServicePolicy;
use App\Services\BookingSlotValidator;
use App\Services\CarSlugGenerator;
use App\Services\QrSvgGenerator;
use App\Services\TicketNumberGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * White-Box QA Suite — 7 Test Case (Basis Path / CFG & Branch Coverage)
 * Penanggung Jawab: Raden Arya Aditya Rahmad (231011401109)
 */
test('TC-WB-CFG-01 [Positif] Basis Path BookingSlotValidator::getRemainingQuota dan isSlotAvailable', function () {
    Setting::set('booking.max_per_slot', 3, 'booking', 'integer');

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $date = Carbon::tomorrow()->toDateString();
    $validator = app(BookingSlotValidator::class);

    foreach ([
        'B 1001 AA' => ServiceStatus::Pending,
        'B 1002 BB' => ServiceStatus::Confirmed,
        'B 1003 CC' => ServiceStatus::Cancelled,
    ] as $plate => $status) {
        Service::create([
            'ticket_number' => 'SRV-WB-'.substr(md5($plate), 0, 6),
            'customer_id' => $customer->id,
            'vehicle_plate_number' => $plate,
            'vehicle_model' => 'Toyota Alphard',
            'vehicle_year' => 2024,
            'odometer_km' => 10000,
            'service_type' => 'regular',
            'service_date' => $date.' 10:00:00',
            'slot_hour' => 10,
            'complaint_notes' => 'Pengecekan kuota slot servis berkala.',
            'status' => $status,
            'total_cost' => 0,
        ]);
    }

    // Jalur 1 & 2: 2 aktif + 1 cancelled terhadap batas 3 -> sisa kuota 1 (slot tersedia)
    expect($validator->getRemainingQuota($date, 10))->toBe(1)
        ->and($validator->isSlotAvailable($date, 10))->toBeTrue();

    // Jalur 3: Tambah tiket aktif ke-3 -> sisa kuota 0 (slot penuh)
    Service::create([
        'ticket_number' => 'SRV-WB-FULL03',
        'customer_id' => $customer->id,
        'vehicle_plate_number' => 'B 1004 DD',
        'vehicle_model' => 'Ford Mustang GT',
        'vehicle_year' => 2024,
        'odometer_km' => 5000,
        'service_type' => 'inspection',
        'service_date' => $date.' 10:00:00',
        'slot_hour' => 10,
        'complaint_notes' => 'Inspeksi penuh sistem pengereman.',
        'status' => ServiceStatus::InProgress,
        'total_cost' => 0,
    ]);

    expect($validator->getRemainingQuota($date, 10))->toBe(0)
        ->and($validator->isSlotAvailable($date, 10))->toBeFalse();
});

test('TC-WB-CFG-02 [Positif] Basis Path TicketNumberGenerator::generateWithPrefix untuk SRV-, TD-, withTrashed, dan batas retry', function () {
    $generator = app(TicketNumberGenerator::class);
    $today = Carbon::now()->format('Ymd');
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    // Prefix SRV-: jalur else ($lastTicket === null) -> 0001
    $firstServiceTicket = $generator->generate();
    expect($firstServiceTicket)->toBe("SRV-{$today}-0001");

    $service = Service::create([
        'ticket_number' => $firstServiceTicket,
        'customer_id' => $customer->id,
        'vehicle_plate_number' => 'B 2001 WB',
        'vehicle_model' => 'Porsche 911 Turbo S (992)',
        'vehicle_year' => 2026,
        'odometer_km' => 8000,
        'service_type' => 'regular',
        'service_date' => Carbon::tomorrow(),
        'slot_hour' => 9,
        'complaint_notes' => 'Uji inkremen nomor tiket servis harian.',
        'status' => ServiceStatus::Pending,
        'total_cost' => 0,
    ]);
    $service->delete(); // soft-delete harus tetap terbaca oleh withTrashed()

    expect($generator->generate())->toBe("SRV-{$today}-0002");

    // Prefix TD-: jalur else ($lastTicket === null) -> 0001 dan soft-delete -> 0002
    $car = Car::create([
        'slug' => 'tesla-model-3-wb-02',
        'brand' => 'Tesla',
        'model_name' => 'Model 3',
        'year' => 2024,
        'category' => CarCategory::EV,
        'color_name' => 'Pearl White',
        'color_hex' => '#F8FAFC',
        'price' => 820000000,
        'engine_specs' => ['power' => '358 HP'],
        'is_available' => true,
        'sort_order' => 1,
    ]);

    $firstTdTicket = $generator->generateTestDrive();
    expect($firstTdTicket)->toBe("TD-{$today}-0001");

    $testDrive = TestDrive::create([
        'ticket_number' => $firstTdTicket,
        'customer_id' => $customer->id,
        'car_id' => $car->id,
        'preferred_date' => Carbon::tomorrow()->setTime(10, 0),
        'driver_license_id' => 'SIM-WB-0001',
        'status' => TestDriveStatus::Requested,
    ]);
    $testDrive->delete();

    expect($generator->generateTestDrive())->toBe("TD-{$today}-0002");

    // Jalur keluar loop while ($attempt < $maxRetries) -> RuntimeException
    expect(fn () => $generator->generate(0))
        ->toThrow(RuntimeException::class, 'Gagal generate nomor tiket setelah 0 percobaan.')
        ->and(fn () => $generator->generateTestDrive(0))
        ->toThrow(RuntimeException::class, 'Gagal generate nomor tiket setelah 0 percobaan.');
});

test('TC-WB-CFG-03 [Positif] Basis Path CarSlugGenerator::generate dan generateForUpdate', function () {
    $generator = app(CarSlugGenerator::class);

    // Jalur 1: tanpa kolisi
    expect($generator->generate('Ford', 'Mustang GT', 2024))->toBe('ford-mustang-gt-2024');

    $car1 = Car::create([
        'slug' => 'ford-mustang-gt-2024',
        'brand' => 'Ford',
        'model_name' => 'Mustang GT',
        'year' => 2024,
        'category' => CarCategory::Sports,
        'color_name' => 'Race Red',
        'color_hex' => '#C41E3A',
        'price' => 980000000,
        'engine_specs' => ['power' => '450 HP'],
        'is_available' => true,
        'sort_order' => 1,
    ]);
    $car1->delete(); // soft-delete harus tetap terdeteksi via withTrashed()

    // Jalur 2: loop kolisi menghasilkan suffix -1
    expect($generator->generate('Ford', 'Mustang GT', 2024))->toBe('ford-mustang-gt-2024-1');

    // Jalur 3: filter excludeId pada generateForUpdate tidak membentur diri sendiri
    $car2 = Car::create([
        'slug' => 'toyota-alphard-2025',
        'brand' => 'Toyota',
        'model_name' => 'Alphard',
        'year' => 2025,
        'category' => CarCategory::MPV,
        'color_name' => 'Pearl White',
        'color_hex' => '#F8FAFC',
        'price' => 1450000000,
        'engine_specs' => ['power' => '248 HP'],
        'is_available' => true,
        'sort_order' => 2,
    ]);

    expect($generator->generateForUpdate('Toyota', 'Alphard', 2025, $car2->id))
        ->toBe('toyota-alphard-2025');
});

test('TC-WB-BC-01 [Negatif] Branch Coverage ServiceStatus dan TestDriveStatus canTransitionTo', function () {
    // Cabang transisi sah ServiceStatus (true)
    expect(ServiceStatus::Pending->canTransitionTo(ServiceStatus::Confirmed))->toBeTrue()
        ->and(ServiceStatus::Pending->canTransitionTo(ServiceStatus::Cancelled))->toBeTrue()
        ->and(ServiceStatus::Confirmed->canTransitionTo(ServiceStatus::InProgress))->toBeTrue()
        ->and(ServiceStatus::Confirmed->canTransitionTo(ServiceStatus::Cancelled))->toBeTrue()
        ->and(ServiceStatus::InProgress->canTransitionTo(ServiceStatus::Completed))->toBeTrue();

    // Seluruh cabang ilegal & status terminal ServiceStatus (false)
    expect(ServiceStatus::Pending->canTransitionTo(ServiceStatus::InProgress))->toBeFalse()
        ->and(ServiceStatus::Pending->canTransitionTo(ServiceStatus::Completed))->toBeFalse()
        ->and(ServiceStatus::Confirmed->canTransitionTo(ServiceStatus::Pending))->toBeFalse()
        ->and(ServiceStatus::Confirmed->canTransitionTo(ServiceStatus::Completed))->toBeFalse()
        ->and(ServiceStatus::InProgress->canTransitionTo(ServiceStatus::Cancelled))->toBeFalse()
        ->and(ServiceStatus::InProgress->canTransitionTo(ServiceStatus::Confirmed))->toBeFalse()
        ->and(ServiceStatus::Completed->allowedTransitions())->toBe([])
        ->and(ServiceStatus::Completed->canTransitionTo(ServiceStatus::Pending))->toBeFalse()
        ->and(ServiceStatus::Cancelled->allowedTransitions())->toBe([])
        ->and(ServiceStatus::Cancelled->canTransitionTo(ServiceStatus::Confirmed))->toBeFalse();

    // Cabang transisi sah TestDriveStatus (true)
    expect(TestDriveStatus::Requested->canTransitionTo(TestDriveStatus::Approved))->toBeTrue()
        ->and(TestDriveStatus::Requested->canTransitionTo(TestDriveStatus::Rejected))->toBeTrue()
        ->and(TestDriveStatus::Requested->canTransitionTo(TestDriveStatus::Cancelled))->toBeTrue()
        ->and(TestDriveStatus::Approved->canTransitionTo(TestDriveStatus::Completed))->toBeTrue()
        ->and(TestDriveStatus::Approved->canTransitionTo(TestDriveStatus::Cancelled))->toBeTrue();

    // Seluruh cabang ilegal & status terminal TestDriveStatus (false)
    expect(TestDriveStatus::Requested->canTransitionTo(TestDriveStatus::Completed))->toBeFalse()
        ->and(TestDriveStatus::Approved->canTransitionTo(TestDriveStatus::Requested))->toBeFalse()
        ->and(TestDriveStatus::Approved->canTransitionTo(TestDriveStatus::Rejected))->toBeFalse()
        ->and(TestDriveStatus::Completed->allowedTransitions())->toBe([])
        ->and(TestDriveStatus::Completed->canTransitionTo(TestDriveStatus::Requested))->toBeFalse()
        ->and(TestDriveStatus::Rejected->allowedTransitions())->toBe([])
        ->and(TestDriveStatus::Rejected->canTransitionTo(TestDriveStatus::Approved))->toBeFalse()
        ->and(TestDriveStatus::Cancelled->allowedTransitions())->toBe([])
        ->and(TestDriveStatus::Cancelled->canTransitionTo(TestDriveStatus::Approved))->toBeFalse();
});

test('TC-WB-BC-02 [Negatif] Branch Coverage isPlateAvailable dan isolasi User::resolveGuestCustomer terhadap akun staf', function () {
    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $date = Carbon::tomorrow()->toDateString();
    $validator = app(BookingSlotValidator::class);

    $service = Service::create([
        'ticket_number' => 'SRV-WB-PLT01',
        'customer_id' => $customer->id,
        'vehicle_plate_number' => 'B 1234 XYZ',
        'vehicle_model' => 'Tesla Model 3',
        'vehicle_year' => 2024,
        'odometer_km' => 3200,
        'service_type' => 'inspection',
        'service_date' => $date.' 11:00:00',
        'slot_hour' => 11,
        'complaint_notes' => 'Uji deteksi bentrok plat nomor pada slot jam sama.',
        'status' => ServiceStatus::Pending,
        'total_cost' => 0,
    ]);

    // Branch strtoupper() + reset pasca status cancelled
    expect($validator->isPlateAvailable($date, 11, 'b 1234 xyz'))->toBeFalse()
        ->and($validator->isPlateAvailable($date, 12, 'b 1234 xyz'))->toBeTrue();

    $service->update(['status' => ServiceStatus::Cancelled]);
    expect($validator->isPlateAvailable($date, 11, 'b 1234 xyz'))->toBeTrue();

    // Branch isolasi akun staf aktif: resolveGuestCustomer tidak boleh membajak akun Sales aktif
    $activeStaff = User::factory()->create([
        'email' => 'sales.aktif@autocompany.id',
        'role' => UserRole::Sales,
        'is_active' => true,
    ]);

    $guestFromActiveStaffEmail = User::resolveGuestCustomer('Tamu Uji', '081277770001', 'SALES.AKTIF@autocompany.id');
    expect($guestFromActiveStaffEmail->id)->not->toBe($activeStaff->id)
        ->and($guestFromActiveStaffEmail->role)->toBe(UserRole::Customer)
        ->and($guestFromActiveStaffEmail->is_active)->toBeFalse()
        ->and($guestFromActiveStaffEmail->isGeneratedGuestEmail())->toBeTrue()
        ->and($activeStaff->fresh()->role)->toBe(UserRole::Sales)
        ->and($activeStaff->fresh()->is_active)->toBeTrue();

    // Branch isolasi akun staf soft-deleted: resolveGuestCustomer tidak boleh memulihkan/mengaktifkan staf terhapus
    $deletedStaff = User::factory()->create([
        'email' => 'teknisi.nonaktif@autocompany.id',
        'role' => UserRole::Mekanik,
        'is_active' => false,
    ]);
    $deletedStaff->delete();

    $guestFromDeletedStaffEmail = User::resolveGuestCustomer('Tamu Uji 2', '081277770002', 'teknisi.nonaktif@autocompany.id');
    expect($guestFromDeletedStaffEmail->id)->not->toBe($deletedStaff->id)
        ->and($guestFromDeletedStaffEmail->role)->toBe(UserRole::Customer)
        ->and($guestFromDeletedStaffEmail->is_active)->toBeFalse()
        ->and($guestFromDeletedStaffEmail->isGeneratedGuestEmail())->toBeTrue()
        ->and(User::withTrashed()->find($deletedStaff->id)?->trashed())->toBeTrue();

    // Branch isolasi customer soft-deleted (hardening F-02): tidak boleh memulihkan akun terhapus, buat entitas tamu baru
    $deletedCustomer = User::factory()->create([
        'email' => 'pelanggan.lama@example.com',
        'role' => UserRole::Customer,
        'is_active' => false,
    ]);
    $deletedCustomer->delete();

    $isolatedCustomer = User::resolveGuestCustomer('Pelanggan Lama', '081277770003', 'pelanggan.lama@example.com');
    expect($isolatedCustomer->id)->not->toBe($deletedCustomer->id)
        ->and($isolatedCustomer->is_active)->toBeFalse()
        ->and($isolatedCustomer->isGeneratedGuestEmail())->toBeTrue()
        ->and(User::withTrashed()->find($deletedCustomer->id)?->trashed())->toBeTrue();
});

test('TC-WB-BC-03 [Positif] Branch Coverage QrSvgGenerator::svg untuk versi QR 1-6 dan fallback pemotongan payload > 134 byte', function () {
    // Setiap versi 1..6 memiliki ukuran matriks (21, 25, 29, 33, 37, 41) + quiet zone 8 -> viewBox (29..49)
    $versionSamples = [
        1 => ['len' => 15, 'viewBox' => '0 0 29 29'],
        2 => ['len' => 28, 'viewBox' => '0 0 33 33'],
        3 => ['len' => 48, 'viewBox' => '0 0 37 37'],
        4 => ['len' => 70, 'viewBox' => '0 0 41 41'],
        5 => ['len' => 98, 'viewBox' => '0 0 45 45'],
        6 => ['len' => 130, 'viewBox' => '0 0 49 49'],
    ];

    foreach ($versionSamples as $spec) {
        $payload = str_repeat('Q', $spec['len']);
        $svg = QrSvgGenerator::svg($payload, 148);

        expect($svg)->toStartWith('<svg xmlns="http://www.w3.org/2000/svg"')
            ->and($svg)->toContain('viewBox="'.$spec['viewBox'].'"')
            ->and($svg)->toContain('<path d="M')
            ->and($svg)->toEndWith('</svg>');
    }

    // Cabang fallback ($version === null): payload > 134 byte dipotong ke 134 byte pada Versi 6
    $longPayload = 'https://dealerpro.autocompany.id/tiket/TD-20261124-0001/bukti?ref='.str_repeat('X', 150);
    $fallbackSvg = QrSvgGenerator::svg($longPayload, 132);
    $exact134Svg = QrSvgGenerator::svg(substr($longPayload, 0, 134), 132);

    expect(strlen($longPayload))->toBeGreaterThan(134)
        ->and($fallbackSvg)->toContain('viewBox="0 0 49 49"')
        ->and($fallbackSvg)->toBe($exact134Svg);

    // Pastikan helper dataUri() menghasilkan base64 SVG valid tanpa ekstensi GD
    $dataUri = QrSvgGenerator::dataUri('https://dealerpro.autocompany.id/tiket/SRV-20261124-0001/bukti', 128);
    expect($dataUri)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($dataUri, strlen('data:image/svg+xml;base64,')), true))->toContain('<svg ');
});

test('TC-WB-BC-04 [Negatif] Branch Coverage ServicePolicy view dan cancel, memoisasi Setting::get/set, serta batas slot jam lampau', function () {
    $policy = app(ServicePolicy::class);

    $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $owner = User::factory()->create(['role' => UserRole::Owner, 'is_active' => true]);
    $sales = User::factory()->create(['role' => UserRole::Sales, 'is_active' => true]);
    $mechA = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true]);
    $mechB = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true]);
    $customerOwner = User::factory()->create(['role' => UserRole::Customer, 'is_active' => true]);
    $customerOther = User::factory()->create(['role' => UserRole::Customer, 'is_active' => true]);

    $assignedPending = Service::create([
        'ticket_number' => 'SRV-WB-POL01',
        'customer_id' => $customerOwner->id,
        'assigned_mechanic_id' => $mechA->id,
        'vehicle_plate_number' => 'B 9111 WB',
        'vehicle_model' => 'Porsche 911 Turbo S (992)',
        'vehicle_year' => 2026,
        'odometer_km' => 2500,
        'service_type' => 'regular',
        'service_date' => Carbon::tomorrow()->setTime(10, 0),
        'slot_hour' => 10,
        'complaint_notes' => 'Inspeksi rem keramik PCCB dan pengecekan rutin.',
        'status' => ServiceStatus::Pending,
        'total_cost' => 0,
    ]);

    $unassignedConfirmed = Service::create([
        'ticket_number' => 'SRV-WB-POL02',
        'customer_id' => $customerOwner->id,
        'assigned_mechanic_id' => null,
        'vehicle_plate_number' => 'B 9112 WB',
        'vehicle_model' => 'Ford Mustang GT',
        'vehicle_year' => 2024,
        'odometer_km' => 4500,
        'service_type' => 'inspection',
        'service_date' => Carbon::tomorrow()->setTime(11, 0),
        'slot_hour' => 11,
        'complaint_notes' => 'Pemeriksaan kaki-kaki sebelum perjalanan jauh.',
        'status' => ServiceStatus::Confirmed,
        'total_cost' => 0,
    ]);

    $inProgressService = Service::create([
        'ticket_number' => 'SRV-WB-POL03',
        'customer_id' => $customerOwner->id,
        'assigned_mechanic_id' => $mechA->id,
        'vehicle_plate_number' => 'B 9113 WB',
        'vehicle_model' => 'Toyota Alphard',
        'vehicle_year' => 2024,
        'odometer_km' => 12000,
        'service_type' => 'major',
        'service_date' => Carbon::tomorrow()->setTime(13, 0),
        'slot_hour' => 13,
        'complaint_notes' => 'Servis besar berkala dan penggantian pelumas.',
        'status' => ServiceStatus::InProgress,
        'total_cost' => 0,
    ]);

    // 1. Cabang ServicePolicy::view()
    expect($policy->view($superAdmin, $assignedPending))->toBeTrue()
        ->and($policy->view($owner, $assignedPending))->toBeTrue()
        ->and($policy->view($mechA, $assignedPending))->toBeTrue()
        ->and($policy->view($mechB, $unassignedConfirmed))->toBeTrue()
        ->and($policy->view($mechB, $assignedPending))->toBeFalse()
        ->and($policy->view($customerOwner, $assignedPending))->toBeTrue()
        ->and($policy->view($customerOther, $assignedPending))->toBeFalse();

    // 2. Cabang ServicePolicy::cancel()
    expect($policy->cancel($superAdmin, $assignedPending))->toBeTrue()
        ->and($policy->cancel($superAdmin, $unassignedConfirmed))->toBeTrue()
        ->and($policy->cancel($superAdmin, $inProgressService))->toBeFalse()
        ->and($policy->cancel($customerOwner, $assignedPending))->toBeTrue()
        ->and($policy->cancel($customerOwner, $unassignedConfirmed))->toBeFalse()
        ->and($policy->cancel($mechA, $assignedPending))->toBeFalse()
        ->and($policy->cancel($sales, $assignedPending))->toBeFalse();

    // 3. Cabang memoisasi statis Setting::get() & invalidasi saat Setting::set()
    Setting::set('qa.memo_limit', 5, 'booking', 'integer');
    expect(Setting::get('qa.memo_limit'))->toBe(5);

    Setting::set('qa.memo_limit', 9, 'booking', 'integer');
    expect(Setting::get('qa.memo_limit'))->toBe(9);

    Setting::set('qa.memo_flag', true, 'general', 'boolean');
    Setting::set('qa.memo_json', ['tier' => 'enterprise'], 'general', 'json');
    expect(Setting::get('qa.memo_flag'))->toBeTrue()
        ->and(Setting::get('qa.memo_json'))->toBe(['tier' => 'enterprise'])
        ->and(Setting::get('qa.nonexistent_key', 'fallback'))->toBe('fallback');

    // Guard minimal 1 pada BookingSlotValidator::getMaxPerSlot()
    Setting::set('booking.max_per_slot', 0, 'booking', 'integer');
    expect(app(BookingSlotValidator::class)->getMaxPerSlot())->toBe(1);

    // 4. Cabang batas slot jam lampau hari ini pada StoreServiceBookingRequest
    Setting::set('booking.open_hour', 8, 'booking', 'integer');
    Setting::set('booking.close_hour', 17, 'booking', 'integer');
    Carbon::setTestNow(Carbon::today()->setTime(15, 30));

    try {
        $pastSlotPayload = [
            'vehicle_plate_number' => 'B 8008 WB',
            'vehicle_model' => 'Porsche 911 Turbo S (992)',
            'vehicle_year' => 2026,
            'odometer_km' => 1500,
            'service_type' => 'regular',
            'service_date' => Carbon::today()->setTime(23, 59)->format('Y-m-d H:i:s'),
            'slot_hour' => 8,
            'complaint_notes' => 'Pengujian penolakan slot jam lampau di hari ini.',
        ];

        $pastRequest = StoreServiceBookingRequest::create('/service-booking', 'POST', $pastSlotPayload)
            ->setContainer(app())
            ->setRedirector(app('redirect'));

        $caughtPastSlot = false;
        try {
            $pastRequest->validateResolved();
        } catch (ValidationException $e) {
            $caughtPastSlot = array_key_exists('service_date', $e->errors());
        }
        expect($caughtPastSlot)->toBeTrue();

        $futureSlotPayload = array_merge($pastSlotPayload, [
            'slot_hour' => 16,
            'service_date' => Carbon::today()->toDateString(),
        ]);

        $futureRequest = StoreServiceBookingRequest::create('/service-booking', 'POST', $futureSlotPayload)
            ->setContainer(app())
            ->setRedirector(app('redirect'));

        $futureRequest->validateResolved();
        expect($futureRequest->validated()['service_date'])
            ->toBe(Carbon::today()->setTime(16, 0)->format('Y-m-d H:i:s'));
    } finally {
        Carbon::setTestNow();
    }
});
