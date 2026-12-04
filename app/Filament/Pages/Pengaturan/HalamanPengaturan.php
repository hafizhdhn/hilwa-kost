<?php

namespace App\Filament\Pages\Pengaturan;

/** Bagian bersama menu Pengaturan (IA P25 sampai P30): judul, breadcrumb, dan sub-menu. */
trait HalamanPengaturan
{
    /** Kunci sub-menu: usaha, akun, profil, dokumen, privasi, atau audit. */
    abstract public function menuPengaturan(): string;

    public function getTitle(): string
    {
        return 'Pengaturan';
    }

    public function getBreadcrumbs(): array
    {
        return [DataUsaha::getUrl() => 'Pengaturan', self::MENU_PENGATURAN[$this->menuPengaturan()]];
    }

    public const MENU_PENGATURAN = [
        'usaha' => 'Data Usaha',
        'akun' => 'Akun Pengguna',
        'profil' => 'Profil & Keamanan',
        'dokumen' => 'Jenis Dokumen',
        'privasi' => 'Privasi',
        'audit' => 'Log Aktivitas',
    ];
}
