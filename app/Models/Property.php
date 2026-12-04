<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['nama', 'jenis', 'alamat', 'catatan'])]
class Property extends Model
{
    use HasFactory, LogsActivity;

    public const KOST = 'kost';

    public const KONTRAKAN = 'kontrakan';

    public const JENIS = ['kost' => 'Kost', 'kontrakan' => 'Kontrakan'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('properti')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function siklus(): string
    {
        return $this->jenis === self::KONTRAKAN ? 'tahunan' : 'bulanan';
    }

    public function labelHarga(): string
    {
        return $this->jenis === self::KONTRAKAN ? 'per tahun' : 'per bulan';
    }

    /** FR-06: jenis tidak bisa diubah bila sudah ada sewa. */
    public function jenisTerkunci(): bool
    {
        return Lease::query()->whereIn('unit_id', $this->units()->select('id'))->exists();
    }
}
