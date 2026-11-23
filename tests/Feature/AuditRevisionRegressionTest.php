<?php

use App\Enums\CarCategory;
use App\Enums\DiscountType;
use App\Enums\ServiceStatus;
use App\Enums\TestDriveStatus;
use App\Enums\UserRole;
use App\Models\Car;
use App\Models\Promo;
use App\Models\Service;
use App\Models\TestDrive;
use App\Models\User;
use App\Services\QrSvgGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('user roles expose finalized Indonesian dealership labels', function () {
    expect(UserRole::Owner->label())->toBe('Owner');
    expect(UserRole::SuperAdmin->label())->toBe('Kepala Cabang');
    expect(UserRole::Sales->label())->toBe('Sales Executive');
    expect(UserRole::Mekanik->label())->toBe('Teknisi Bengkel');
    expect(UserRole::Customer->label())->toBe('Pelanggan');
});

test('printable E-Ticket receipt and PDF download work for both service and test drive tickets', function () {
    $customer = User::factory()->create([
        'name' => 'Raka Pratama',
        'phone_number' => '081234561122',
        'role' => UserRole::Customer,
    ]);

    $car = Car::create([
        'slug' => 'bmw-m4-competition-2026',
        'brand' => 'BMW',
        'model_name' => 'M4 Competition',
        'year' => 2026,
        'category' => CarCategory::Sports,
        'color_name' => 'Isle of Man Green',
        'color_hex' => '#14532d',
        'price' => 2450000000,
        'stock_quantity' => 2,
        'engine_specs' => ['power' => '510 HP', 'torque' => '650 Nm'],
        'is_available' => true,
        'sort_order' => 1,
    ]);

    $service = Service::create([
        'ticket_number' => 'SRV-20261123-0042',
        'customer_id' => $customer->id,
        'vehicle_plate_number' => 'B 4242 PRO',
        'vehicle_model' => 'BMW M4 Competition',
        'vehicle_year' => 2026,
        'odometer_km' => 5000,
        'service_type' => 'regular',
        'service_date' => Carbon::now()->addDays(2),
        'slot_hour' => 10,
        'complaint_notes' => 'Servis berkala pertama 5.000 km dan cek rem.',
        'status' => ServiceStatus::Pending,
        'total_cost' => 0,
    ]);

    $testDrive = TestDrive::create([
        'customer_id' => $customer->id,
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(3)->setTime(11, 0),
        'driver_license_id' => 'SIM-A-99887766',
        'pickup_location' => 'Showroom Pusat Dealer Pro',
        'status' => TestDriveStatus::Requested,
    ]);

    // 1. HTML Printable E-Ticket (Service)
    $this->get(route('ticket.receipt', ['ticket' => $service->ticket_number]))
        ->assertOk()
        ->assertSee('SRV-20261123-0042')
        ->assertSee('Raka Pratama')
        ->assertSee('B 4242 PRO')
        ->assertSee('Servis Berkala / Tune-Up')
        ->assertSee('images/logo.jpg', false)
        ->assertSee('<svg', false);

    // 2. PDF Download (Service)
    $pdfService = $this->get(route('ticket.pdf', ['ticket' => $service->ticket_number]));
    $pdfService->assertOk();
    expect($pdfService->headers->get('content-type'))->toContain('application/pdf');
    expect($pdfService->getContent())->toContain('/Image');

    // 3. HTML Printable E-Ticket & PDF (Test Drive)
    $this->get(route('ticket.receipt', ['ticket' => $testDrive->ticket_number]))
        ->assertOk()
        ->assertSee((string) $testDrive->ticket_number)
        ->assertSee('BMW M4 Competition')
        ->assertSee('images/logo.jpg', false)
        ->assertSee('<svg', false);

    $pdfTd = $this->get(route('ticket.pdf', ['ticket' => $testDrive->ticket_number]));
    $pdfTd->assertOk();
    expect($pdfTd->headers->get('content-type'))->toContain('application/pdf');

    // 4. Lost Ticket Recovery via phone number (normalized 08/628)
    $findResp = $this->getJson(route('ticket.find', ['phone' => '6281234561122']));
    $findResp->assertOk()
        ->assertJsonPath('found', true);
    $foundCodes = collect($findResp->json('tickets'))->pluck('ticket_number')->all();
    expect($foundCodes)->toContain('SRV-20261123-0042');
    expect($foundCodes)->toContain((string) $testDrive->ticket_number);
});

