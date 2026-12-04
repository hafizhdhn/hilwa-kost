<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['jenis', 'nama', 'kunci_sistem', 'sistem', 'aktif'])]
class Category extends Model
{
    use LogsActivity;

    public const DEPOSIT = 'deposit';

    public const PENGEMBALIAN_DEPOSIT = 'pengembalian_deposit';

    public const SEWA_KAMAR = 'sewa_kamar';

    public const SEWA_KONTRAKAN = 'sewa_kontrakan';

    protected function casts(): array
    {
        return ['sistem' => 'boolean', 'aktif' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('kategori')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public static function sistem(string $kunci): self
    {
        return self::query()->where('kunci_sistem', $kunci)->firstOrFail();
    }

    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    public function jumlahTransaksi(): int
    {
        return $this->jenis === 'pemasukan' ? $this->incomes()->withTrashed()->count() : $this->expenses()->withTrashed()->count();
    }
}
