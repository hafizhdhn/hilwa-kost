<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['unit_id', 'penanggung_jawab_id', 'siklus', 'harga', 'mulai', 'tanggal_jatuh_tempo', 'selesai', 'cara_bayar', 'deposit_jumlah', 'deposit_persen', 'deposit_dikembalikan', 'deposit_potongan', 'alasan_potongan', 'status', 'catatan'])]
class Lease extends Model
{
    use LogsActivity;

    public const CARA_BAYAR = ['lunas' => 'Lunas sekaligus', 'cicil_25' => 'Dicicil 25% (4 kali)'];

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
            'mulai' => 'immutable_date:Y-m-d',
            'tanggal_jatuh_tempo' => 'immutable_date:Y-m-d',
            'selesai' => 'immutable_date:Y-m-d',
            'deposit_jumlah' => 'integer',
            'deposit_persen' => 'float',
            'deposit_dikembalikan' => 'integer',
            'deposit_potongan' => 'integer',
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
}
