<?php

use App\Enums\CarCategory;
use App\Enums\DiscountType;
use App\Enums\ServiceItemType;
use App\Enums\ServiceStatus;
use App\Enums\SparePartCategory;
use App\Enums\TestDriveStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Car;
use App\Models\Promo;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SparePart;
use App\Models\TestDrive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function makeSampleCar(array $overrides = []): Car
{
    static $seq = 1;
    $seq++;

    return Car::create(array_merge([
        'slug' => 'demo-car-'.$seq.'-'.Str::lower(Str::random(4)),
        'brand' => 'Porsche',
        'model_name' => '911 Carrera',
        'year' => 2025,
        'category' => CarCategory::Sports,
        'color_name' => 'GT Silver',
        'color_hex' => '#C0C0C0',
        'price' => 2850000000,
        'stock_quantity' => 3,
        'engine_specs' => ['power' => '385 HP'],
        'is_available' => true,
        'sort_order' => $seq,
    ], $overrides));
}

test('C1: service detail page keeps add-item modal inside Alpine x-data scope', function () {
    $mechanic = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $service = Service::create([
        'ticket_number' => 'SRV-20261129-0001',
        'customer_id' => $customer->id,
        'assigned_mechanic_id' => $mechanic->id,
        'vehicle_plate_number' => 'B 1101 PRO',
        'vehicle_model' => 'Porsche 911',
        'vehicle_year' => 2025,
        'odometer_km' => 5000,
        'service_type' => 'regular',
        'service_date' => Carbon::tomorrow()->setTime(10, 0),
        'slot_hour' => 10,
        'complaint_notes' => 'Inspeksi rem dan penggantian oli mesin berkala.',
        'status' => ServiceStatus::InProgress,
        'total_cost' => 0,
    ]);

    $html = $this->actingAs($mechanic)
        ->get(route('services.show', $service))
        ->assertOk()
        ->getContent();

    $rootPos = strpos($html, 'x-data="{ itemModalOpen: false }"');
    $modalPos = strpos($html, 'x-show="itemModalOpen"');
    expect($rootPos)->not->toBeFalse()
        ->and($modalPos)->not->toBeFalse();

    // Hitung keseimbangan <div> ... </div> dari setelah tag pembuka root x-data hingga SEBELUM tag <div modal:
    // depth harus >= 1 agar modal benar-benar berada di dalam scope x-data!
    $afterRootTag = strpos($html, '>', $rootPos) + 1;
    $beforeModalTag = strrpos(substr($html, 0, $modalPos), '<div');
    $segment = substr($html, $afterRootTag, $beforeModalTag - $afterRootTag);
    $opens = preg_match_all('/<div\b/i', $segment);
    $closes = preg_match_all('/<\/div>/i', $segment);
    $depthBeforeModal = 1 + $opens - $closes;

    expect($depthBeforeModal)->toBeGreaterThanOrEqual(1);
});

test('C2 & F-06: cancelling a service allows re-booking same plate and date slot without 500 error', function () {
    $customer = User::factory()->create(['role' => UserRole::Customer, 'is_active' => true]);
    $date = Carbon::now()->addDays(2)->toDateString();

    $first = $this->actingAs($customer)->postJson(route('service-booking.store'), [
        'vehicle_plate_number' => 'B 2202 PRO',
        'vehicle_model' => 'BMW M4',
        'vehicle_year' => 2025,
        'odometer_km' => 10000,
        'service_type' => 'regular',
        'service_date' => $date,
        'slot_hour' => 10,
        'complaint_notes' => 'Servis rutin berkala dan pengecekan ban.',
    ]);
    $first->assertOk();

    $service = Service::where('ticket_number', $first->json('ticket_number'))->firstOrFail();

    $this->actingAs($customer)->patchJson(route('services.cancel', $service), [
        'cancellation_reason' => 'Jadwal berubah sementara.',
    ])->assertOk();

    // Re-booking plat, tanggal, dan slot_hour yang sama harus berhasil 200 (bukan crash 500 unique constraint)
    $second = $this->actingAs($customer)->postJson(route('service-booking.store'), [
        'vehicle_plate_number' => 'B 2202 PRO',
        'vehicle_model' => 'BMW M4',
        'vehicle_year' => 2025,
        'odometer_km' => 10000,
        'service_type' => 'regular',
        'service_date' => $date,
        'slot_hour' => 10,
        'complaint_notes' => 'Jadwal ulang servis rutin berkala di slot yang sama.',
    ]);
    $second->assertOk();
    expect(Service::where('vehicle_plate_number', 'B 2202 PRO')->count())->toBe(2);
});