test('logged-in staff can submit walk-in service booking and test drive without 403 and promo code increments usage', function () {
    $sales = User::factory()->create([
        'name' => 'Budi Santoso',
        'role' => UserRole::Sales,
        'is_active' => true,
    ]);

    $car = Car::create([
        'slug' => 'porsche-taycan-2026',
        'brand' => 'Porsche',
        'model_name' => 'Taycan Turbo',
        'year' => 2026,
        'category' => CarCategory::EV,
        'color_name' => 'Frozen Blue',
        'color_hex' => '#3b82f6',
        'price' => 3200000000,
        'stock_quantity' => 2,
        'engine_specs' => ['power' => '680 HP'],
        'is_available' => true,
        'sort_order' => 1,
    ]);

    $promo = Promo::create([
        'code' => 'DEALERPRO10',
        'title' => 'Cashback Spesial EV',
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 10,
        'car_id' => $car->id,
        'starts_at' => Carbon::now()->subDay(),
        'ends_at' => Carbon::now()->addDays(10),
        'max_usage' => 5,
        'used_count' => 0,
        'is_active' => true,
    ]);

    // Staff submits test drive for walk-in guest with valid promo code
    $tdResponse = $this->actingAs($sales)->postJson(route('test-drive.store'), [
        'customer_name' => 'Dewi Walk-In',
        'customer_phone' => '081377778888',
        'car_id' => $car->id,
        'preferred_date' => Carbon::now()->addDays(2)->setTime(11, 0)->format('Y-m-d H:i:s'),
        'driver_license_id' => 'SIM-DEWI-12345',
        'promo_code' => 'dealerpro10',
    ]);

    $tdResponse->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('summary.customer_name', 'Dewi Walk-In')
        ->assertJsonPath('summary.promo_code', 'DEALERPRO10');

    expect($promo->fresh()->used_count)->toBe(1);

    // Staff submits service booking for walk-in guest
    $srvResponse = $this->actingAs($sales)->postJson(route('service-booking.store'), [
        'customer_name' => 'Hendra Walk-In',
        'customer_phone' => '081366669999',
        'vehicle_plate_number' => 'B 7788 WIK',
        'vehicle_model' => 'Porsche Taycan Turbo',
        'vehicle_year' => 2026,
        'odometer_km' => 8000,
        'service_type' => 'inspection',
        'service_date' => Carbon::now()->addDays(2)->format('Y-m-d'),
        'slot_hour' => 10,
        'complaint_notes' => 'Inspeksi baterai dan pengecekan rem berkala.',
    ]);

    $srvResponse->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('summary.customer_name', 'Hendra Walk-In');
});

test('resolveGuestCustomer never hijacks or restores an internal staff account', function () {
    $staff = User::factory()->create([
        'name' => 'Kepala Cabang Utama',
        'email' => 'cabang@autocompany.id',
        'role' => UserRole::SuperAdmin,
        'is_active' => true,
    ]);
    $staff->delete(); // Soft-deleted staff

    $resolved = User::resolveGuestCustomer('Tamu Iseng', '081299990000', 'cabang@autocompany.id');

    expect($resolved->id)->not->toBe($staff->id);
    expect($resolved->role)->toBe(UserRole::Customer);
    expect($resolved->is_active)->toBeFalse();
    expect(User::withTrashed()->find($staff->id)?->trashed())->toBeTrue();
});

