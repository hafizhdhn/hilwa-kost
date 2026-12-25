<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Layanan tambahan di luar sewa kamar, mis. Sewa AC (FR-71, BR-45).
 */
#[Fillable(['nama', 'jenis_properti', 'biaya_periode', 'biaya_awal', 'deposit', 'berlaku_sejak', 'aktif'])]
class Service extends Model
{
    use LogsActivity;

    public const SEWA_AC = 'sewa_ac';

    protected function casts(): array
    {
        return ['biaya_periode' => 'integer', 'biaya_awal' => 'integer', 'deposit' => 'integer', 'berlaku_sejak' => 'immutable_date:Y-m-d', 'aktif' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master data')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public static function sistem(string $kunci): self
    {
        return self::query()->where('kunci_sistem', $kunci)->firstOrFail();
    }

    public function leaseServices(): HasMany
    {
        return $this->hasMany(LeaseService::class);
    }

    public function riwayatHarga(): HasMany
    {
        return $this->hasMany(PriceHistory::class)->orderByDesc('berlaku_sejak')->orderByDesc('id');
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    /** @return array{biaya_periode: int, biaya_awal: int, deposit: int} */
    public function biayaPada(CarbonInterface $tanggal): array
    {
        $nilai = PriceHistory::nilaiPada($this->riwayatHarga, $tanggal) ?? [];

        return [
            'biaya_periode' => (int) ($nilai['biaya_periode'] ?? $this->biaya_periode),
            'biaya_awal' => (int) ($nilai['biaya_awal'] ?? $this->biaya_awal),
            'deposit' => (int) ($nilai['deposit'] ?? $this->deposit),
        ];
    }

    public function isSewaAc(): bool
    {
        return $this->kunci_sistem === self::SEWA_AC;
    }

    public function isSistem(): bool
    {
        return $this->kunci_sistem !== null;
    }

    public function sudahDipakai(): bool
    {
        return $this->leaseServices()->exists();
    }

    /** Nama komponen di rincian tagihan: Sewa AC, Deposit AC, Pemasangan AC. */
    public function namaKomponen(string $jenis): string
    {
        $inti = trim((string) preg_replace('/^sewa\s+/i', '', $this->nama)) ?: $this->nama;

        return match ($jenis) {
            'deposit' => 'Deposit '.$inti,
            'biaya_awal' => 'Pemasangan '.$inti,
            default => $this->nama,
        };
    }
}