test('F-06: service booking rejects past slot_hour paired with future time on same day and >90 days ahead', function () {
    Carbon::setTestNow(Carbon::today()->setTime(15, 30));

    try {
        // Bypass percobaan: tanggal hari ini pukul 23:59:00 tetapi slot_hour = 8 (sudah lewat!)
        $this->postJson(route('service-booking.store'), [
            'customer_name' => 'Tamu Uji',
            'customer_phone' => '081234500001',
            'vehicle_plate_number' => 'B 3303 PRO',
            'vehicle_model' => 'Toyota Alphard',
            'vehicle_year' => 2024,
            'odometer_km' => 12000,
            'service_type' => 'regular',
            'service_date' => Carbon::today()->setTime(23, 59)->format('Y-m-d H:i:s'),
            'slot_hour' => 8,
            'complaint_notes' => 'Pengecekan sistem pendingin kabin.',
        ])->assertStatus(422)->assertJsonValidationErrors('service_date');

        // > 90 hari ke depan harus ditolak
        $this->postJson(route('service-booking.store'), [
            'customer_name' => 'Tamu Uji',
            'customer_phone' => '081234500001',
            'vehicle_plate_number' => 'B 3304 PRO',
            'vehicle_model' => 'Toyota Alphard',
            'vehicle_year' => 2024,
            'odometer_km' => 12000,
            'service_type' => 'regular',
            'service_date' => Carbon::today()->addDays(120)->toDateString(),
            'slot_hour' => 10,
            'complaint_notes' => 'Pengecekan sistem pendingin kabin.',
        ])->assertStatus(422)->assertJsonValidationErrors('service_date');
    } finally {
        Carbon::setTestNow();
    }
});

test('C3 & F-12: cancelling a pending or confirmed service restores attached spare part stock', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $part = SparePart::create([
        'slug' => 'kampas-rem-cancel-restore',
        'name' => 'Kampas Rem Depan OEM',
        'part_number' => 'BRK-RST-001',
        'brand' => 'Brembo',
        'category' => SparePartCategory::Brake,
        'price' => 1200000,
        'stock_quantity' => 10,
        'min_stock_alert' => 2,
        'is_available' => true,
    ]);

    $service = Service::create([
        'ticket_number' => 'SRV-20261129-0010',
        'customer_id' => $customer->id,
        'vehicle_plate_number' => 'B 4404 PRO',
        'vehicle_model' => 'Ford Mustang GT',
        'vehicle_year' => 2024,
        'odometer_km' => 15000,
        'service_type' => 'regular',
        'service_date' => Carbon::tomorrow()->setTime(10, 0),
        'slot_hour' => 10,
        'complaint_notes' => 'Ganti kampas rem depan dan inspeksi kaliper.',
        'status' => ServiceStatus::Confirmed,
        'total_cost' => 0,
    ]);

    $this->actingAs($admin)->postJson(route('services.add-item', $service), [
        'item_type' => ServiceItemType::Part->value,
        'name' => $part->name,
        'part_number' => $part->part_number,
        'quantity' => 3,
        'unit_price' => 1200000,
    ])->assertOk();

    expect($part->fresh()->stock_quantity)->toBe(7);

    // Batalkan via cancel() -> stok harus kembali ke 10
    $this->actingAs($admin)->patchJson(route('services.cancel', $service), [
        'cancellation_reason' => 'Pelanggan membatalkan kedatangan.',
    ])->assertOk();

    expect($part->fresh()->stock_quantity)->toBe(10);

    // Uji pula jalur updateStatus(cancelled)
    $service2 = Service::create([
        'ticket_number' => 'SRV-20261129-0011',
        'customer_id' => $customer->id,
        'vehicle_plate_number' => 'B 4405 PRO',
        'vehicle_model' => 'Ford Mustang GT',
        'vehicle_year' => 2024,
        'odometer_km' => 15000,
        'service_type' => 'regular',
        'service_date' => Carbon::tomorrow()->setTime(11, 0),
        'slot_hour' => 11,
        'complaint_notes' => 'Ganti kampas rem depan untuk unit kedua.',
        'status' => ServiceStatus::Confirmed,
        'total_cost' => 0,
    ]);

    $this->actingAs($admin)->postJson(route('services.add-item', $service2), [
        'item_type' => ServiceItemType::Part->value,
        'name' => $part->name,
        'part_number' => $part->part_number,
        'quantity' => 2,
        'unit_price' => 1200000,
    ])->assertOk();
    expect($part->fresh()->stock_quantity)->toBe(8);

    $this->actingAs($admin)->patchJson(route('services.update-status', $service2), [
        'status' => ServiceStatus::Cancelled->value,
        'cancellation_reason' => 'Dibatalkan melalui updateStatus.',
    ])->assertOk();

    expect($part->fresh()->stock_quantity)->toBe(10);
});

