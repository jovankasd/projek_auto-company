<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Setting;
use Illuminate\Support\Carbon;

class BookingSlotValidator
{
    private const MAX_PER_SLOT = 3;

    /**
     * Sisa kuota slot jam tertentu.
     *
     * Note: Pengecekan ini membaca jumlah record aktif tanpa row/gap lock; lihat ADR-003
     * untuk catatan peningkatan lock transaksi pada skenario konkurensi tinggi.
     */
    public function getRemainingQuota(string $serviceDate, int $slotHour, bool $forUpdate = false): int
    {
        $parsed = Carbon::parse($serviceDate);
        $query = Service::whereBetween('service_date', [$parsed->copy()->startOfDay(), $parsed->copy()->endOfDay()])
            ->where('slot_hour', $slotHour)
            ->whereNotIn('status', ['cancelled']);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $count = $query->count();

        return max(0, $this->getMaxPerSlot() - $count);
    }

    /**
     * Validasi kuota slot jam (BR-02: maks 3 kendaraan per slot_hour).
     */
    public function isSlotAvailable(string $serviceDate, int $slotHour, bool $forUpdate = false): bool
    {
        return $this->getRemainingQuota($serviceDate, $slotHour, $forUpdate) > 0;
    }

    /**
     * Validasi anti double-booking plat + jam sama (BR-04).
     */
    public function isPlateAvailable(string $serviceDate, int $slotHour, string $plate, bool $forUpdate = false): bool
    {
        $parsed = Carbon::parse($serviceDate);
        $query = Service::whereBetween('service_date', [$parsed->copy()->startOfDay(), $parsed->copy()->endOfDay()])
            ->where('slot_hour', $slotHour)
            ->where('vehicle_plate_number', strtoupper($plate))
            ->whereNotIn('status', ['cancelled']);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return ! $query->exists();
    }

    public function getMaxPerSlot(): int
    {
        return max(1, (int) Setting::get('booking.max_per_slot', self::MAX_PER_SLOT));
    }
}
