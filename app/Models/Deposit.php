<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Deposit sewa (tanpa layanan) dan deposit layanan, mis. AC (FR-73, BR-47).
 */
#[Fillable(['lease_id', 'lease_service_id', 'jumlah', 'persen', 'dikembalikan', 'potongan', 'alasan_potongan', 'dikembalikan_tanggal', 'expense_id', 'dicatat_oleh'])]
class Deposit extends Model
{
    use LogsActivity;

    public const STATUS = [
        'dipegang' => 'Dipegang',
        'belum_dibayar' => 'Belum dibayar',
        'belum_kembali' => 'Belum kembali',
        'kembali' => 'Kembali',
        'tidak_ditagih' => 'Tidak ditagih',
    ];

    /** Bagian deposit layanan yang sudah dibayar lewat tagihan. */
    private const SQL_TERKUMPUL = "CASE WHEN deposits.lease_service_id IS NULL THEN deposits.jumlah ELSE
        COALESCE((SELECT SUM(bi.terbayar) FROM bill_items bi WHERE bi.lease_service_id = deposits.lease_service_id AND bi.jenis = 'deposit'), 0) END";

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer', 'persen' => 'float', 'dikembalikan' => 'integer', 'potongan' => 'integer',
            'dikembalikan_tanggal' => 'immutable_date:Y-m-d',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('deposit')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function leaseService(): BelongsTo
    {
        return $this->belongsTo(LeaseService::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function nama(): string
    {
        return $this->lease_service_id ? $this->leaseService->service->namaKomponen('deposit') : 'Deposit sewa';
    }

    /** BR-46: deposit layanan baru dianggap dipegang setelah terbayar. Deposit sewa diterima saat masuk. */
    public function terkumpul(): int
    {
        if ($this->lease_service_id === null) {
            return $this->jumlah;
        }

        return (int) BillItem::query()->where('lease_service_id', $this->lease_service_id)->where('jenis', 'deposit')->sum('terbayar');
    }

    public function sudahKembali(): bool
    {
        return $this->dikembalikan !== null;
    }

    public function status(): string
    {
        if ($this->sudahKembali()) {
            return 'kembali';
        }
        $aktif = $this->lease->status === 'aktif';
        if ($this->terkumpul() <= 0) {
            return $aktif ? 'belum_dibayar' : 'tidak_ditagih';
        }

        return $aktif ? 'dipegang' : 'belum_kembali';
    }

    /** Sewa sudah selesai, uangnya sudah diterima, dan belum dikembalikan. */
    public function scopeBelumKembali(Builder $q): Builder
    {
        return $q->whereNull('dikembalikan')->whereHas('lease', fn ($l) => $l->where('status', 'selesai'))->whereRaw('('.self::SQL_TERKUMPUL.') > 0');
    }

    /** Total uang titipan yang masih dipegang, termasuk milik penghuni yang sudah keluar. */
    public static function totalDipegang(?Builder $q = null): int
    {
        return (int) ($q ?? self::query())->whereNull('dikembalikan')->sum(DB::raw(self::SQL_TERKUMPUL));
    }
}
