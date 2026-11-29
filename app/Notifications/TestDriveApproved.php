<?php

namespace App\Notifications;

use App\Models\TestDrive;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TestDriveApproved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public TestDrive $testDrive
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
        $carModel = $this->testDrive->car->model_name ?? 'Unit Kendaraan';
        $salesName = $this->testDrive->sales ? $this->testDrive->sales->name : 'Sales Executive';
        $url = $this->testDrive->ticket_number
            ? route('ticket.receipt', ['ticket' => $this->testDrive->ticket_number])
            : url('/');

        return (new MailMessage)
            ->subject('Jadwal Test Drive Disetujui: '.$carModel)
            ->greeting('Halo, '.$notifiable->name.'!')
            ->line('Selamat! Pengajuan test drive Anda untuk unit '.$carModel.' telah disetujui.')
            ->line('Nomor Tiket: '.($this->testDrive->ticket_number ?? '-'))
            ->line('Jadwal Pelaksanaan: '.$this->testDrive->preferred_date->translatedFormat('l, d F Y • H:i').' WIB')
            ->line('Sales Executive Pendamping: '.$salesName)
            ->line('Lokasi: '.($this->testDrive->pickup_location ?? 'Showroom Resmi Dealer Pro (AUTO COMPANY)'))
            ->action('Lihat & Cetak E-Ticket', $url)
            ->line('Harap membawa SIM A asli yang masih berlaku saat kehadiran.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $carModel = $this->testDrive->car->model_name ?? 'Mobil';

        return [
            'title' => 'Pengajuan Test Drive Disetujui',
            'message' => 'Pengajuan test drive unit '.$carModel.' telah disetujui untuk tanggal '.$this->testDrive->preferred_date->translatedFormat('d M Y'),
            'url' => '/dashboard/my-test-drives',
            'icon' => 'check-circle',
            'color' => 'emerald',
            'test_drive_id' => $this->testDrive->id,
        ];
    }

    public function toWhatsApp(object $notifiable): string
    {
        $carModel = $this->testDrive->car->model_name ?? 'Mobil';
        $salesName = $this->testDrive->sales ? $this->testDrive->sales->name : 'Sales Executive';
        $url = $this->testDrive->ticket_number
            ? route('ticket.receipt', ['ticket' => $this->testDrive->ticket_number])
            : url('/');

        return "Halo {$notifiable->name},\nSelamat! Jadwal test drive unit *{$carModel}* (Tiket {$this->testDrive->ticket_number}) Anda telah disetujui untuk tanggal {$this->testDrive->preferred_date->translatedFormat('d M Y')}. Sales Executive kami ({$salesName}) akan mendampingi Anda di lokasi. Harap membawa SIM A asli. E-Ticket: {$url}";
    }
}
