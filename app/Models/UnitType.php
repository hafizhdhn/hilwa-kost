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
 * Tipe kamar dan harga default (FR-69, BR-44). Harga per tanggal dibaca dari riwayat harga (FR-70).
 */
#[Fillable(['nama', 'jenis_properti', 'kapasitas', 'harga_default', 'harga_berdua', 'berlaku_sejak', 'aktif'])]
class UnitType extends Model
{
    use LogsActivity;

    public const NON_AC = 'non_ac';

    public const AC_BAWAAN = 'ac_bawaan';

    public const KONTRAKAN = 'kontrakan';

    protected function casts(): array
    {
        return ['kapasitas' => 'integer', 'harga_default' => 'integer', 'harga_berdua' => 'integer', 'berlaku_sejak' => 'immutable_date:Y-m-d', 'aktif' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master data')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public static function sistem(string $kunci): self
    {
        return self::query()->where('kunci_sistem', $kunci)->firstOrFail();
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function riwayatHarga(): HasMany
    {
        return $this->hasMany(PriceHistory::class)->orderByDesc('berlaku_sejak')->orderByDesc('id');
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    /** Harga yang berlaku pada tanggal tertentu untuk sejumlah penghuni. */
    public function hargaPada(CarbonInterface $tanggal, int $orang = 1): int
    {
        $nilai = PriceHistory::nilaiPada($this->riwayatHarga, $tanggal)
            ?? ['harga_default' => $this->harga_default, 'harga_berdua' => $this->harga_berdua];

        return (int) ($orang >= 2 && ! empty($nilai['harga_berdua']) ? $nilai['harga_berdua'] : $nilai['harga_default']);
    }

    /** Tipe bawaan dipakai oleh aturan status AC, jadi tidak bisa dihapus atau dinonaktifkan. */
    public function isSistem(): bool
    {
        return $this->kunci_sistem !== null;
    }

    public function sudahDipakai(): bool
    {
        return $this->units()->exists();
    }
}
