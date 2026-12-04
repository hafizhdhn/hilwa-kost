<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * Template pesan notifikasi dan WA (FR-54). Variabel tidak dikenal ditolak.
 */
final class TemplatePesan
{
    public const VARIABEL = ['nama', 'kamar', 'jumlah', 'jatuh_tempo', 'sisa_hari', 'hari_telat', 'usaha', 'periode'];

    /** @return list<string> variabel yang tidak dikenal */
    public static function variabelTakDikenal(string $template): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $template, $m);

        return array_values(array_unique(array_diff($m[1], self::VARIABEL)));
    }

    /** @param array<string, string> $nilai */
    public static function render(string $template, array $nilai): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => $nilai[$m[1]] ?? $m[0], $template) ?? $template;
    }

    /** @return array<string, string> */
    public static function nilaiTagihan(Bill $bill, ?CarbonImmutable $hariIni = null): array
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        $bill->loadMissing('lease.unit.property', 'lease.penanggungJawab');
        $lagi = $bill->hariLagi($hariIni);

        return [
            'nama' => $bill->lease->penanggungJawab->nama,
            'kamar' => $bill->lease->unit->namaLengkap(),
            'jumlah' => Format::rupiah($bill->sisa() ?: $bill->jumlah),
            'jatuh_tempo' => Format::tanggalHari($bill->jatuh_tempo),
            'sisa_hari' => $lagi === 0 ? 'hari ini' : ($lagi > 0 ? $lagi.' hari lagi' : 'lewat '.abs($lagi).' hari'),
            'hari_telat' => (string) max(0, -$lagi),
            'usaha' => (string) Setting::ambil('nama_usaha'),
            'periode' => $bill->labelPeriode(),
        ];
    }

    public static function contoh(): array
    {
        return [
            'nama' => 'Budi', 'kamar' => 'Kamar 3', 'jumlah' => 'Rp1.200.000', 'jatuh_tempo' => 'Kamis 10 Des 2026',
            'sisa_hari' => '5 hari lagi', 'hari_telat' => '3', 'usaha' => (string) Setting::ambil('nama_usaha'), 'periode' => 'Des 2026',
        ];
    }

    public static function pesanWa(Bill $bill): string
    {
        return self::render((string) Setting::ambil('template_wa'), self::nilaiTagihan($bill));
    }
}
