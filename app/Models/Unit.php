<?php

namespace App\Models;

use App\Support\Format;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['property_id', 'nomor', 'lantai', 'kapasitas', 'unit_type_id', 'harga_khusus', 'status_ac', 'nomor_token_listrik', 'foto_path', 'perbaikan', 'aktif'])]
class Unit extends Model
{
    use HasFactory, LogsActivity;

    /** FR-76, BR-48. */
    public const STATUS_AC = ['tanpa' => 'Tanpa AC', 'bawaan' => 'AC bawaan kost', 'sewaan' => 'AC sewaan', 'penghuni' => 'AC milik penghuni'];

    protected function casts(): array
    {
        return [
            'lantai' => 'integer',
            'kapasitas' => 'integer',
            'harga_khusus' => 'integer',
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

    public function type(): BelongsTo
    {
        return $this->belongsTo(UnitType::class, 'unit_type_id');
    }

    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(Facility::class)->orderBy('facilities.id');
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
        return Format::rupiah($this->hargaPada(null, max(1, $this->jumlahPenghuni()))).' '.($this->property?->labelHarga() ?? '');
    }

    /** BR-44: harga khusus kamar, lalu harga tipe menurut jumlah penghuni. */
    public function hargaPada(?CarbonInterface $tanggal = null, int $orang = 1): int
    {
        return $this->harga_khusus ?? $this->type->hargaPada($tanggal ?? CarbonImmutable::today('Asia/Jakarta'), $orang);
    }

    public function labelFasilitas(): string
    {
        return $this->facilities->pluck('nama')->implode(', ');
    }

    public function labelStatusAc(): string
    {
        return self::STATUS_AC[$this->status_ac] ?? $this->status_ac;
    }

    /** BR-42: tampil berkelompok, mis. 1234 5678 901. */
    public function labelToken(): string
    {
        return $this->nomor_token_listrik ? implode(' ', str_split($this->nomor_token_listrik, 4)) : 'Belum diisi';
    }

    /** Sewa AC yang masih berjalan di kamar ini; selama ada, status AC terkunci (FR-76). */
    public function sewaAcAktif(): ?LeaseService
    {
        return LeaseService::query()->aktif()->whereHas('lease', fn ($q) => $q->where('unit_id', $this->id)->where('status', 'aktif'))
            ->whereHas('service', fn ($q) => $q->where('kunci_sistem', Service::SEWA_AC))->first();
    }

    /** BR-29: kamar yang sudah dipakai hanya bisa dinonaktifkan. */
    public function sudahDipakai(): bool
    {
        return $this->leases()->exists();
    }
}