test('H1: recreating a soft-deleted spare part generates unique slug without 500 error', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);

    $payload = [
        'name' => 'Filter Oli Premium',
        'part_number' => 'OIL-DUP-001',
        'brand' => 'Bosch',
        'category' => SparePartCategory::Engine->value,
        'price' => 250000,
        'stock_quantity' => 20,
        'min_stock_alert' => 5,
        'is_available' => '1',
    ];

    $this->actingAs($admin)->post(route('spare-parts.store'), $payload)->assertRedirect(route('spare-parts.index'));
    $first = SparePart::where('part_number', 'OIL-DUP-001')->firstOrFail();

    $this->actingAs($admin)->delete(route('spare-parts.destroy', $first))->assertRedirect(route('spare-parts.index'));

    // Membuat ulang spare part dengan nama & part_number sama tidak boleh 500
    $this->actingAs($admin)->post(route('spare-parts.store'), $payload)->assertRedirect(route('spare-parts.index'));
    expect(SparePart::withTrashed()->where('part_number', 'OIL-DUP-001')->count())->toBe(2);
});

test('H4: ServicePolicy cancel denies SuperAdmin on in_progress, completed, and cancelled services', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    foreach ([ServiceStatus::InProgress, ServiceStatus::Completed, ServiceStatus::Cancelled] as $idx => $status) {
        $service = Service::create([
            'ticket_number' => 'SRV-20261129-010'.$idx,
            'customer_id' => $customer->id,
            'vehicle_plate_number' => 'B 550'.$idx.' PRO',
            'vehicle_model' => 'Tesla Model 3',
            'vehicle_year' => 2024,
            'odometer_km' => 8000,
            'service_type' => 'inspection',
            'service_date' => Carbon::tomorrow()->setTime(10 + $idx, 0),
            'slot_hour' => 10 + $idx,
            'complaint_notes' => 'Pemeriksaan berkala sistem baterai dan rem.',
            'status' => $status,
            'total_cost' => 100000,
        ]);

        expect($admin->can('cancel', $service))->toBeFalse();
        $this->actingAs($admin)->get(route('services.show', $service))
            ->assertOk()
            ->assertDontSee('Batalkan booking servis ini?');
    }
});

test('H5: soft-deleted cars cannot be booked for test drive or linked to promos', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $car = makeSampleCar(['is_available' => true]);
    $car->delete();

    $this->postJson(route('test-drive.store'), [
        'customer_name' => 'Penguji Mobil Terhapus',
        'customer_phone' => '081234599999',
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->format('Y-m-d H:i:s'),
        'driver_license_id' => 'SIM-99887711',
    ])->assertStatus(422)->assertJsonValidationErrors('car_id');

    $this->actingAs($admin)->post(route('promos.store'), [
        'code' => 'PROMODEL2026',
        'title' => 'Promo Mobil Terhapus',
        'discount_type' => DiscountType::Fixed->value,
        'discount_value' => 1000000,
        'car_id' => $car->id,
        'starts_at' => Carbon::now()->toDateString(),
        'ends_at' => Carbon::now()->addDays(10)->toDateString(),
    ])->assertSessionHasErrors('car_id');
});

