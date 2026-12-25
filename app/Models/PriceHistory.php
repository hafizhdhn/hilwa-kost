<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Riwayat harga tipe kamar dan biaya layanan (FR-70). Tidak bisa diubah atau dihapus dari aplikasi.
 */
#[Fillable(['unit_type_id', 'service_id', 'nilai', 'berlaku_sejak', 'diubah_oleh'])]
class PriceHistory extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['nilai' => 'array', 'berlaku_sejak' => 'immutable_date:Y-m-d', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat harga tidak bisa diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat harga tidak bisa dihapus.'));
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh');
    }

    /**
     * Baris yang berlaku pada tanggal tertentu. Tanggal sebelum catatan pertama memakai catatan pertama.
     *
     * @param  Collection<int, self>  $riwayat  urutan terbaru di atas
     */
    public static function berlakuPada(Collection $riwayat, CarbonInterface $tanggal): ?self
    {
        $t = $tanggal->format('Y-m-d');

        return $riwayat->first(fn (self $r) => $r->berlaku_sejak->format('Y-m-d') <= $t) ?? $riwayat->last();
    }

    /** @return array<string, int|null>|null */
    public static function nilaiPada(Collection $riwayat, CarbonInterface $tanggal): ?array
    {
        return self::berlakuPada($riwayat, $tanggal)?->nilai;
    }
}
