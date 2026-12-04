<?php

namespace App\Notifications;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Pengingat harian gabungan (BR-10): satu pesan per penerima per kanal, dikelompokkan Akan jatuh tempo dan Belum bayar.
 * Tanpa NIK, No. KK, atau berkas identitas (BR-33).
 */
class PengingatHarian extends Notification
{
    /**
     * @param  list<array{kode: string, teks: string, url: string, jenis: string}>  $akanJatuhTempo
     * @param  list<array{kode: string, teks: string, url: string, jenis: string}>  $belumBayar
     */
    public function __construct(
        public string $kanal,
        public array $akanJatuhTempo,
        public array $belumBayar,
        public string $tanggal,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return match ($this->kanal) {
            'push' => [WebPushChannel::class],
            'email' => ['mail'],
            default => ['database'],
        };
    }

    public function judul(): string
    {
        $bagian = [];
        if ($this->akanJatuhTempo) {
            $bagian[] = count($this->akanJatuhTempo).' akan jatuh tempo';
        }
        if ($this->belumBayar) {
            $bagian[] = count($this->belumBayar).' belum bayar';
        }

        return 'Pengingat Hilwa Kost: '.implode(', ', $bagian);
    }

    public function urlUtama(object $notifiable): string
    {
        $semua = array_merge($this->belumBayar, $this->akanJatuhTempo);
        if (count($semua) === 1) {
            return $semua[0]['url'];
        }

        return ($notifiable->isPemilik() ? '/pemilik/tagihan' : '/pengurus/tagihan');
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $baris = array_map(fn ($i) => $i['teks'], array_merge($this->belumBayar, $this->akanJatuhTempo));

        return (new WebPushMessage)
            ->title($this->judul())
            ->body(implode("\n", array_slice($baris, 0, 4)).(count($baris) > 4 ? "\ndan ".(count($baris) - 4).' lainnya' : ''))
            ->icon('/ikon/ikon-192.png')
            ->badge('/ikon/lencana-96.png')
            ->tag('pengingat-'.$this->tanggal)
            ->data(['url' => $this->urlUtama($notifiable)]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->judul())->greeting('Halo '.$notifiable->nama.',');
        if ($this->akanJatuhTempo) {
            $mail->line('**Akan jatuh tempo**');
            foreach ($this->akanJatuhTempo as $i) {
                $mail->line('- '.$i['teks']);
            }
        }
        if ($this->belumBayar) {
            $mail->line('**Belum bayar**');
            foreach ($this->belumBayar as $i) {
                $mail->line('- '.$i['teks']);
            }
        }

        return $mail->action('Buka daftar tagihan', url($this->urlUtama($notifiable)))->salutation('Hilwa Kost');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $data = $this->toArray($notifiable);

        return FilamentNotification::make()
            ->title($data['judul'])
            ->body(str_replace("\n", '; ', $data['isi']))
            ->icon('heroicon-o-bell-alert')
            ->iconColor('warning')
            ->actions([Action::make('buka')->label('Lihat tagihan')->url($data['url'])->markAsRead()])
            ->getDatabaseMessage() + $data;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'judul' => $this->judul(),
            'isi' => implode("\n", array_map(fn ($i) => $i['teks'], array_merge($this->belumBayar, $this->akanJatuhTempo))),
            'url' => $this->urlUtama($notifiable),
            'jenis' => 'pengingat',
        ];
    }
}