test('F-01: public ticket receipt & PDF mask guest SIM/phone PII, set no-store headers, and avoid shared fallback phone', function () {
    $car = makeSampleCar();
    $customer = User::factory()->create([
        'name' => 'Nadia Permata',
        'phone_number' => '081299887766',
        'role' => UserRole::Customer,
    ]);

    $td = TestDrive::create([
        'customer_id' => $customer->id,
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->setTime(10, 0),
        'driver_license_id' => '3171012345678899',
        'status' => TestDriveStatus::Requested,
    ]);

    // Unauthenticated receipt harus memasking nomor SIM & nomor HP serta set header no-store + noindex
    $guestReceipt = $this->get(route('ticket.receipt', ['ticket' => $td->ticket_number]));
    $guestReceipt->assertOk()
        ->assertDontSee('3171012345678899')
        ->assertDontSee('081299887766')
        ->assertSee('8899');
    expect((string) $guestReceipt->headers->get('Cache-Control'))->toContain('no-store');
    expect((string) $guestReceipt->headers->get('X-Robots-Tag'))->toContain('noindex');

    // PDF publik juga harus set no-store + noindex
    $guestPdf = $this->get(route('ticket.pdf', ['ticket' => $td->ticket_number]));
    $guestPdf->assertOk();
    expect((string) $guestPdf->headers->get('Cache-Control'))->toContain('no-store');
    expect((string) $guestPdf->headers->get('X-Robots-Tag'))->toContain('noindex');

    // Staf terotorisasi tetap melihat nomor SIM penuh pada halaman receipt
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $this->actingAs($admin)->get(route('ticket.receipt', ['ticket' => $td->ticket_number]))
        ->assertOk()
        ->assertSee('3171012345678899');

    // Guest tanpa nomor HP tidak boleh memakai fallback bersama '081200000000'
    $guestWithoutPhone = User::resolveGuestCustomer('Tamu Tanpa HP', null, null);
    expect($guestWithoutPhone->phone_number)->not->toBe('081200000000');

    // Suffix wildcard tidak boleh mencocokkan nomor HP milik orang lain
    $this->getJson(route('ticket.find', ['phone' => '99887766']))
        ->assertOk()
        ->assertJsonPath('found', false);
});

test('F-02: guest booking never binds to existing active customer or resurrects soft-deleted account', function () {
    $activeCustomer = User::factory()->create([
        'name' => 'Korban Aktif',
        'email' => 'korban.aktif@example.com',
        'phone_number' => '081377776666',
        'role' => UserRole::Customer,
        'is_active' => true,
    ]);

    $car = makeSampleCar();

    $resp = $this->postJson(route('test-drive.store'), [
        'customer_name' => 'Penanya Tamu',
        'customer_phone' => '081200011122',
        'customer_email' => 'korban.aktif@example.com',
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->format('Y-m-d H:i:s'),
        'driver_license_id' => 'SIM-12345678',
    ])->assertOk();

    // Tidak boleh membocorkan nama/telepon asli akun terdaftar atau menempel ke customer_id tersebut
    expect($resp->json('summary.customer_name'))->toBe('Penanya Tamu')
        ->and($resp->json('summary.customer_phone'))->toBe('081200011122');
    $td = TestDrive::where('ticket_number', $resp->json('ticket_number'))->firstOrFail();
    expect($td->customer_id)->not->toBe($activeCustomer->id);

    // Self-delete akun customer melalui /profile harus menonaktifkan is_active & tidak boleh dihidupkan lagi oleh guest booking
    $deletedCustomer = User::factory()->create([
        'name' => 'Akun Dihapus',
        'email' => 'dihapus@example.com',
        'phone_number' => '081399990001',
        'role' => UserRole::Customer,
        'is_active' => true,
        'remember_token' => 'tokensecret123',
    ]);

    $this->actingAs($deletedCustomer)->delete('/profile', [
        'password' => 'password',
    ])->assertRedirect('/');

    $trashed = User::withTrashed()->findOrFail($deletedCustomer->id);
    expect($trashed->trashed())->toBeTrue()
        ->and($trashed->is_active)->toBeFalse()
        ->and($trashed->remember_token)->toBeNull();

    // Guest booking memakai email akun terhapus TIDAK boleh me-restore akun tersebut
    $resolved = User::resolveGuestCustomer('Tamu Lain', '081299998888', 'dihapus@example.com');
    expect($resolved->id)->not->toBe($deletedCustomer->id)
        ->and(User::withTrashed()->findOrFail($deletedCustomer->id)->trashed())->toBeTrue();
});

