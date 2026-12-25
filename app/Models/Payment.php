<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['kode', 'bill_id', 'tanggal', 'jumlah', 'metode', 'status', 'alasan_batal', 'keterangan', 'dicatat_oleh'])]
class Payment extends Model
{
    use LogsActivity;

    public const METODE = ['tunai' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'lainnya' => 'Lainnya'];

    protected function casts(): array
    {
        return ['tanggal' => 'immutable_date:Y-m-d', 'jumlah' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pembayaran')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /** Satu pembayaran bisa terbagi ke pendapatan dan Deposit (titipan). */
    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class)->orderBy('id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
