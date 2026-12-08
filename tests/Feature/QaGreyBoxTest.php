<?php

use App\Enums\CarCategory;
use App\Enums\DiscountType;
use App\Enums\ServiceItemType;
use App\Enums\ServiceStatus;
use App\Enums\SparePartCategory;
use App\Enums\TestDriveStatus;
use App\Enums\UserRole;
use App\Http\Controllers\HomeController;
use App\Models\Car;
use App\Models\Promo;
use App\Models\Service;
use App\Models\ServiceStatusLog;
use App\Models\Setting;
use App\Models\SparePart;
use App\Models\TestDrive;
use App\Models\User;
use App\Notifications\ServiceBookingCreatedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Grey-Box QA Suite — 8 Test Case (Matrix Testing & Database/API Integrity)
 * Penanggung Jawab: Hazrul Adi Mulya (231011402130)
 */
test('TC-GB-MX-01 [Negatif] Matrix RBAC 4 peran dealer, isolasi foto SIM di disk privat, dan penolakan Sales pada spare-parts', function () {
    Storage::fake('local');

    $car = Car::create([
        'slug' => 'tesla-model-3-gb-mx',
        'brand' => 'Tesla',
        'model_name' => 'Model 3',
        'year' => 2024,
        'category' => CarCategory::EV,
        'color_name' => 'Pearl White',
        'color_hex' => '#FFFFFF',
        'price' => 1150000000,
        'engine_specs' => ['power' => '450 HP'],
        'is_available' => true,
        'sort_order' => 1,
    ]);

    $owner = User::factory()->create(['role' => UserRole::Owner, 'is_active' => true, 'email_verified_at' => now()]);
    $kepalaCabang = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true, 'email_verified_at' => now()]);
    $salesAssigned = User::factory()->create(['role' => UserRole::Sales, 'is_active' => true, 'email_verified_at' => now()]);
    $salesOther = User::factory()->create(['role' => UserRole::Sales, 'is_active' => true, 'email_verified_at' => now()]);
    $teknisi = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true, 'email_verified_at' => now()]);

    $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $licenseFile = UploadedFile::fake()->createWithContent('sim-pelanggan.png', $tinyPng);

    // Ajukan test drive tamu disertai unggahan foto SIM
    $this->postJson(route('test-drive.store'), [
        'customer_name' => 'Dina Pemohon',
        'customer_phone' => '081233445566',
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->format('Y-m-d H:i:s'),
        'driver_license_id' => 'SIM-GB-990011',
        'driver_license_image' => $licenseFile,
    ])->assertOk();

    $testDrive = TestDrive::firstOrFail();
    $testDrive->update(['sales_id' => $salesAssigned->id]);

    // Verifikasi isolasi fisik file SIM pada disk 'local' privat
    expect($testDrive->driver_license_image)->not->toBeNull();
    Storage::disk('local')->assertExists($testDrive->driver_license_image);

    // 1. Owner: boleh reports, ditolak pada users, spare-parts, cars, dan foto SIM
    $this->actingAs($owner)->get(route('reports.index'))->assertOk();
    $this->actingAs($owner)->get(route('users.index'))->assertForbidden();
    $this->actingAs($owner)->get(route('spare-parts.index'))->assertForbidden();
    $this->actingAs($owner)->get(route('cars.index'))->assertForbidden();
    $this->actingAs($owner)->get(route('test-drives.license', $testDrive))->assertForbidden();

    // 2. Kepala Cabang (SuperAdmin): akses penuh lintas modul termasuk foto SIM dan spare-parts
    $this->actingAs($kepalaCabang)->get(route('users.index'))->assertOk();
    $this->actingAs($kepalaCabang)->get(route('reports.index'))->assertOk();
    $this->actingAs($kepalaCabang)->get(route('spare-parts.index'))->assertOk();
    $this->actingAs($kepalaCabang)->get(route('cars.index'))->assertOk();
    $this->actingAs($kepalaCabang)->get(route('test-drives.license', $testDrive))->assertOk();

    // 3. Sales Executive: boleh cars & foto SIM milik sendiri, DITOLAK 403 pada spare-parts, users, reports, dan SIM milik Sales lain
    $this->actingAs($salesAssigned)->get(route('cars.index'))->assertOk();
    $this->actingAs($salesAssigned)->get(route('test-drives.license', $testDrive))->assertOk();
    $this->actingAs($salesAssigned)->get(route('spare-parts.index'))->assertForbidden();
    $this->actingAs($salesAssigned)->get(route('users.index'))->assertForbidden();
    $this->actingAs($salesAssigned)->get(route('reports.index'))->assertForbidden();
    $this->actingAs($salesOther)->get(route('test-drives.license', $testDrive))->assertForbidden();
    $this->actingAs($salesOther)->get(route('spare-parts.index'))->assertForbidden();

    // 4. Teknisi Bengkel (Mekanik): boleh spare-parts, ditolak pada foto SIM, cars, users, dan reports
    $this->actingAs($teknisi)->get(route('spare-parts.index'))->assertOk();
    $this->actingAs($teknisi)->get(route('test-drives.license', $testDrive))->assertForbidden();
    $this->actingAs($teknisi)->get(route('cars.index'))->assertForbidden();
    $this->actingAs($teknisi)->get(route('users.index'))->assertForbidden();
    $this->actingAs($teknisi)->get(route('reports.index'))->assertForbidden();
});

