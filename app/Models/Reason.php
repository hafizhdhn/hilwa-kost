<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** Alasan pindah kamar dan keluar (FR-75). "Lainnya" bawaan sistem dan wajib diberi keterangan. */
#[Fillable(['jenis', 'nama', 'aktif'])]
class Reason extends Model
{
    use LogsActivity;

    public const PINDAH = 'pindah';

    public const KELUAR = 'keluar';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['sistem' => 'boolean', 'aktif' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master data')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(Occupancy::class);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    /** @return array<int, string> Pilihan untuk form; Lainnya selalu paling bawah. */
    public static function pilihan(string $jenis): array
    {
        return self::query()->aktif()->where('jenis', $jenis)->orderBy('sistem')->orderBy('id')->pluck('nama', 'id')->all();
    }

    public function sudahDipakai(): bool
    {
        return $this->occupancies()->exists();
    }
}
