<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['property_id', 'nomor', 'lantai', 'kapasitas', 'harga_default', 'fasilitas', 'foto_path', 'perbaikan', 'aktif'])]
class Unit extends Model
{
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'lantai' => 'integer',
            'kapasitas' => 'integer',
            'harga_default' => 'integer',
            'perbaikan' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('kamar')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function activeLease(): HasOne
    {
        return $this->hasOne(Lease::class)->where('status', 'aktif');
    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(Occupancy::class);
    }

    public function activeOccupancies(): HasMany
    {
        return $this->hasMany(Occupancy::class)->whereNull('selesai');
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    /** BR-17: Terisi atau Kosong dihitung dari hunian aktif; Perbaikan diatur manual. */
    public function status(): string
    {
        if ($this->perbaikan) {
            return 'perbaikan';
        }
        $jumlah = $this->relationLoaded('activeOccupancies')
            ? $this->activeOccupancies->count()
            : $this->activeOccupancies()->count();

        return $jumlah > 0 ? 'terisi' : 'kosong';
    }

    public function jumlahPenghuni(): int
    {
        return $this->relationLoaded('activeOccupancies')
            ? $this->activeOccupancies->count()
            : $this->activeOccupancies()->count();
    }

    public function namaLengkap(): string
    {
        $p = $this->property;

        return ($p?->jenis === Property::KONTRAKAN ? 'Unit ' : 'Kamar ').$this->nomor;
    }

    public function labelHarga(): string
    {
        return Format::rupiah($this->harga_default).' '.($this->property?->labelHarga() ?? '');
    }

    /** BR-29: kamar yang sudah dipakai hanya bisa dinonaktifkan. */
    public function sudahDipakai(): bool
    {
        return $this->leases()->exists();
    }
}