test('TC-GB-MX-02 [Negatif] Matrix status akun, render Apache ECharts dashboard Sales, dan pemutusan sesi staf nonaktif', function () {
    // 1. Kontak tamu hasil resolveGuestCustomer() selalu is_active = false dan ditolak login di /logind
    $guestUser = User::resolveGuestCustomer('Budi Tamu', '081211112222', 'buditamu@example.com');
    $guestUser->forceFill(['password' => bcrypt('password123')])->save();

    expect($guestUser->is_active)->toBeFalse()
        ->and($guestUser->role)->toBe(UserRole::Customer);

    $this->post('/logind', [
        'email' => 'buditamu@example.com',
        'password' => 'password123',
    ])->assertSessionHasErrors('email');
    $this->assertGuest();

    // 2. Dashboard Sales Executive aktif memuat konfigurasi Apache ECharts (data-echarts-config)
    $sales = User::factory()->create([
        'role' => UserRole::Sales,
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($sales)
        ->get('/dashboard')
        ->assertOk()
        ->assertSeeText('Tren Pengajuan & Konversi Test Drive (6 Bulan Terakhir)')
        ->assertSee('data-echarts-config', false);

    // 3. Nonaktifkan akun langsung di DB -> middleware EnsureUserIsActive langsung memutus sesi
    User::whereKey($sales->id)->update(['is_active' => false]);

    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});

test('TC-GB-MX-03 [Positif] Matrix state machine work order, guard item kosong, auto-assign teknisi, dan service_status_logs', function () {
    $kepalaCabang = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true, 'email_verified_at' => now()]);
    $teknisi = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true, 'email_verified_at' => now()]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    // Servis awal unassigned (assigned_mechanic_id = null) untuk menguji auto-assign saat teknisi memproses
    $service = Service::create([
        'ticket_number' => 'SRV-GB-MX03',
        'customer_id' => $customer->id,
        'assigned_mechanic_id' => null,
        'vehicle_plate_number' => 'B 5500 SM',
        'vehicle_model' => 'Ford Ranger Raptor',
        'vehicle_year' => 2024,
        'odometer_km' => 9500,
        'service_type' => 'inspection',
        'service_date' => Carbon::tomorrow()->setTime(13, 0),
        'slot_hour' => 13,
        'complaint_notes' => 'Pemeriksaan suspensi dan kelistrikan.',
        'status' => ServiceStatus::Pending,
        'total_cost' => 0,
    ]);

    // 1. Pending -> Confirmed oleh Kepala Cabang (belum ada teknisi ditugaskan)
    $this->actingAs($kepalaCabang)->patchJson(route('services.update-status', $service), [
        'status' => ServiceStatus::Confirmed->value,
        'notes' => 'Jadwal dikonfirmasi Kepala Cabang.',
    ])->assertOk();
    expect($service->fresh()->assigned_mechanic_id)->toBeNull();

    // 2. Confirmed -> InProgress oleh Teknisi Bengkel -> memicu auto-assign teknisi
    $this->actingAs($teknisi)->patchJson(route('services.update-status', $service), [
        'status' => ServiceStatus::InProgress->value,
        'notes' => 'Unit masuk stall bengkel dan diambil alih teknisi.',
    ])->assertOk();
    expect($service->fresh()->assigned_mechanic_id)->toBe($teknisi->id);

    // 3. Guard: transisi ke Completed ditolak 422 saat service_items masih kosong
    $this->actingAs($teknisi)->patchJson(route('services.update-status', $service), [
        'status' => ServiceStatus::Completed->value,
    ])->assertStatus(422);

    // 4. Tambah item jasa lalu transisi InProgress -> Completed berhasil
    $this->actingAs($teknisi)->postJson(route('services.add-item', $service), [
        'item_type' => ServiceItemType::Labor->value,
        'name' => 'Jasa Inspeksi Suspensi & ECU',
        'quantity' => 1,
        'unit_price' => 450000,
    ])->assertOk();

    $this->actingAs($teknisi)->patchJson(route('services.update-status', $service), [
        'status' => ServiceStatus::Completed->value,
        'notes' => 'Pekerjaan selesai dan lolos inspeksi.',
    ])->assertOk();

    $fresh = $service->fresh();
    $logs = ServiceStatusLog::where('service_id', $service->id)->orderBy('id')->pluck('to_status')->all();

    expect($fresh->status)->toBe(ServiceStatus::Completed)
        ->and($fresh->assigned_mechanic_id)->toBe($teknisi->id)
        ->and($fresh->confirmed_at)->not->toBeNull()
        ->and($fresh->started_at)->not->toBeNull()
        ->and($fresh->completed_at)->not->toBeNull()
        ->and((float) $fresh->total_cost)->toBe(450000.0)
        ->and($logs)->toBe(['pending', 'confirmed', 'in_progress', 'completed']);
});

