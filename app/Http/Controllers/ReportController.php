<?php

namespace App\Http\Controllers;

use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Models\Car;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TestDrive;
use App\Models\User;
use App\Notifications\ExecutiveReportNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        if (! $user->isSuperAdmin() && ! $user->isOwner()) {
            abort(403, 'Akses ditolak.');
        }

        try {
            $parsedStart = Carbon::parse((string) $request->input('start_date', Carbon::now()->startOfMonth()->toDateString()));
        } catch (\Throwable) {
            $parsedStart = Carbon::now()->startOfMonth();
        }

        try {
            $parsedEnd = Carbon::parse((string) $request->input('end_date', Carbon::now()->endOfMonth()->toDateString()));
        } catch (\Throwable) {
            $parsedEnd = Carbon::now()->endOfMonth();
        }

        if ($parsedStart->gt($parsedEnd)) {
            [$parsedStart, $parsedEnd] = [$parsedEnd, $parsedStart];
        }

        $startDate = $parsedStart->toDateString();
        $endDate = $parsedEnd->toDateString();

        // 1. Service Stats
        $serviceQuery = Service::whereBetween('service_date', [
            $parsedStart->copy()->startOfDay(),
            $parsedEnd->copy()->endOfDay(),
        ]);

        $totalServices = (clone $serviceQuery)->count();
        $completedServices = (clone $serviceQuery)->where('status', ServiceStatus::Completed)->count();
        $totalRevenue = (clone $serviceQuery)->where('status', ServiceStatus::Completed)->sum('total_cost');

        $servicesByType = (clone $serviceQuery)
            ->select('service_type', DB::raw('count(*) as count'))
            ->groupBy('service_type')
            ->pluck('count', 'service_type');

        // 2. Test Drive Stats
        $testDriveQuery = TestDrive::whereBetween('preferred_date', [
            Carbon::parse($startDate)->startOfDay(),
            Carbon::parse($endDate)->endOfDay(),
        ]);

        $totalTestDrives = (clone $testDriveQuery)->count();
        $testDrivesByStatus = (clone $testDriveQuery)
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status');

        // 3. Mechanic Performance (1 query via withCount, bebas N+1)
        $rangeStart = $parsedStart->copy()->startOfDay();
        $rangeEnd = $parsedEnd->copy()->endOfDay();

        $mechanics = User::where('role', UserRole::Mekanik)
            ->withCount([
                'assignedServices as assigned_count' => fn ($q) => $q->whereBetween('service_date', [$rangeStart, $rangeEnd]),
                'assignedServices as completed_count' => fn ($q) => $q->where('status', ServiceStatus::Completed)->whereBetween('service_date', [$rangeStart, $rangeEnd]),
            ])
            ->get()
            ->map(fn (User $mechanic): array => [
                'name' => $mechanic->name,
                'assigned' => (int) ($mechanic->assigned_count ?? 0),
                'completed' => (int) ($mechanic->completed_count ?? 0),
            ]);

        // 4. Most popular cars for test drive
        $popularCars = Car::withCount(['testDrives' => function ($q) use ($startDate, $endDate) {
            $q->whereBetween('preferred_date', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ]);
        }])->orderByDesc('test_drives_count')->take(5)->get();

        return view('dashboard.reports.index', compact(
            'startDate',
            'endDate',
            'totalServices',
            'completedServices',
            'totalRevenue',
            'servicesByType',
            'totalTestDrives',
            'testDrivesByStatus',
            'mechanics',
            'popularCars'
        ));
    }

    /**
     * Kepala Cabang memverifikasi dan mengirimkan laporan keseluruhan resmi ke Owner.
     */
    public function submitToOwner(Request $request): RedirectResponse
    {
        $user = auth()->user();
        if (! $user->isSuperAdmin()) {
            abort(403, 'Hanya Kepala Cabang yang berhak memverifikasi dan mengirimkan laporan ke Owner.');
        }

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $note = trim((string) ($validated['note'] ?? '')) !== ''
            ? trim((string) $validated['note'])
            : 'Laporan operasional seluruh divisi (Sales Executive, Teknisi Bengkel, dan Layanan Pelanggan) telah diverifikasi lengkap.';

        // Pastikan akun Owner aktif tersedia sebelum mengirim laporan
        $owners = User::where('role', UserRole::Owner)->where('is_active', true)->get();
        if ($owners->isEmpty()) {
            return back()->with('error', 'Belum ada akun Owner aktif yang dapat menerima laporan eksekutif.');
        }

        // Simpan catatan waktu pengiriman
        Setting::set('last_report_submitted_at', now()->toDateTimeString(), 'reports');
        Setting::set('last_report_submitted_by', $user->name, 'reports');
        Setting::set('last_report_note', $note, 'reports');

        $summary = [
            'total_services' => Service::where('status', ServiceStatus::Completed)->count(),
            'available_cars' => Car::available()->count(),
            'total_test_drives' => TestDrive::count(),
            'total_revenue' => (float) Service::where('status', ServiceStatus::Completed)->sum('total_cost'),
        ];

        // Kirimkan notifikasi ke semua akun Owner aktif
        foreach ($owners as $owner) {
            try {
                $owner->notify(new ExecutiveReportNotification(
                    title: 'Laporan Eksekutif Terpadu Dikirim oleh Kepala Cabang',
                    message: "Kepala Cabang ({$user->name}) telah memverifikasi dan mengirimkan laporan operasional (Sales Executive, Teknisi Bengkel, Pelanggan).",
                    url: route('dashboard'),
                    summary: $summary
                ));
            } catch (\Throwable $e) {
                Log::warning('[ReportController::submitToOwner] Gagal mengirim notifikasi laporan eksekutif ke Owner.', [
                    'owner_id' => $owner->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return back()->with('success', 'Laporan operasional seluruh divisi berhasil diverifikasi & dikirimkan ke Owner!');
    }
}
