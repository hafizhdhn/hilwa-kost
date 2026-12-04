<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notifikasi di aplikasi (FR-28): pengiriman gagal, bukti belum ada, kamar melebihi kapasitas, dokumen akan dihapus, login terkunci.
 * Isi tidak pernah memuat NIK atau berkas identitas (BR-33).
 */
class PemberitahuanSistem extends Notification
{
    public function __construct(
        public string $judul,
        public string $isi,
        public string $url,
        public string $jenis = 'info',
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['judul' => $this->judul, 'isi' => $this->isi, 'url' => $this->url, 'jenis' => $this->jenis];
    }
}