test('F-04: car detail JSON-LD escapes script closing tags to prevent stored XSS', function () {
    $car = makeSampleCar([
        'description' => 'Mobil mantap </script><svg onload=alert(1)> spesifikasi lengkap',
    ]);

    $this->get(route('cars.public.show', $car))
        ->assertOk()
        ->assertDontSee('</script><svg onload=alert(1)>', false)
        ->assertSee('\u003C\/script\u003E', false);
});

test('F-05: horizontal IDOR blocked — mechanic cannot view another mechanic assigned work order', function () {
    $mechA = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true]);
    $mechB = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $serviceB = Service::create([
        'ticket_number' => 'SRV-20261129-0201',
        'customer_id' => $customer->id,
        'assigned_mechanic_id' => $mechB->id,
        'vehicle_plate_number' => 'B 7701 PRO',
        'vehicle_model' => 'BMW M4',
        'vehicle_year' => 2024,
        'odometer_km' => 11000,
        'service_type' => 'regular',
        'service_date' => Carbon::tomorrow()->setTime(10, 0),
        'slot_hour' => 10,
        'complaint_notes' => 'Pemeriksaan berkala dan penggantian oli.',
        'status' => ServiceStatus::InProgress,
        'total_cost' => 0,
    ]);

    $this->actingAs($mechA)->get(route('services.show', $serviceB))->assertForbidden();
    $this->actingAs($mechA)->get(route('services.track', $serviceB))->assertForbidden();
    $this->actingAs($mechA)->getJson(route('services.status-stream', $serviceB))->assertForbidden();

    // Pemilik tugas (mechB) tetap boleh akses
    $this->actingAs($mechB)->get(route('services.show', $serviceB))->assertOk();
});

