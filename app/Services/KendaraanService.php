<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Kendaraan penghuni (FR-66, BR-41). */
final class KendaraanService
{
    /** @param  list<array{jenis?: string|null, merek_tipe?: string|null, warna?: string|null, nomor_polisi?: string|null, catatan?: string|null}>  $daftar */
    public static function tambah(Tenant $tenant, array $daftar, ?User $oleh): void
    {
        DB::transaction(function () use ($tenant, $daftar, $oleh) {
            foreach (array_values($daftar) as $i => $k) {
                $tenant->vehicles()->create(self::periksa($k, 'kendaraan.'.$i.'.') + ['dicatat_oleh' => $oleh?->id]);
            }
        });
    }

    public static function ubah(Vehicle $kendaraan, array $data): void
    {
        $kendaraan->update(self::periksa($data));
    }

    public static function hapus(Vehicle $kendaraan, ?User $oleh): void
    {
        DB::transaction(function () use ($kendaraan, $oleh) {
            Audit::catat('kendaraan', 'Kendaraan dihapus', $kendaraan->tenant, ['kendaraan' => $kendaraan->label()], $oleh);
            $kendaraan->delete();
        });
    }

    private static function periksa(array $k, string $awalan = ''): array
    {
        $jenis = $k['jenis'] ?? null;
        if (! isset(Vehicle::JENIS[$jenis])) {
            throw ValidationException::withMessages([$awalan.'jenis' => 'Pilih jenis kendaraan.']);
        }
        $nopol = Vehicle::rapikanNopol($k['nomor_polisi'] ?? null);
        if (! $nopol && in_array($jenis, Vehicle::WAJIB_NOPOL, true)) {
            throw ValidationException::withMessages([$awalan.'nomor_polisi' => 'Nomor polisi wajib diisi untuk motor dan mobil.']);
        }
        if ($nopol && mb_strlen($nopol) > 15) {
            throw ValidationException::withMessages([$awalan.'nomor_polisi' => 'Nomor polisi paling banyak 15 karakter.']);
        }
        $teks = fn (string $kolom, int $maks) => mb_substr(trim((string) ($k[$kolom] ?? '')), 0, $maks) ?: null;

        return ['jenis' => $jenis, 'merek_tipe' => $teks('merek_tipe', 60), 'warna' => $teks('warna', 30), 'nomor_polisi' => $nopol, 'catatan' => $teks('catatan', 255)];
    }
}