test('TC-GB-DB-01 [Positif] Integritas API dan DB pada add-item serta remove-item dengan kunci stok atomik', function () {
    $teknisi = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $sparePart = SparePart::create([
        'slug' => 'brake-pad-set-gb-db-01',
        'name' => 'Brake Pad Set OEM',
        'part_number' => 'BRK-GB-001',
        'brand' => 'Brembo',
        'category' => SparePartCategory::Brake,
        'price' => 1250000,
        'stock_quantity' => 10,
        'min_stock_alert' => 2,
        'is_available' => true,
    ]);

    $service = Service::create([
        'ticket_number' => 'SRV-GB-DB01',
        'customer_id' => $customer->id,
        'assigned_mechanic_id' => $teknisi->id,
        'vehicle_plate_number' => 'B 7788 GB',
        'vehicle_model' => 'Porsche 911 Turbo S (992)',
        'vehicle_year' => 2026,
        'odometer_km' => 15000,
        'service_type' => 'regular',
        'service_date' => Carbon::tomorrow()->setTime(10, 0),
        'slot_hour' => 10,
        'complaint_notes' => 'Penggantian kampas rem depan dan pengecekan kaliper.',
        'status' => ServiceStatus::InProgress,
        'total_cost' => 0,
    ]);

    // Manipulasi unit_price menjadi 1000 pada payload harus ditimpa harga DB 1250000
    $addResponse = $this->actingAs($teknisi)->postJson(route('services.add-item', $service), [
        'item_type' => ServiceItemType::Part->value,
        'name' => $sparePart->name,
        'part_number' => $sparePart->part_number,
        'quantity' => 2,
        'unit_price' => 1000,
    ]);

    $addResponse->assertOk();
    $itemId = $addResponse->json('item.id');

    expect((float) $addResponse->json('item.unit_price'))->toBe(1250000.0)
        ->and((float) $service->fresh()->total_cost)->toBe(2500000.0)
        ->and($sparePart->fresh()->stock_quantity)->toBe(8);

    // Penghapusan item harus memulihkan stok ke 10 dan total_cost ke 0 secara atomik
    $this->actingAs($teknisi)
        ->deleteJson(route('services.remove-item', [$service, $itemId]))
        ->assertOk();

    expect($sparePart->fresh()->stock_quantity)->toBe(10)
        ->and((float) $service->fresh()->total_cost)->toBe(0.0);
});

