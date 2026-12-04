<?php

namespace App\Notifications;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi di aplikasi (FR-28): pengiriman gagal, bukti belum ada, kamar melebihi kapasitas, dokumen akan dihapus, login terkunci.
 * Isi tidak pernah memuat NIK atau berkas identitas (BR-33).
 * Disimpan dalam format Filament agar tampil di lonceng panel, ditambah kunci sendiri untuk halaman Notifikasi.
 */
class PemberitahuanSistem extends Notification
{
    public const IKON = [
        'gagal' => ['heroicon-o-exclamation-triangle', 'danger'],
        'peringatan' => ['heroicon-o-exclamation-circle', 'warning'],
        'keamanan' => ['heroicon-o-lock-closed', 'danger'],
        'pengingat' => ['heroicon-o-bell-alert', 'warning'],
        'hapus' => ['heroicon-o-trash', 'warning'],
        'kapasitas' => ['heroicon-o-users', 'warning'],
        'info' => ['heroicon-o-information-circle', 'info'],
    ];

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

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        [$ikon, $warna] = self::IKON[$this->jenis] ?? self::IKON['info'];

        return FilamentNotification::make()
            ->title($this->judul)
            ->body($this->isi)
            ->icon($ikon)
            ->iconColor($warna)
            ->actions([
                Action::make('buka')->label('Buka')->url($this->url)->markAsRead(),
            ])
            ->getDatabaseMessage() + ['judul' => $this->judul, 'isi' => $this->isi, 'url' => $this->url, 'jenis' => $this->jenis];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['judul' => $this->judul, 'isi' => $this->isi, 'url' => $this->url, 'jenis' => $this->jenis];
    }
}
