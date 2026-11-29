<?php

namespace App\Notifications;

use App\Models\Service;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServiceCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Service $service
    ) {}

    /**
     * @return array<int, string|class-string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (! ($notifiable instanceof User && $notifiable->isGeneratedGuestEmail())) {
            $channels[] = 'mail';
        }
        if (config('services.whatsapp.enabled', false)) {
            $channels[] = WhatsAppChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('ticket.receipt', ['ticket' => $this->service->ticket_number]);

        return (new MailMessage)
            ->subject('Booking Servis Diterima: '.$this->service->ticket_number)
            ->greeting('Halo, '.$notifiable->name.'!')
            ->line('Booking servis berkala Anda telah berhasil kami terima di Dealer Pro (AUTO COMPANY).')
            ->line('Nomor Tiket: '.$this->service->ticket_number)
            ->line('Unit Kendaraan: '.$this->service->vehicle_model.' ('.$this->service->vehicle_plate_number.')')
            ->line('Jadwal: '.$this->service->service_date->translatedFormat('l, d F Y').' pukul '.sprintf('%02d:00', $this->service->slot_hour).' WIB')
            ->action('Lihat & Cetak E-Ticket', $url)
            ->line('Tim kami akan segera memverifikasi dan menyiapkan slot pengerjaan Anda.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Booking Servis Diterima',
            'message' => 'Tiket '.$this->service->ticket_number.' - '.$this->service->vehicle_model.' ('.$this->service->vehicle_plate_number.')',
            'url' => '/dashboard/services/'.$this->service->id,
            'icon' => 'wrench',
            'color' => 'blue',
            'service_id' => $this->service->id,
            'ticket_number' => $this->service->ticket_number,
        ];
    }

    public function toWhatsApp(object $notifiable): string
    {
        $url = route('ticket.receipt', ['ticket' => $this->service->ticket_number]);

        return "Halo {$notifiable->name},\nBooking servis Anda di Dealer Pro (AUTO COMPANY) telah diterima dengan nomor tiket *{$this->service->ticket_number}* untuk unit {$this->service->vehicle_model} ({$this->service->vehicle_plate_number}). Jadwal: {$this->service->service_date->translatedFormat('d M Y')} jam ".sprintf('%02d:00', $this->service->slot_hour).' WIB. Lihat & cetak E-Ticket: '.$url;
    }
}