test('TC-GB-DB-02 [Positif] Integritas DB normalisasi plat, notifikasi Kepala Cabang, anti double-booking, dan walk-in booking dengan promo_code', function () {
    Notification::fake();

    Setting::set('booking.open_hour', 8, 'booking', 'integer');
    Setting::set('booking.close_hour', 17, 'booking', 'integer');
    Setting::set('booking.max_per_slot', 3, 'booking', 'integer');

    $kepalaCabang = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $sales = User::factory()->create(['role' => UserRole::Sales, 'is_active' => true, 'email_verified_at' => now()]);
    $date = Carbon::now()->addDays(3)->toDateString();

    // 1. Booking servis pertama huruf kecil -> dinormalisasi uppercase & mengirim notifikasi ke Kepala Cabang
    $first = $this->postJson(route('service-booking.store'), [
        'customer_name' => 'Rizky Pratama',
        'customer_phone' => '081355556666',
        'vehicle_plate_number' => 'b 4321 xyz',
        'vehicle_model' => 'Toyota Alphard',
        'vehicle_year' => 2024,
        'odometer_km' => 12000,
        'service_type' => 'regular',
        'service_date' => $date,
        'slot_hour' => 10,
        'complaint_notes' => 'Servis rutin 10.000 km dan spooring roda.',
    ]);

    $first->assertOk();
    $ticketNumber = $first->json('ticket_number');

    expect($ticketNumber)->toStartWith('SRV-')
        ->and(Service::where('ticket_number', $ticketNumber)->first()?->vehicle_plate_number)->toBe('B 4321 XYZ');

    Notification::assertSentTo($kepalaCabang, ServiceBookingCreatedNotification::class);

    // 2. Pengajuan kedua pada tanggal, jam, dan plat identik ditolak 422
    $this->postJson(route('service-booking.store'), [
        'customer_name' => 'Rizky Pratama',
        'customer_phone' => '081355556666',
        'vehicle_plate_number' => 'B 4321 XYZ',
        'vehicle_model' => 'Toyota Alphard',
        'vehicle_year' => 2024,
        'odometer_km' => 12000,
        'service_type' => 'regular',
        'service_date' => $date,
        'slot_hour' => 10,
        'complaint_notes' => 'Pengajuan ganda dengan plat nomor yang sama persis.',
    ])->assertStatus(422)->assertJsonValidationErrors('vehicle_plate_number');

    expect(Service::where('vehicle_plate_number', 'B 4321 XYZ')->count())->toBe(1);

    // 3. Walk-in test drive booking oleh staf login dengan promo_code menaikkan used_count di DB
    $car = Car::create([
        'slug' => 'porsche-911-walkin-gb',
        'brand' => 'Porsche',
        'model_name' => '911 Turbo S (992)',
        'year' => 2026,
        'category' => CarCategory::Sports,
        'color_name' => 'Agate Grey Metallic',
        'color_hex' => '#525252',
        'price' => 8500000000,
        'engine_specs' => ['power' => '650 HP'],
        'is_available' => true,
        'sort_order' => 1,
    ]);

    $promo = Promo::create([
        'code' => 'WALKIN2026',
        'title' => 'Promo Khusus Walk-In Showroom',
        'description' => 'Voucher potongan langsung test drive showroom.',
        'discount_type' => DiscountType::Fixed,
        'discount_value' => 15000000,
        'car_id' => $car->id,
        'starts_at' => Carbon::now()->subDay(),
        'ends_at' => Carbon::now()->addDays(15),
        'max_usage' => 20,
        'used_count' => 2,
        'is_active' => true,
    ]);

    $walkIn = $this->actingAs($sales)->postJson(route('test-drive.store'), [
        'customer_name' => 'Andi Walk-In',
        'customer_phone' => '081388889999',
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->format('Y-m-d H:i:s'),
        'driver_license_id' => 'SIM-WALKIN-8899',
        'pickup_location' => 'Showroom Pusat Dealer Pro',
        'promo_code' => 'walkin2026',
    ]);

    $walkIn->assertOk();
    $tdTicket = $walkIn->json('ticket_number');
    $tdRecord = TestDrive::where('ticket_number', $tdTicket)->with('customer')->firstOrFail();

    expect($tdTicket)->toStartWith('TD-')
        ->and($promo->fresh()->used_count)->toBe(3)
        ->and($tdRecord->customer_id)->not->toBe($sales->id)
        ->and($tdRecord->customer->name)->toBe('Andi Walk-In')
        ->and($tdRecord->customer->is_active)->toBeFalse()
        ->and($tdRecord->sales_notes)->toContain('[Promo: WALKIN2026');
});

