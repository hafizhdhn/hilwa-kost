<?php

namespace App\Filament\Support;

use App\Models\Bill;

/** Lencana status (IA Bagian 8): teks dan warna, tidak hanya warna. */
final class Lencana
{
    public const WARNA_TAGIHAN = ['belum_bayar' => 'warning', 'sebagian' => 'info', 'lunas' => 'success', 'terlambat' => 'danger', 'dibatalkan' => 'gray'];

    public const WARNA_KAMAR = ['terisi' => 'success', 'kosong' => 'warning', 'perbaikan' => 'gray'];

    public const LABEL_KAMAR = ['terisi' => 'Terisi', 'kosong' => 'Kosong', 'perbaikan' => 'Perbaikan'];

    public const WARNA_DEPOSIT = ['dipegang' => 'gray', 'belum_dibayar' => 'warning', 'belum_kembali' => 'danger', 'kembali' => 'success', 'tidak_ditagih' => 'gray'];

    public static function labelTagihan(string $s): string
    {
        return Bill::STATUS[$s] ?? $s;
    }
}
