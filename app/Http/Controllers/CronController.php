<?php

namespace App\Http\Controllers;

use App\Services\AkunPenghuniService;
use App\Services\BillingService;
use App\Services\PopupService;
use App\Services\ReminderService;
use App\Services\RetentionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * FR-25 dan NFR-06: tugas terjadwal. Dipanggil Vercel Cron (Authorization: Bearer CRON_SECRET)
 * dan cadangan GitHub Actions. Aman dipanggil berulang (idempoten).
 */
class CronController extends Controller
{
    public function __invoke(Request $request, string $tugas, BillingService $billing, ReminderService $pengingat, RetentionService $retensi, AkunPenghuniService $akun, PopupService $popup): JsonResponse
    {
        $rahasia = (string) config('hilwa.cron_secret');
        $token = (string) $request->bearerToken();
        if ($rahasia === '' || strlen($rahasia) < 16 || ! hash_equals($rahasia, $token)) {
            return response()->json(['pesan' => 'Tidak diizinkan.', 'kode' => 401], 401);
        }

        @set_time_limit(55);
        $hariIni = CarbonImmutable::today('Asia/Jakarta');
        $mulai = microtime(true);

        $hasil = match ($tugas) {
            'tagihan' => ['tagihan_dibuat' => $billing->buatTagihanBerikutnya($hariIni)],
            // Rincian (nama dan kamar) tidak ikut dikembalikan; cukup jumlahnya.
            'pengingat' => array_diff_key($pengingat->kirim($hariIni), ['rincian' => true])
                + ['akun_penghuni_nonaktif' => $akun->nonaktifkanYangKeluar($hariIni), 'push_penghuni' => $popup->kirimPush($hariIni)],
            'pembersihan' => $retensi->jalankan($hariIni),
        };

        Log::info('cron '.$tugas, $hasil);

        return response()->json([
            'tugas' => $tugas,
            'tanggal' => $hariIni->toDateString(),
            'hasil' => $hasil,
            'durasi_ms' => (int) round((microtime(true) - $mulai) * 1000),
        ]);
    }
}
