<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromoController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceBookingController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SparePartController;
use App\Http\Controllers\TestDriveController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Halaman Publik
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/media/{path}', [HomeController::class, 'servePublicMedia'])
    ->where('path', '.*')
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        EnsureUserIsActive::class,
    ])
    ->name('media.public');
Route::get('/track-ticket', [HomeController::class, 'trackTicket'])->middleware('throttle:30,1')->name('ticket.track');
Route::get('/find-tickets', [HomeController::class, 'findTickets'])->middleware('throttle:20,1')->name('ticket.find');
Route::get('/tiket/{ticket}/bukti', [HomeController::class, 'ticketReceipt'])->middleware('throttle:60,1')->name('ticket.receipt');
Route::get('/tiket/{ticket}/pdf', [HomeController::class, 'ticketPdf'])->middleware('throttle:30,1')->name('ticket.pdf');
Route::get('/cars/{car:slug}', [HomeController::class, 'showCar'])->name('cars.public.show');
Route::get('/contact', [HomeController::class, 'contact'])->name('contact.index');
Route::get('/kontak', [HomeController::class, 'contact']);
Route::post('/contact', [HomeController::class, 'storeContact'])->middleware('throttle:5,1')->name('contact.store');

// Halaman Kepercayaan & Legal
Route::get('/privacy-policy', [HomeController::class, 'privacyPolicy'])->name('privacy-policy');
Route::get('/kebijakan-privasi', [HomeController::class, 'privacyPolicy']);
Route::get('/terms-of-service', [HomeController::class, 'termsOfService'])->name('terms-of-service');
Route::get('/syarat-dan-ketentuan', [HomeController::class, 'termsOfService']);

// SEO Sitemap & Robots
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/robots.txt', function () {
    $content = file_exists(public_path('robots.txt'))
        ? file_get_contents(public_path('robots.txt'))
        : "User-agent: *\nDisallow: /dashboard\nSitemap: ".url('/sitemap.xml');

    $content = str_replace('http://localhost/sitemap.xml', url('/sitemap.xml'), $content);

    return response($content, 200, ['Content-Type' => 'text/plain']);
});

Route::post('/test-drive', [TestDriveController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('test-drive.store');

Route::post('/service-booking', [ServiceBookingController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('service-booking.store');

Route::middleware(['auth', 'verified'])->prefix('dashboard')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('my-services', [ServiceController::class, 'myServices'])->middleware('role:customer')->name('services.my');
    Route::get('my-services/{service}', [ServiceController::class, 'track'])->name('services.track');
    Route::get('my-test-drives', [TestDriveController::class, 'myTestDrives'])->middleware('role:customer')->name('test-drives.my');
    Route::get('services/{service}', [ServiceController::class, 'show'])->name('services.show');
    Route::get('services/{service}/status-stream', [ServiceController::class, 'statusStream'])->name('services.status-stream');
    Route::patch('services/{service}/cancel', [ServiceController::class, 'cancel'])->name('services.cancel');
    Route::patch('test-drives/{testDrive}/cancel', [TestDriveController::class, 'cancel'])->name('test-drives.cancel');

    // Notification Center Routes
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::match(['GET', 'PATCH'], 'notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');

    Route::get('test-drives/{testDrive}/license', [TestDriveController::class, 'viewLicense'])->name('test-drives.license');

    Route::middleware('role:sales,super_admin')->group(function () {
        Route::post('cars/reorder', [CarController::class, 'reorder'])->name('cars.reorder');
        Route::patch('cars/{slug}/restore', [CarController::class, 'restore'])->name('cars.restore');
        Route::resource('cars', CarController::class);
        Route::patch('promos/{id}/restore', [PromoController::class, 'restore'])->name('promos.restore');
        Route::resource('promos', PromoController::class)->except(['show']);
        Route::patch('test-drives/{testDrive}/approve', [TestDriveController::class, 'approve'])->name('test-drives.approve');
        Route::patch('test-drives/{testDrive}/reject', [TestDriveController::class, 'reject'])->name('test-drives.reject');
        Route::patch('test-drives/{testDrive}/complete', [TestDriveController::class, 'complete'])->name('test-drives.complete');
    });

    Route::middleware('role:super_admin,mekanik')->group(function () {
        Route::patch('spare-parts/{slug}/restore', [SparePartController::class, 'restore'])->name('spare-parts.restore');
        Route::resource('spare-parts', SparePartController::class);
    });

    Route::middleware('role:mekanik,super_admin')->group(function () {
        Route::patch('services/{service}/status', [ServiceController::class, 'updateStatus'])->name('services.update-status');
        Route::post('services/{service}/items', [ServiceController::class, 'addItem'])->name('services.add-item');
        Route::delete('services/{service}/items/{item}', [ServiceController::class, 'removeItem'])->name('services.remove-item');
    });

    Route::get('reports', [ReportController::class, 'index'])->middleware('role:super_admin,owner')->name('reports.index');
    Route::post('reports/submit-to-owner', [ReportController::class, 'submitToOwner'])->middleware('role:super_admin')->name('reports.submit-to-owner');

    Route::middleware('role:super_admin')->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::patch('settings', [SettingController::class, 'update'])->name('settings.update');
        Route::patch('services/{service}/assign', [ServiceController::class, 'assignMechanic'])->name('services.assign');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
