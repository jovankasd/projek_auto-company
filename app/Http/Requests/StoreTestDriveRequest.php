<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTestDriveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'car_id' => ['required', 'integer', Rule::exists('cars', 'id')->where('is_available', true)->whereNull('deleted_at')],
            'preferred_date' => ['required', 'date', 'after:now', 'before:+90 days'],
            'driver_license_id' => ['required', 'string', 'min:5', 'max:50'],
            'driver_license_image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=4096,max_height=4096', 'max:5120'],
            'pickup_location' => ['nullable', 'string', 'max:255'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'car_id.required' => 'Pilihan mobil wajib dipilih.',
            'car_id.exists' => 'Mobil yang dipilih tidak valid atau sedang tidak tersedia.',
            'preferred_date.required' => 'Tanggal jadwal test drive wajib diisi.',
            'preferred_date.after' => 'Jadwal test drive tidak boleh sebelum waktu saat ini.',
            'preferred_date.before' => 'Jadwal test drive maksimal 90 hari ke depan.',
            'driver_license_id.required' => 'Nomor Surat Izin Mengemudi (SIM) wajib diisi.',
            'driver_license_id.min' => 'Nomor SIM minimal 5 karakter.',
            'driver_license_image.image' => 'Berkas foto SIM harus berupa gambar.',
            'driver_license_image.max' => 'Ukuran foto SIM maksimal 5MB.',
        ];
    }
}
