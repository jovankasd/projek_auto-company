<?php

namespace App\Notifications;

use App\Models\Service;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServiceStarted extends Notification implements ShouldQueue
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
            ->subject('Pengerjaan Dimulai: '.$this->service->ticket_number)
            ->greeting('Halo, '.$notifiable->name.'!')
            ->line('Kendaraan Anda '.$this->service->vehicle_model.' ('.$this->service->vehicle_plate_number.') saat ini sedang dalam proses pengerjaan oleh tim Teknisi Bengkel.')
            ->line('Tiket Servis: '.$this->service->ticket_number)
            ->action('Pantau Progres & E-Ticket', $url)
            ->line('Anda dapat melihat rincian pembaruan suku cadang dan log pengerjaan secara langsung.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Pengerjaan Servis Dimulai',
            'message' => 'Teknisi Bengkel telah memulai pengerjaan unit '.$this->service->vehicle_model.' ('.$this->service->ticket_number.')',
            'url' => '/dashboard/services/'.$this->service->id,
            'icon' => 'clock',
            'color' => 'amber',
            'service_id' => $this->service->id,
            'ticket_number' => $this->service->ticket_number,
        ];
    }

    public function toWhatsApp(object $notifiable): string
    {
        $url = route('ticket.receipt', ['ticket' => $this->service->ticket_number]);

        return "Halo {$notifiable->name},\nKendaraan Anda ({$this->service->vehicle_model} - {$this->service->vehicle_plate_number}) dengan tiket *{$this->service->ticket_number}* sedang dikerjakan oleh tim Teknisi Bengkel. Pantau langsung di: ".$url;
    }
}
