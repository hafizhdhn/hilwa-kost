<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Format tampilan Indonesia (NFR-11): Rp1.250.000, 4 Des 2026, zona Asia/Jakarta.
 */
final class Format
{
    public const BULAN_PENDEK = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public const BULAN_PANJANG = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    public static function rupiah(int|float|string|null $nilai): string
    {
        $nilai = (int) round((float) ($nilai ?? 0));
        $tanda = $nilai < 0 ? '-' : '';

        return $tanda.'Rp'.number_format(abs($nilai), 0, ',', '.');
    }

    public static function tanggal(CarbonInterface|string|null $tanggal): string
    {
        if ($tanggal === null || $tanggal === '') {
            return '-';
        }
        $t = $tanggal instanceof CarbonInterface ? $tanggal : Carbon::parse($tanggal);

        return $t->day.' '.self::BULAN_PENDEK[$t->month].' '.$t->year;
    }

    public static function tanggalPanjang(CarbonInterface|string $tanggal): string
    {
        $t = $tanggal instanceof CarbonInterface ? $tanggal : Carbon::parse($tanggal);

        return self::HARI[$t->dayOfWeek].', '.$t->day.' '.self::BULAN_PANJANG[$t->month].' '.$t->year;
    }

    public static function tanggalHari(CarbonInterface|string $tanggal): string
    {
        $t = $tanggal instanceof CarbonInterface ? $tanggal : Carbon::parse($tanggal);

        return self::HARI[$t->dayOfWeek].' '.self::tanggal($t);
    }

    /** Sabtu, 5 Des 2026 */
    public static function hariTanggal(CarbonInterface|string $tanggal): string
    {
        $t = $tanggal instanceof CarbonInterface ? $tanggal : Carbon::parse($tanggal);

        return self::HARI[$t->dayOfWeek].', '.self::tanggal($t);
    }

    /** 5 Desember 2026 */
    public static function tanggalBulan(CarbonInterface|string $tanggal): string
    {
        return explode(', ', self::tanggalPanjang($tanggal), 2)[1];
    }

    /** Waktu singkat untuk daftar: "08.04" hari ini, "Kemarin 08.02", lalu "2 Des 10.12". */
    public static function waktuRelatif(CarbonInterface|string|null $waktu): string
    {
        if ($waktu === null || $waktu === '') {
            return '-';
        }
        $t = ($waktu instanceof CarbonInterface ? Carbon::instance($waktu) : Carbon::parse($waktu))->setTimezone('Asia/Jakarta');
        $hari = Carbon::today('Asia/Jakarta');
        $jam = $t->format('H.i');

        return match (true) {
            $t->isSameDay($hari) => $jam,
            $t->isSameDay($hari->copy()->subDay()) => 'Kemarin '.$jam,
            $t->year === $hari->year => $t->day.' '.self::BULAN_PENDEK[$t->month].' '.$jam,
            default => self::tanggal($t).' '.$jam,
        };
    }

    public static function waktu(CarbonInterface|string|null $waktu): string
    {
        if ($waktu === null || $waktu === '') {
            return '-';
        }
        $t = ($waktu instanceof CarbonInterface ? Carbon::instance($waktu) : Carbon::parse($waktu))->setTimezone('Asia/Jakarta');

        return self::tanggal($t).', '.$t->format('H.i').' WIB';
    }

    public static function bulanTahun(CarbonInterface $t): string
    {
        return self::BULAN_PANJANG[$t->month].' '.$t->year;
    }

    /** Samarkan nomor: 6281234567890 menjadi 0812 •••• 7890. */
    public static function samarkanHp(?string $hp): string
    {
        if (! $hp) {
            return '-';
        }
        $lokal = str_starts_with($hp, '62') ? '0'.substr($hp, 2) : $hp;

        return substr($lokal, 0, 4).' •••• '.substr($lokal, -4);
    }

    /** Samarkan email: rizki.abang@gmail.com menjadi riz•••••@gmail.com. */
    public static function samarkanEmail(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) {
            return '-';
        }
        [$nama, $domain] = explode('@', $email, 2);

        return mb_substr($nama, 0, min(3, max(1, mb_strlen($nama) - 2))).'•••••@'.$domain;
    }

    /** Samarkan IP: 114.79.10.12 menjadi 114.79.•••.12 (IPv6: hanya dua blok awal). */
    public static function samarkanIp(?string $ip): string
    {
        if (! $ip) {
            return '-';
        }
        if (str_contains($ip, '.')) {
            $b = explode('.', $ip);

            return count($b) === 4 ? $b[0].'.'.$b[1].'.•••.'.$b[3] : $ip;
        }
        $b = explode(':', $ip);

        return implode(':', array_slice($b, 0, 2)).':•••';
    }

    /** Nama perangkat singkat dari user agent, mis. "HP Android", "iPhone", "Laptop". */
    public static function perangkat(?string $ua): string
    {
        if (! $ua) {
            return '-';
        }

        return match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') && str_contains($ua, 'Mobile') => 'HP Android',
            str_contains($ua, 'Android') => 'Tablet Android',
            str_contains($ua, 'Mobi') => 'HP',
            default => 'Laptop',
        };
    }

    /** Samarkan NIK atau No. KK: hanya 4 digit terakhir yang terlihat. */
    public static function samarkanNik(?string $nik): string
    {
        if (! $nik) {
            return '-';
        }

        return str_repeat('*', max(0, strlen($nik) - 4)).substr($nik, -4);
    }

    public static function hpLokal(?string $hp): string
    {
        if (! $hp) {
            return '-';
        }

        return str_starts_with($hp, '62') ? '0'.substr($hp, 2) : $hp;
    }

    public static function lamaTinggal(CarbonInterface|string $mulai, CarbonInterface|string|null $selesai = null): string
    {
        $a = Carbon::parse($mulai)->startOfDay();
        $b = $selesai ? Carbon::parse($selesai)->startOfDay() : Carbon::today('Asia/Jakarta');
        $bulan = (int) $a->diffInMonths($b);
        if ($bulan < 1) {
            return ((int) $a->diffInDays($b)).' hari';
        }
        $tahun = intdiv($bulan, 12);
        $sisa = $bulan % 12;
        if ($tahun === 0) {
            return $bulan.' bulan';
        }

        return $tahun.' tahun'.($sisa ? ' '.$sisa.' bulan' : '');
    }

    public static function inisial(string $nama): string
    {
        $kata = preg_split('/\s+/', trim($nama)) ?: [];
        $a = mb_substr($kata[0] ?? '', 0, 1);
        $b = count($kata) > 1 ? mb_substr($kata[count($kata) - 1], 0, 1) : mb_substr($kata[0] ?? '', 1, 1);

        return mb_strtoupper($a.$b);
    }
}