test('TC-GB-DB-03 [Positif] Integritas DB view_count, invalidasi cache showroom_cars saat reorder, dan proteksi endpoint media publik', function () {
    $sales = User::factory()->create(['role' => UserRole::Sales, 'is_active' => true, 'email_verified_at' => now()]);

    $car1 = Car::create([
        'slug' => 'ford-mustang-gt-cache-1',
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
        'view_count' => 0,
    ]);

    $car2 = Car::create([
        'slug' => 'toyota-alphard-cache-2',
        'brand' => 'Toyota',
        'model_name' => 'Alphard',
        'year' => 2024,
        'category' => CarCategory::MPV,
        'color_name' => 'Precious Black',
        'color_hex' => '#1A1A1A',
        'price' => 1350000000,
        'engine_specs' => ['power' => '250 HP'],
        'is_available' => true,
        'sort_order' => 2,
        'view_count' => 0,
    ]);

    // 1. Akses /cars/{slug} menaikkan view_count di DB secara atomik
    $this->get(route('cars.public.show', $car1->slug))->assertOk();
    expect($car1->fresh()->view_count)->toBe(1);

    $this->get(route('cars.public.show', $car1->slug))->assertOk();
    expect($car1->fresh()->view_count)->toBe(2);

    // 2. Muat cache showroom_cars via halaman utama lalu hapus cache lewat POST /dashboard/cars/reorder
    $this->get(route('home'))->assertOk();
    expect(Cache::has('showroom_cars'))->toBeTrue();

    $this->actingAs($sales)->postJson(route('cars.reorder'), [
        'order' => [
            ['id' => $car1->id, 'sort_order' => 2],
            ['id' => $car2->id, 'sort_order' => 1],
        ],
    ])->assertOk();

    expect(Cache::has('showroom_cars'))->toBeFalse()
        ->and($car1->fresh()->sort_order)->toBe(2)
        ->and($car2->fresh()->sort_order)->toBe(1);

    // 3. Endpoint fallback /media/{path} menyajikan file publik sah dan memblokir traversal ../ ke .env (404)
    $mediaDir = storage_path('app/public/cars');
    File::ensureDirectoryExists($mediaDir);
    $probeFile = $mediaDir.DIRECTORY_SEPARATOR.'qa-gb-probe.svg';
    File::put($probeFile, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');

    try {
        $this->get('/media/cars/qa-gb-probe.svg')->assertOk();
        $this->get('/media/../.env')->assertNotFound();
        $this->get('/media/cars/../../.env')->assertNotFound();
        $this->get('/media/licenses/private-sim.png')->assertNotFound();
    } finally {
        File::delete($probeFile);
    }
});

test('TC-GB-MX-04 [Negatif] Matrix IDOR horizontal mekanik, pemulihan stok batal Confirmed, dan re-booking slot pasca pembatalan', function () {
    $kepalaCabang = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true, 'email_verified_at' => now()]);
    $mekanikA = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true, 'email_verified_at' => now()]);
    $mekanikB = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true, 'email_verified_at' => now()]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $sparePart = SparePart::create([
        'slug' => 'brake-pad-pccb-gb-mx04',
        'name' => 'Brake Pad PCCB OEM',
        'part_number' => 'BRK-GB-MX04',
        'brand' => 'Brembo',
        'category' => SparePartCategory::Brake,
        'price' => 950000,
        'stock_quantity' => 10,
        'min_stock_alert' => 2,
        'is_available' => true,
    ]);

    $bookingDate = Carbon::now()->addDays(2)->toDateString();
    $service = Service::create([
        'ticket_number' => 'SRV-GB-MX04',
        'customer_id' => $customer->id,
        'assigned_mechanic_id' => $mekanikA->id,
        'vehicle_plate_number' => 'B 9110 PRO',
        'vehicle_model' => 'Porsche 911 Turbo S (992)',
        'vehicle_year' => 2026,
        'odometer_km' => 4200,
        'service_type' => 'regular',
        'service_date' => $bookingDate.' 10:00:00',
        'slot_hour' => 10,
        'complaint_notes' => 'Inspeksi kampas rem keramik dan kalibrasi suspensi.',
        'status' => ServiceStatus::Confirmed,
        'total_cost' => 0,
    ]);

    // 1. Mekanik B ditolak 403 saat mencoba melihat atau mengubah Work Order milik Mekanik A
    $this->actingAs($mekanikB)->get(route('services.show', $service))->assertForbidden();
    $this->actingAs($mekanikB)->get(route('services.track', $service))->assertForbidden();
    $this->actingAs($mekanikB)->getJson(route('services.status-stream', $service))->assertForbidden();
    $this->actingAs($mekanikB)->patchJson(route('services.update-status', $service), [
        'status' => ServiceStatus::InProgress->value,
    ])->assertForbidden();
    $this->actingAs($mekanikB)->postJson(route('services.add-item', $service), [
        'item_type' => ServiceItemType::Part->value,
        'name' => $sparePart->name,
        'part_number' => $sparePart->part_number,
        'quantity' => 1,
        'unit_price' => 950000,
    ])->assertForbidden();

    // 2. Mekanik A (pemilik sah) menambah 3 unit suku cadang -> stok turun dari 10 ke 7
    $this->actingAs($mekanikA)->get(route('services.show', $service))->assertOk();
    $this->actingAs($mekanikA)->postJson(route('services.add-item', $service), [
        'item_type' => ServiceItemType::Part->value,
        'name' => $sparePart->name,
        'part_number' => $sparePart->part_number,
        'quantity' => 3,
        'unit_price' => 950000,
    ])->assertOk();
    expect($sparePart->fresh()->stock_quantity)->toBe(7);

    // 3. Pembatalan oleh Kepala Cabang pada status Confirmed mengembalikan stok gudang ke 10
    $this->actingAs($kepalaCabang)->patchJson(route('services.cancel', $service), [
        'cancellation_reason' => 'Pemohon menjadwalkan ulang kedatangan.',
    ])->assertOk();

    expect($service->fresh()->status)->toBe(ServiceStatus::Cancelled)
        ->and($sparePart->fresh()->stock_quantity)->toBe(10);

    // 4. Re-booking dengan plat, tanggal, dan jam identik berhasil 200 tanpa bentrok constraint
    $rebook = $this->postJson(route('service-booking.store'), [
        'customer_name' => 'Pemesan Ulang',
        'customer_phone' => '081266667777',
        'vehicle_plate_number' => 'B 9110 PRO',
        'vehicle_model' => 'Porsche 911 Turbo S (992)',
        'vehicle_year' => 2026,
        'odometer_km' => 4200,
        'service_type' => 'regular',
        'service_date' => $bookingDate,
        'slot_hour' => 10,
        'complaint_notes' => 'Pemesanan ulang di jam dan plat yang baru dibatalkan.',
    ]);

    $rebook->assertOk();
    expect(Service::where('vehicle_plate_number', 'B 9110 PRO')->count())->toBe(2);
});

