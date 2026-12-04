<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Pemilih periode (FR-42, BR-27, BR-28).
 */
final class Periode
{
    public const AKSI_CEPAT = ['1b' => 1, '3b' => 3, '6b' => 6, '1t' => 12];

    public const LABEL = ['1b' => '1 Bulan', '3b' => '3 Bulan', '6b' => '6 Bulan', '1t' => '1 Tahun'];

    public const MAKS_TAHUN = 5;

    public function __construct(public readonly CarbonImmutable $dari, public readonly CarbonImmutable $sampai)
    {
        if ($dari->greaterThan($sampai)) {
            throw new InvalidArgumentException('Tanggal mulai tidak boleh setelah tanggal selesai.');
        }
        if ($dari->lessThan($sampai->subYearsNoOverflow(self::MAKS_TAHUN))) {
            throw new InvalidArgumentException('Rentang periode maksimal 5 tahun.');
        }
    }

    /** BR-27: N bulan = hari ini mundur N bulan lalu ditambah 1 hari, sampai hari ini. */
    public static function nBulan(int $n, ?CarbonImmutable $hariIni = null): self
    {
        $hariIni = ($hariIni ?? CarbonImmutable::today('Asia/Jakarta'))->startOfDay();

        return new self($hariIni->subMonthsNoOverflow($n)->addDay(), $hariIni);
    }

    public static function aksiCepat(string $kode, ?CarbonImmutable $hariIni = null): self
    {
        if (! isset(self::AKSI_CEPAT[$kode])) {
            throw new InvalidArgumentException('Aksi cepat periode tidak dikenal.');
        }

        return self::nBulan(self::AKSI_CEPAT[$kode], $hariIni);
    }

    public static function bulanIni(?CarbonImmutable $hariIni = null): self
    {
        $hariIni = ($hariIni ?? CarbonImmutable::today('Asia/Jakarta'))->startOfDay();

        return new self($hariIni->startOfMonth(), $hariIni->endOfMonth()->startOfDay());
    }

    public static function dariString(?string $dari, ?string $sampai, string $bawaan = '1b'): self
    {
        if ($dari && $sampai) {
            return new self(CarbonImmutable::parse($dari)->startOfDay(), CarbonImmutable::parse($sampai)->startOfDay());
        }

        return self::aksiCepat($bawaan);
    }

    public function label(): string
    {
        return Format::tanggal($this->dari).' sampai '.Format::tanggal($this->sampai);
    }

    public function namaBerkas(): string
    {
        return $this->dari->format('Y-m-d').'_sd_'.$this->sampai->format('Y-m-d');
    }
}
