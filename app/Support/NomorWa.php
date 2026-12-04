<?php

namespace App\Support;

/**
 * BR-30: nomor disimpan dalam format internasional tanpa tanda + (08xx menjadi 628xx).
 */
final class NomorWa
{
    public static function normalisasi(?string $nomor): ?string
    {
        if ($nomor === null) {
            return null;
        }
        $angka = preg_replace('/\D+/', '', $nomor) ?? '';
        if ($angka === '') {
            return null;
        }
        if (str_starts_with($angka, '0')) {
            $angka = '62'.substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62'.$angka;
        }

        return $angka;
    }

    public static function valid(?string $nomor): bool
    {
        $n = self::normalisasi($nomor);

        return $n !== null && (bool) preg_match('/^628\d{7,12}$/', $n);
    }

    public static function tautan(string $nomor, string $pesan = ''): string
    {
        $n = self::normalisasi($nomor);

        return 'https://wa.me/'.$n.($pesan !== '' ? '?text='.rawurlencode($pesan) : '');
    }
}
