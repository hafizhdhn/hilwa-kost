<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Perhitungan tanggal jatuh tempo, periode, dan cicilan (BR-01, BR-02, BR-12).
 */
final class JadwalTagihan
{
    /**
     * Tanggal pada bulan tertentu dengan hari patokan; bila tidak ada (29 sampai 31), memakai hari terakhir bulan itu.
     */
    public static function tanggalPatokan(int $tahun, int $bulan, int $hari): CarbonImmutable
    {
        $awal = CarbonImmutable::create($tahun, $bulan, 1, 0, 0, 0, 'Asia/Jakarta');

        return $awal->setDay(min($hari, $awal->daysInMonth));
    }

    /**
     * Jatuh tempo ke-n (n = 0 untuk yang pertama) dari patokan tanggal.
     * Bulanan: tanggal yang sama tiap bulan. Tahunan: tanggal dan bulan yang sama tiap tahun.
     */
    public static function jatuhTempoKe(CarbonImmutable $patokan, string $siklus, int $n): CarbonImmutable
    {
        $bulanTambah = $siklus === 'tahunan' ? 12 * $n : $n;
        $awalBulan = CarbonImmutable::create($patokan->year, $patokan->month, 1, 0, 0, 0, 'Asia/Jakarta')->addMonths($bulanTambah);

        return self::tanggalPatokan($awalBulan->year, $awalBulan->month, $patokan->day);
    }

    /**
     * Daftar periode tagihan sejak tanggal mulai sewa, berakhir pada periode yang memuat $sampai.
     *
     * @return list<array{periode_mulai: CarbonImmutable, periode_selesai: CarbonImmutable, jatuh_tempo: CarbonImmutable}>
     */
    public static function periode(CarbonImmutable $mulai, CarbonImmutable $patokan, string $siklus, CarbonImmutable $sampai): array
    {
        $hasil = [];
        $n = 0;
        // Periode pertama dimulai di tanggal mulai sewa dan jatuh tempo di patokan pertama.
        $periodeMulai = $mulai->startOfDay();
        while (true) {
            $jt = self::jatuhTempoKe($patokan, $siklus, $n);
            $berikut = self::jatuhTempoKe($patokan, $siklus, $n + 1);
            if ($n === 0 && $jt->lessThan($periodeMulai)) {
                $jt = $periodeMulai;
            }
            $hasil[] = [
                'periode_mulai' => $periodeMulai,
                'periode_selesai' => $berikut->subDay(),
                'jatuh_tempo' => $jt,
            ];
            if ($berikut->greaterThan($sampai)) {
                break;
            }
            $periodeMulai = $berikut;
            $n++;
            if ($n > 1200) {
                break;
            }
        }

        return $hasil;
    }

    /**
     * BR-12: 4 cicilan masing-masing 25%, dibulatkan ke rupiah; selisih pembulatan di cicilan ke-4.
     *
     * @return array{0:int,1:int,2:int,3:int}
     */
    public static function nominalCicilan(int $hargaTahunan): array
    {
        $per = (int) round($hargaTahunan / 4, 0, PHP_ROUND_HALF_UP);

        return [$per, $per, $per, $hargaTahunan - 3 * $per];
    }

    /**
     * BR-12: jatuh tempo cicilan default +0, +3, +6, +9 bulan dari jatuh tempo tahunan.
     *
     * @return array{0:CarbonImmutable,1:CarbonImmutable,2:CarbonImmutable,3:CarbonImmutable}
     */
    public static function jatuhTempoCicilan(CarbonImmutable $jatuhTempoTahunan): array
    {
        $hari = $jatuhTempoTahunan->day;
        $hasil = [];
        foreach ([0, 3, 6, 9] as $tambah) {
            $b = CarbonImmutable::create($jatuhTempoTahunan->year, $jatuhTempoTahunan->month, 1, 0, 0, 0, 'Asia/Jakarta')->addMonths($tambah);
            $hasil[] = self::tanggalPatokan($b->year, $b->month, $hari);
        }

        return $hasil;
    }

    /**
     * BR-14: deposit 25 sampai 50% dari harga satu periode.
     */
    public static function deposit(int $hargaPeriode, int $persen): int
    {
        return (int) round($hargaPeriode * $persen / 100, 0, PHP_ROUND_HALF_UP);
    }

    public static function depositDalamBatas(int $hargaPeriode, int $deposit): bool
    {
        if ($deposit === 0) {
            return false;
        }

        return $deposit >= self::deposit($hargaPeriode, 25) && $deposit <= self::deposit($hargaPeriode, 50);
    }
}