test('car catalog upload, media fallback route, gallery removal, view count, and reorder cache flush work end-to-end', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);

    // Upload car with fake PNG bytes
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $heroFile = UploadedFile::fake()->createWithContent('civic-hero.png', $pngBytes);
    $galleryFile = UploadedFile::fake()->createWithContent('civic-interior.png', $pngBytes);

    $response = $this->actingAs($admin)->post(route('cars.store'), [
        'brand' => 'Honda',
        'model_name' => 'Civic RS Turbo',
        'year' => 2026,
        'category' => CarCategory::Sedan->value,
        'color_name' => 'Ignite Red',
        'color_hex' => '#dc2626',
        'price' => 616500000,
        'stock_quantity' => 4,
        'hero_image' => $heroFile,
        'gallery_images' => [$galleryFile],
        'is_available' => '1',
    ]);

    $response->assertRedirect(route('cars.index'));

    $car = Car::where('brand', 'Honda')->where('model_name', 'Civic RS Turbo')->firstOrFail();
    $heroRelative = str_starts_with((string) $car->hero_image_transparent, 'storage/')
        ? substr((string) $car->hero_image_transparent, 8)
        : ltrim((string) $car->hero_image_transparent, '/');
    $galleryRawPath = $car->gallery_images[0] ?? '';

    try {
        expect($car->hero_image_transparent)->toStartWith('storage/cars/');
        expect(Storage::disk('public')->exists($heroRelative))->toBeTrue();
        expect($car->gallery_images)->toHaveCount(1);

        // Fallback media route serves uploaded file and blocks traversal
        $this->get(route('media.public', ['path' => $heroRelative]))->assertOk();
        $this->get('/media/../.env')->assertNotFound();

        // Public car detail increments view_count and renders hero image URL
        $initialViews = (int) $car->view_count;
        $this->get(route('cars.public.show', $car))
            ->assertOk()
            ->assertSee($car->hero_image_url, false);
        expect($car->fresh()->view_count)->toBe($initialViews + 1);

        // Gallery removal via update removes image from DB and disk
        $this->actingAs($admin)->put(route('cars.update', $car), [
            'brand' => 'Honda',
            'model_name' => 'Civic RS Turbo',
            'year' => 2026,
            'category' => CarCategory::Sedan->value,
            'color_name' => 'Ignite Red',
            'color_hex' => '#dc2626',
            'price' => 616500000,
            'stock_quantity' => 4,
            'is_available' => '1',
            'remove_gallery_images' => [$galleryRawPath],
        ])->assertRedirect(route('cars.index'));
        expect($car->fresh()->gallery_images)->toHaveCount(0);

        // Reorder invalidates showroom_cars cache
        Cache::put('showroom_cars', collect([$car]), 300);
        $this->actingAs($admin)->postJson(route('cars.reorder'), [
            'order' => [['id' => $car->id, 'sort_order' => 2]],
        ])->assertOk();
        expect(Cache::has('showroom_cars'))->toBeFalse();
    } finally {
        Storage::disk('public')->delete($heroRelative);
        if ($galleryRawPath !== '') {
            $galRelative = str_starts_with($galleryRawPath, 'storage/')
                ? substr($galleryRawPath, 8)
                : ltrim($galleryRawPath, '/');
            Storage::disk('public')->delete($galRelative);
        }
    }
});

test('mechanic starting an unassigned service auto-assigns themselves and staff cannot self-delete profile', function () {
    $mechanic = User::factory()->create(['role' => UserRole::Mekanik, 'is_active' => true]);
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $service = Service::create([
        'ticket_number' => 'SRV-20261123-0099',
        'customer_id' => $customer->id,
        'assigned_mechanic_id' => null,
        'vehicle_plate_number' => 'B 9900 AUT',
        'vehicle_model' => 'Toyota Supra',
        'vehicle_year' => 2025,
        'odometer_km' => 10000,
        'service_type' => 'regular',
        'service_date' => Carbon::now()->addDay(),
        'slot_hour' => 9,
        'complaint_notes' => 'Cek mesin dan ganti oli rutin.',
        'status' => ServiceStatus::Confirmed,
        'total_cost' => 0,
    ]);

    $this->actingAs($mechanic)->patch(route('services.update-status', $service), [
        'status' => ServiceStatus::InProgress->value,
    ])->assertRedirect();

    expect($service->fresh()->assigned_mechanic_id)->toBe($mechanic->id);

    // Staff cannot self-delete profile
    $this->actingAs($mechanic)->delete('/profile', [
        'password' => 'password',
    ])->assertRedirect('/profile');
    expect($mechanic->fresh())->not->toBeNull();
});

test('qr svg generator creates valid deterministic SVG markup without GD extension', function () {
    $svg = QrSvgGenerator::svg('https://dealerpro.id/tiket/SRV-20261123-0001/bukti', 140);
    expect($svg)->toStartWith('<svg ')->toContain('<path d="M')->toContain('</svg>');
});
