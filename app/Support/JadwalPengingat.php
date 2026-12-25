<?php

namespace App\Support;

use App\Services\ParameterService;
use Carbon\CarbonImmutable;

/**
 * Jadwal pengingat (BR-05, BR-06, BR-07). Harinya diatur di Parameter Kost (BR-43).
 */
final class JadwalPengingat
{
    public const JENIS = ['sebelum_bulan' => 'H-1 bulan', 'sebelum_hari' => 'Sebelum jatuh tempo', 'telat' => 'Telat'];

    /** Label untuk log: H-5, H-1 bulan, atau H+3. */
    public static function label(string $jenis, int $hari): string
    {
        return match ($jenis) {
            'sebelum_bulan' => 'H-1 bulan',
            'sebelum_hari' => 'H-'.$hari,
            default => 'H+'.$hari,
        };
    }

    /** H-1 bulan = tanggal yang sama satu bulan sebelumnya; bila tidak ada, hari terakhir bulan itu. */
    public static function hMinusSatuBulan(CarbonImmutable $jatuhTempo): CarbonImmutable
    {
        return $jatuhTempo->startOfDay()->subMonthNoOverflow();
    }

    /** @return list<int|string> */
    public static function pilihan(string $jenisProperti): array
    {
        return ParameterService::ambil($jenisProperti === 'kontrakan' ? ParameterService::PENGINGAT_KONTRAKAN : ParameterService::PENGINGAT_KOST);
    }

    /**
     * Jenis pengingat untuk tanggal tertentu, atau null bila tidak ada pengingat hari itu.
     *
     * @param  list<int|string>  $pilihan  hari sebelum jatuh tempo, "1b" untuk satu bulan sebelumnya
     * @return array{jenis: string, hari: int}|null
     */
    public static function untukTanggal(array $pilihan, CarbonImmutable $jatuhTempo, CarbonImmutable $hariIni, int $intervalTelat = 3): ?array
    {
        $jt = $jatuhTempo->startOfDay();
        $h = $hariIni->startOfDay();

        if ($h->greaterThan($jt)) {
            $telat = (int) $jt->diffInDays($h);

            return $intervalTelat > 0 && $telat % $intervalTelat === 0 ? ['jenis' => 'telat', 'hari' => $telat] : null;
        }
        $lagi = (int) $h->diffInDays($jt);
        if (in_array($lagi, $pilihan, true)) {
            return ['jenis' => 'sebelum_hari', 'hari' => $lagi];
        }
        if (in_array(ParameterService::SEBULAN, $pilihan, true) && $h->equalTo(self::hMinusSatuBulan($jt))) {
            return ['jenis' => 'sebelum_bulan', 'hari' => 1];
        }

        return null;
    }

    /**
     * Semua tanggal pengingat sebelum jatuh tempo.
     *
     * @param  list<int|string>  $pilihan
     * @return list<CarbonImmutable>
     */
    public static function sebelumJatuhTempo(array $pilihan, CarbonImmutable $jatuhTempo): array
    {
        $jt = $jatuhTempo->startOfDay();

        return array_map(fn ($p) => $p === ParameterService::SEBULAN ? self::hMinusSatuBulan($jt) : $jt->subDays((int) $p), $pilihan);
    }
}
