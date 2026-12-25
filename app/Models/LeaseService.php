<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** Layanan yang dipakai satu sewa (BR-45). */
#[Fillable(['lease_id', 'service_id', 'mulai_periode', 'biaya_periode', 'biaya_awal', 'selesai', 'dicatat_oleh'])]
class LeaseService extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['mulai_periode' => 'immutable_date:Y-m-d', 'selesai' => 'immutable_date:Y-m-d', 'biaya_periode' => 'integer', 'biaya_awal' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('sewa')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function deposit(): HasOne
    {
        return $this->hasOne(Deposit::class);
    }

    public function billItems(): HasMany
    {
        return $this->hasMany(BillItem::class);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->whereNull('selesai');
    }

    /** Biaya bulanan mengikuti Master Data kecuali sewa ini punya biaya sendiri. */
    public function biayaPada(CarbonInterface $tanggal): int
    {
        return $this->biaya_periode ?? $this->service->biayaPada($tanggal)['biaya_periode'];
    }

    /** Biaya awal dan deposit hanya ditagih sekali, kecuali tagihan yang memuatnya dibatalkan. */
    public function sudahDitagih(string $jenis): bool
    {
        return $this->billItems()->where('jenis', $jenis)->whereHas('bill', fn ($q) => $q->where('status', '!=', 'dibatalkan'))->exists();
    }
}