test('F-08, F-10, F-13, F-14, F-15, F-17, F-18 security & hardening regressions', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $salesA = User::factory()->create(['role' => UserRole::Sales, 'is_active' => true]);
    $salesB = User::factory()->create(['role' => UserRole::Sales, 'is_active' => true]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    // F-14: SecurityHeaders CSP directives & no unused jsdelivr
    $homeResp = $this->get('/');
    $csp = (string) $homeResp->headers->get('Content-Security-Policy');
    expect($csp)->toContain("object-src 'none'")
        ->and($csp)->toContain("base-uri 'self'")
        ->and($csp)->toContain("form-action 'self'")
        ->and($csp)->not->toContain('cdn.jsdelivr.net');

    // F-08: Notification backslash open redirect blocked
    $notifId = (string) Str::uuid();
    $customer->notifications()->create([
        'id' => $notifId,
        'type' => 'App\\Notifications\\TestDriveApproved',
        'data' => [
            'title' => 'Backslash redirect test',
            'message' => 'Uji keamanan',
            'url' => '/\\evil.example.com',
        ],
    ]);
    $this->actingAs($customer)
        ->get(route('notifications.read', $notifId))
        ->assertRedirect(route('notifications.index', [], false));

    // F-10: /media/{path} blocks .html files and adds nosniff + sandbox CSP
    $mediaDir = storage_path('app/public/cars');
    File::ensureDirectoryExists($mediaDir);
    $htmlProbe = $mediaDir.DIRECTORY_SEPARATOR.'probe-unsafe.html';
    $pngProbe = $mediaDir.DIRECTORY_SEPARATOR.'probe-safe.png';
    File::put($htmlProbe, '<html><body>unsafe</body></html>');
    File::put($pngProbe, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    try {
        $this->get('/media/cars/probe-unsafe.html')->assertNotFound();
        $okMedia = $this->get('/media/cars/probe-safe.png')->assertOk();
        expect((string) $okMedia->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    } finally {
        File::delete($htmlProbe);
        File::delete($pngProbe);
    }

    // F-13: Unassigned TestDrive approved by Sales A claims sales_id & viewLicense has no-store
    Storage::fake('local');
    $car = makeSampleCar();
    $simPath = UploadedFile::fake()->create('sim.jpg', 50, 'image/jpeg')->store('licenses', 'local');
    $td = TestDrive::create([
        'customer_id' => $customer->id,
        'car_id' => $car->id,
        'sales_id' => null,
        'preferred_date' => Carbon::now()->addDays(2),
        'driver_license_id' => 'SIM-SECRET-778899',
        'driver_license_image' => $simPath,
        'status' => TestDriveStatus::Requested,
    ]);

    $this->actingAs($salesA)->patchJson(route('test-drives.approve', $td))->assertOk();
    expect($td->fresh()->sales_id)->toBe($salesA->id);

    $this->actingAs($salesB)->get(route('test-drives.license', $td))->assertForbidden();
    $licenseResp = $this->actingAs($salesA)->get(route('test-drives.license', $td))->assertOk();
    expect((string) $licenseResp->headers->get('Cache-Control'))->toContain('no-store');
    expect((string) $licenseResp->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    // F-17: AuditObserver masks driver_license_id & handles >255 char User-Agent
    $audit = AuditLog::where('auditable_type', TestDrive::class)->where('auditable_id', $td->id)->first();
    expect($audit)->not->toBeNull();
    expect(json_encode($audit->new_values))->not->toContain('SIM-SECRET-778899');

    // F-15: UserController::store sets email_verified_at & role downgrade revokes remember_token
    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Sales Baru Verified',
        'email' => 'sales.verified@autocompany.id',
        'phone_number' => '081234561234',
        'role' => UserRole::Sales->value,
        'password' => 'PasswordKuat123!',
        'is_active' => '1',
    ])->assertRedirect(route('users.index'));

    $createdStaff = User::where('email', 'sales.verified@autocompany.id')->firstOrFail();
    expect($createdStaff->email_verified_at)->not->toBeNull();

    $createdStaff->forceFill(['remember_token' => 'old-remember-token'])->saveQuietly();
    $this->actingAs($admin)->put(route('users.update', $createdStaff), [
        'name' => 'Sales Baru Verified',
        'email' => 'sales.verified@autocompany.id',
        'phone_number' => '081234561234',
        'role' => UserRole::Mekanik->value,
        'is_active' => '1',
    ])->assertRedirect(route('users.index'));
    expect($createdStaff->fresh()->remember_token)->toBeNull();

    // F-18: Promo percentage > 100 rejected
    $this->actingAs($admin)->post(route('promos.store'), [
        'code' => 'OVER150PCT',
        'title' => 'Diskon Tidak Valid',
        'discount_type' => DiscountType::Percentage->value,
        'discount_value' => 150,
        'starts_at' => Carbon::now()->toDateString(),
        'ends_at' => Carbon::now()->addDays(5)->toDateString(),
    ])->assertSessionHasErrors('discount_value');
});

test('UX & branding regressions: dynamic site title, car detail toast z-[60], clean empty state, and settings on receipt', function () {
    Setting::set('seo.site_name', 'Dealer Pro Prestige', 'seo');
    Setting::set('seo.tagline', 'Showroom Otomotif Terpercaya', 'seo');

    // Empty showroom tidak boleh membocorkan jargon developer "jalankan seeder"
    $this->get('/')
        ->assertOk()
        ->assertDontSee('jalankan seeder')
        ->assertSee('<title>Dealer Pro Prestige', false);

    $car = makeSampleCar(['meta_title' => 'Porsche Khusus Meta Title']);

    // Homepage <title> tidak boleh dibajak oleh meta_title mobil pertama
    $this->get('/')
        ->assertOk()
        ->assertDontSee('<title>Porsche Khusus Meta Title</title>', false)
        ->assertSee('<title>Dealer Pro Prestige', false);

    // /cars/{slug} toast container wajib menggunakan z-[60] (bukan z-40)
    $this->get(route('cars.public.show', $car))
        ->assertOk()
        ->assertSee('role="status" aria-live="polite" class="fixed top-20 right-4 sm:right-6 z-[60]', false)
        ->assertDontSee('XYZ Motors');

    // Pengaturan seo.site_name & seo.tagline harus tercermin di halaman E-Ticket
    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $service = Service::create([
        'ticket_number' => 'SRV-20261129-0999',
        'customer_id' => $customer->id,
        'vehicle_plate_number' => 'B 9999 PRO',
        'vehicle_model' => 'Porsche 911',
        'vehicle_year' => 2025,
        'odometer_km' => 1000,
        'service_type' => 'regular',
        'service_date' => Carbon::tomorrow()->setTime(10, 0),
        'slot_hour' => 10,
        'complaint_notes' => 'Inspeksi awal kendaraan baru.',
        'status' => ServiceStatus::Pending,
        'total_cost' => 0,
    ]);

    $this->get(route('ticket.receipt', ['ticket' => $service->ticket_number]))
        ->assertOk()
        ->assertSee('Dealer Pro Prestige')
        ->assertSee('Showroom Otomotif Terpercaya');
});

test('upload validation rejects non-image payloads on test drive SIM and car hero endpoints', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'is_active' => true]);
    $car = makeSampleCar();

    $fakeSvgAsPng = UploadedFile::fake()->createWithContent('evil.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $fakePhp = UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1; ?>');

    // Test Drive SIM menolak file non-gambar / PHP / SVG
    $this->postJson(route('test-drive.store'), [
        'customer_name' => 'Penguji Upload',
        'customer_phone' => '081234560000',
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->format('Y-m-d H:i:s'),
        'driver_license_id' => 'SIM-UPLOAD-01',
        'driver_license_image' => $fakePhp,
    ])->assertStatus(422)->assertJsonValidationErrors('driver_license_image');

    $this->postJson(route('test-drive.store'), [
        'customer_name' => 'Penguji Upload',
        'customer_phone' => '081234560000',
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->format('Y-m-d H:i:s'),
        'driver_license_id' => 'SIM-UPLOAD-02',
        'driver_license_image' => $fakeSvgAsPng,
    ])->assertStatus(422)->assertJsonValidationErrors('driver_license_image');

    // Car CRUD menolak hero_image non-gambar dan meta_description > 255 / stock > 65535
    $this->actingAs($admin)->post(route('cars.store'), [
        'brand' => 'Honda',
        'model_name' => 'NSX',
        'year' => 2025,
        'category' => CarCategory::Sports->value,
        'color_name' => 'Red',
        'color_hex' => '#dc2626',
        'price' => 2500000000,
        'stock_quantity' => 70000,
        'hero_image' => $fakeSvgAsPng,
        'meta_description' => str_repeat('a', 300),
    ])->assertSessionHasErrors(['hero_image', 'stock_quantity', 'meta_description']);
});

