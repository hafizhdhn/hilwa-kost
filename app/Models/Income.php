<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['kode', 'tanggal', 'property_id', 'unit_id', 'tenant_id', 'lease_id', 'category_id', 'sumber', 'metode', 'jumlah', 'keterangan', 'dicatat_oleh'])]
class Income extends Model
{
    use LogsActivity, SoftDeletes;

    public const SUMBER = ['pembayaran' => 'Pembayaran tagihan', 'manual' => 'Manual', 'deposit' => 'Deposit'];

    protected function casts(): array
    {
        return ['tanggal' => 'immutable_date:Y-m-d', 'jumlah' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pemasukan')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** FR-37: pemasukan dari pembayaran tidak bisa diubah langsung. */
    public function bisaDiubah(): bool
    {
        return $this->sumber === 'manual';
    }

    /** Bukti pemasukan dari pembayaran ada di pembayarannya. */
    public function punyaBukti(): bool
    {
        if ($this->attachments()->exists()) {
            return true;
        }

        return $this->sumber === 'pembayaran' && $this->payment?->attachments()->exists();
    }
}
