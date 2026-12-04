<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['kode', 'tanggal', 'property_id', 'unit_id', 'lease_id', 'category_id', 'dibayar_ke', 'metode', 'jumlah', 'keterangan', 'dicatat_oleh'])]
class Expense extends Model
{
    use LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return ['tanggal' => 'immutable_date:Y-m-d', 'jumlah' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pengeluaran')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** Pengembalian deposit dicatat otomatis saat penghuni keluar, jadi tidak diubah langsung. */
    public function bisaDiubah(): bool
    {
        return $this->category?->kunci_sistem === null;
    }

    public function labelProperti(): string
    {
        return $this->property?->nama ?? 'Umum';
    }
}
