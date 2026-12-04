<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * BR-31: PH-YYMM-NNNN, TG-YYMM-NNNN, BY-YYMM-NNNN, PL-YYMM-NNNN, PM-YYMM-NNNN.
 * Nomor urut atomik per awalan dan bulan memakai upsert di PostgreSQL.
 */
final class KodeGenerator
{
    public static function buat(string $awalan, ?CarbonInterface $tanggal = null): string
    {
        $tanggal ??= Carbon::now('Asia/Jakarta');
        $prefix = $awalan.'-'.$tanggal->format('ym');
        $baris = DB::selectOne(
            'INSERT INTO kode_counters (prefix, terakhir) VALUES (?, 1)
             ON CONFLICT (prefix) DO UPDATE SET terakhir = kode_counters.terakhir + 1
             RETURNING terakhir',
            [$prefix]
        );

        return $prefix.'-'.str_pad((string) $baris->terakhir, 4, '0', STR_PAD_LEFT);
    }
}