test('TC-GB-DB-04 [Negatif] Integritas privasi E-Ticket HTML/PDF (masking PII & header no-store), keamanan /find-tickets, dan hardening /media/{path}', function () {
    $car = Car::create([
        'slug' => 'porsche-911-privacy-gb04',
        'brand' => 'Porsche',
        'model_name' => '911 Turbo S (992)',
        'year' => 2026,
        'category' => CarCategory::Sports,
        'color_name' => 'Agate Grey Metallic',
        'color_hex' => '#525252',
        'price' => 8500000000,
        'engine_specs' => ['power' => '650 HP'],
        'is_available' => true,
        'sort_order' => 1,
    ]);

    $guestCustomer = User::factory()->create([
        'name' => 'Raka Privat',
        'phone_number' => '081277665544',
        'role' => UserRole::Customer,
        'is_active' => false,
    ]);

    $testDrive = TestDrive::create([
        'customer_id' => $guestCustomer->id,
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->setTime(10, 0),
        'driver_license_id' => '3171019988776655',
        'status' => TestDriveStatus::Requested,
    ]);

    $ticket = (string) $testDrive->ticket_number;

    // 1. Guest pada /tiket/{ticket}/bukti melihat nomor HP & SIM ter-masking + header no-store & noindex
    $guestReceipt = $this->get(route('ticket.receipt', ['ticket' => $ticket]));
    $guestReceipt->assertOk()
        ->assertDontSee('081277665544')
        ->assertDontSee('3171019988776655')
        ->assertSee('081*****5544')
        ->assertSee('317*********6655');
    expect((string) $guestReceipt->headers->get('Cache-Control'))
        ->toContain('private')
        ->toContain('no-store');
    expect((string) $guestReceipt->headers->get('X-Robots-Tag'))->toContain('noindex, nofollow');

    // 2. Guest pada /tiket/{ticket}/pdf menerima PDF valid + header no-store & noindex
    $guestPdf = $this->get(route('ticket.pdf', ['ticket' => $ticket]));
    $guestPdf->assertOk();
    expect((string) $guestPdf->headers->get('Content-Type'))->toContain('application/pdf');
    expect((string) $guestPdf->headers->get('Cache-Control'))->toContain('no-store');
    expect((string) $guestPdf->headers->get('X-Robots-Tag'))->toContain('noindex, nofollow');

    // 3. Staf terotorisasi tetap melihat nomor HP & SIM utuh di halaman bukti
    $kepalaCabang = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $this->actingAs($kepalaCabang)->get(route('ticket.receipt', ['ticket' => $ticket]))
        ->assertOk()
        ->assertSee('081277665544')
        ->assertSee('3171019988776655');

    // 4. Pengetatan /find-tickets: tolak digit < 8 (422), fallback 081200000000, & wildcard suffix
    $this->getJson(route('ticket.find', ['phone' => '123']))->assertStatus(422);
    $this->getJson(route('ticket.find', ['phone' => '081200000000']))
        ->assertOk()
        ->assertJsonPath('found', false);
    $this->getJson(route('ticket.find', ['phone' => '77665544']))
        ->assertOk()
        ->assertJsonPath('found', false);
    $this->getJson(route('ticket.find', ['phone' => '081277665544']))
        ->assertOk()
        ->assertJsonPath('found', true)
        ->assertJsonFragment(['ticket_number' => $ticket]);

    // 5. Hardening header /media/{path}: nosniff, CSP sandbox untuk SVG, dan blokir .html (404)
    $mediaDir = storage_path('app/public/cars');
    File::ensureDirectoryExists($mediaDir);
    $svgProbe = $mediaDir.DIRECTORY_SEPARATOR.'qa-gb04-probe.svg';
    $pngProbe = $mediaDir.DIRECTORY_SEPARATOR.'qa-gb04-probe.png';
    $htmlProbe = $mediaDir.DIRECTORY_SEPARATOR.'qa-gb04-probe.html';

    File::put($svgProbe, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');
    File::put($pngProbe, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    File::put($htmlProbe, '<html><body>blocked</body></html>');

    try {
        $svgResp = $this->get('/media/cars/qa-gb04-probe.svg')->assertOk();
        expect((string) $svgResp->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and((string) $svgResp->headers->get('Cache-Control'))->toContain('max-age=31536000')
            ->and((string) $svgResp->headers->get('Content-Security-Policy'))->toContain("object-src 'none'");

        // Verifikasi langsung header CSP 'sandbox' yang disematkan HomeController::servePublicMedia() untuk berkas SVG
        $directSvgResp = app(HomeController::class)->servePublicMedia('cars/qa-gb04-probe.svg');
        expect((string) $directSvgResp->headers->get('Content-Security-Policy'))->toBe('sandbox')
            ->and((string) $directSvgResp->headers->get('X-Content-Type-Options'))->toBe('nosniff');

        $pngResp = $this->get('/media/cars/qa-gb04-probe.png')->assertOk();
        expect((string) $pngResp->headers->get('X-Content-Type-Options'))->toBe('nosniff');

        $this->get('/media/cars/qa-gb04-probe.html')->assertNotFound();
    } finally {
        File::delete([$svgProbe, $pngProbe, $htmlProbe]);
    }
});
