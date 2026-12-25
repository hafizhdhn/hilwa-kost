<?php

namespace App\Notifications;

use App\Models\Bill;
use App\Services\PopupService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** Push ke HP Penghuni untuk tagihannya sendiri (FR-63). */
class TagihanPenghuni extends Notification
{
    public function __construct(public Bill $bill, public CarbonImmutable $hariIni) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function isi(): string
    {
        return 'Tagihan '.$this->bill->lease->unit->namaLengkap().' '.Format::rupiah($this->bill->sisa()).' jatuh tempo '
            .Format::tanggalHari($this->bill->jatuh_tempo).' ('.PopupService::sisaHari($this->bill, $this->hariIni).').';
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)->title('Hilwa Kost')->body($this->isi())
            ->icon('/ikon/ikon-192.png')->badge('/ikon/lencana-96.png')
            ->tag('tagihan-'.$this->bill->kode)->data(['url' => '/penghuni']);
    }
}