test('ServiceStatus and TestDriveStatus state machines enforce exact transition matrices', function () {
    $expectedService = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed'],
        'completed' => [],
        'cancelled' => [],
    ];

    foreach (ServiceStatus::cases() as $from) {
        foreach (ServiceStatus::cases() as $to) {
            $shouldAllow = in_array($to->value, $expectedService[$from->value], true);
            expect($from->canTransitionTo($to))->toBe($shouldAllow, "ServiceStatus {$from->value} -> {$to->value}");
        }
    }

    $expectedTd = [
        'requested' => ['approved', 'rejected', 'cancelled'],
        'approved' => ['completed', 'cancelled'],
        'rejected' => [],
        'completed' => [],
        'cancelled' => [],
    ];

    foreach (TestDriveStatus::cases() as $from) {
        foreach (TestDriveStatus::cases() as $to) {
            $shouldAllow = in_array($to->value, $expectedTd[$from->value], true);
            expect($from->canTransitionTo($to))->toBe($shouldAllow, "TestDriveStatus {$from->value} -> {$to->value}");
        }
    }
});

test('public pages maintain Dealer Pro branding without legacy XYZ Motors leaks', function () {
    $car = makeSampleCar();
    $publicUrls = [
        '/',
        route('cars.public.show', $car, false),
        '/contact',
        '/privacy-policy',
        '/terms-of-service',
        '/login',
        '/logind',
    ];

    foreach ($publicUrls as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee('Dealer Pro')
            ->assertDontSee('XYZ Motors');
    }

    // Pastikan TestDriveSeeder tidak lagi mengandung kalimat 'Lead dummy'
    expect(file_get_contents(database_path('seeders/TestDriveSeeder.php')))
        ->not->toContain('Lead dummy');
});
