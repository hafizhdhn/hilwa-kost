<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** Kendaraan penghuni, bisa lebih dari satu (FR-66, BR-41). */
#[Fillable(['tenant_id', 'jenis', 'merek_tipe', 'warna', 'nomor_polisi', 'catatan', 'dicatat_oleh'])]
class Vehicle extends Model
{
    use LogsActivity;

    public const JENIS = ['motor' => 'Motor', 'mobil' => 'Mobil', 'sepeda' => 'Sepeda', 'lainnya' => 'Lainnya'];

    public const WAJIB_NOPOL = ['motor', 'mobil'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('kendaraan')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /** Huruf besar dengan satu spasi antar bagian: "b1234xyz" menjadi "B 1234 XYZ". */
    public static function rapikanNopol(?string $nilai): ?string
    {
        $n = mb_strtoupper(trim((string) preg_replace('/[\s.\-]+/', ' ', (string) $nilai)));
        if ($n === '') {
            return null;
        }
        if (preg_match('/^([A-Z]{1,3}) ?(\d{1,4}) ?([A-Z]{0,3})$/', $n, $m)) {
            return trim($m[1].' '.$m[2].' '.$m[3]);
        }

        return $n;
    }

    public function setNomorPolisiAttribute(?string $nilai): void
    {
        $this->attributes['nomor_polisi'] = self::rapikanNopol($nilai);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Nama pemilik lain yang memakai nomor polisi yang sama (peringatan, bukan larangan). */
    public static function pemilikLain(?string $nopol, ?int $kecualiTenant = null): Collection
    {
        $n = self::rapikanNopol($nopol);
        if (! $n) {
            return collect();
        }

        return self::query()->with('tenant')->where('nomor_polisi', $n)
            ->when($kecualiTenant, fn ($q) => $q->where('tenant_id', '!=', $kecualiTenant))
            ->get()->pluck('tenant.nama')->unique()->values();
    }

    public function label(): string
    {
        return implode(', ', array_filter([$this->merek_tipe ?: self::JENIS[$this->jenis] ?? $this->jenis, $this->warna, $this->nomor_polisi]));
    }
}
