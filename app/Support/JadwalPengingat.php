<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Jadwal pengingat (BR-05, BR-06, BR-07).
 */
final class JadwalPengingat
{
    public const LABEL = [
        'h_1_bulan' => 'H-1 bulan',
        'h_5' => 'H-5',
        'h_1' => 'H-1',
        'telat' => 'Telat',
    ];

    /** H-1 bulan = tanggal yang sama satu bulan sebelumnya; bila tidak ada, hari terakhir bulan itu. */
    public static function hMinusSatuBulan(CarbonImmutable $jatuhTempo): CarbonImmutable
    {
        return $jatuhTempo->startOfDay()->subMonthNoOverflow();
    }

    /**
     * Jenis pengingat untuk tanggal tertentu, atau null bila tidak ada pengingat hari itu.
     *
     * @param  string  $jenisProperti  kost atau kontrakan
     * @return array{jenis: string, hari_telat: int}|null
     */
    public static function untukTanggal(string $jenisProperti, CarbonImmutable $jatuhTempo, CarbonImmutable $hariIni, int $intervalTelat = 3): ?array
    {
        $jt = $jatuhTempo->startOfDay();
        $h = $hariIni->startOfDay();

        if ($jenisProperti === 'kontrakan' && $h->equalTo(self::hMinusSatuBulan($jt))) {
            return ['jenis' => 'h_1_bulan', 'hari_telat' => 0];
        }
        if ($h->equalTo($jt->subDays(5))) {
            return ['jenis' => 'h_5', 'hari_telat' => 0];
        }
        if ($h->equalTo($jt->subDay())) {
            return ['jenis' => 'h_1', 'hari_telat' => 0];
        }
        if ($h->greaterThan($jt)) {
            $telat = (int) $jt->diffInDays($h);
            if ($intervalTelat > 0 && $telat % $intervalTelat === 0) {
                return ['jenis' => 'telat', 'hari_telat' => $telat];
            }
        }

        return null;
    }

    /**
     * Semua tanggal pengingat sebelum jatuh tempo.
     *
     * @return list<CarbonImmutable>
     */
    public static function sebelumJatuhTempo(string $jenisProperti, CarbonImmutable $jatuhTempo): array
    {
        $jt = $jatuhTempo->startOfDay();
        $daftar = [];
        if ($jenisProperti === 'kontrakan') {
            $daftar[] = self::hMinusSatuBulan($jt);
        }
        $daftar[] = $jt->subDays(5);
        $daftar[] = $jt->subDay();

        return $daftar;
    }
}
