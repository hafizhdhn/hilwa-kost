<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['unit_id', 'penanggung_jawab_id', 'siklus', 'harga_khusus', 'harga_khusus_mulai', 'mulai', 'tanggal_jatuh_tempo', 'selesai', 'cara_bayar', 'cicilan_jumlah', 'cicilan_jarak_bulan', 'status', 'catatan'])]
class Lease extends Model
{
    use LogsActivity;

    public const CARA_BAYAR = ['lunas' => 'Lunas sekaligus', 'cicil' => 'Dicicil'];

    protected function casts(): array
    {
        return [
            'harga_khusus' => 'integer',
            'harga_khusus_mulai' => 'immutable_date:Y-m-d',
            'cicilan_jumlah' => 'integer',
            'cicilan_jarak_bulan' => 'integer',
            'mulai' => 'immutable_date:Y-m-d',
            'tanggal_jatuh_tempo' => 'immutable_date:Y-m-d',
            'selesai' => 'immutable_date:Y-m-d',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('sewa')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function penanggungJawab(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'penanggung_jawab_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class)->orderBy('jatuh_tempo')->orderBy('cicilan_ke');
    }

    public function leaseServices(): HasMany
    {
        return $this->hasMany(LeaseService::class)->orderBy('id');
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class)->orderByRaw('lease_service_id IS NOT NULL')->orderBy('id');
    }

    public function depositSewa(): int
    {
        return (int) $this->deposits->whereNull('lease_service_id')->sum('jumlah');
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
        return $q->where('status', 'aktif');
    }

    public function isTahunan(): bool
    {
        return $this->siklus === 'tahunan';
    }

    public function labelSiklus(): string
    {
        return $this->siklus === 'tahunan' ? 'Tahunan' : 'Bulanan';
    }

    /** Jumlah orang yang menghuni sewa ini sekarang, minimal 1. */
    public function jumlahOrang(): int
    {
        return max(1, $this->relationLoaded('activeOccupancies') ? $this->activeOccupancies->count() : $this->activeOccupancies()->count());
    }

    /** BR-44: harga khusus sewa, harga khusus kamar, lalu harga tipe. Layanan tidak termasuk. */
    public function hargaPada(CarbonInterface $tanggal, ?int $orang = null): int
    {
        if ($this->pakaiHargaKhusus($tanggal)) {
            return $this->harga_khusus;
        }

        return $this->unit->hargaPada($tanggal, $orang ?? $this->jumlahOrang());
    }

    public function pakaiHargaKhusus(CarbonInterface $tanggal): bool
    {
        return $this->harga_khusus !== null
            && ($this->harga_khusus_mulai === null || $this->harga_khusus_mulai->format('Y-m-d') <= $tanggal->format('Y-m-d'));
    }

    public function hargaSekarang(): int
    {
        return $this->hargaPada(CarbonImmutable::today('Asia/Jakarta'));
    }

    public function labelCaraBayar(): string
    {
        return $this->cara_bayar === 'cicil' ? 'Dicicil '.$this->cicilan_jumlah.' kali, tiap '.$this->cicilan_jarak_bulan.' bulan' : self::CARA_BAYAR['lunas'];
    }
}
