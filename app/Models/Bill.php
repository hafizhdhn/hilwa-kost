<?php

namespace App\Models;

use App\Services\AkunDemo;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['kode', 'lease_id', 'tenant_id', 'periode_mulai', 'periode_selesai', 'cicilan_ke', 'jatuh_tempo', 'jumlah', 'terbayar', 'status', 'alasan_batal'])]
class Bill extends Model
{
    use LogsActivity;

    public const STATUS = [
        'belum_bayar' => 'Belum Bayar',
        'sebagian' => 'Sebagian',
        'lunas' => 'Lunas',
        'dibatalkan' => 'Dibatalkan',
        'terlambat' => 'Terlambat',
    ];

    public const BELUM_LUNAS = ['belum_bayar', 'sebagian'];

    protected function casts(): array
    {
        return [
            'periode_mulai' => 'immutable_date:Y-m-d',
            'periode_selesai' => 'immutable_date:Y-m-d',
            'jatuh_tempo' => 'immutable_date:Y-m-d',
            'cicilan_ke' => 'integer',
            'jumlah' => 'integer',
            'terbayar' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('tagihan')->logOnly(['status', 'terbayar', 'jumlah', 'jatuh_tempo', 'alasan_batal'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /** Penanggung jawab tagihan ini. */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Rincian biaya dalam urutan alokasi pembayaran (BR-46). */
    public function items(): HasMany
    {
        return $this->hasMany(BillItem::class)
            ->orderByRaw("CASE jenis WHEN 'sewa' THEN 1 WHEN 'layanan' THEN 2 WHEN 'biaya_awal' THEN 3 ELSE 4 END")->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('tanggal')->orderBy('id');
    }

    public function reminderLogs(): HasMany
    {
        return $this->hasMany(ReminderLog::class);
    }

    public function waClickLogs(): HasMany
    {
        return $this->hasMany(WaClickLog::class);
    }

    public function scopeBelumLunas(Builder $q): Builder
    {
        return $q->whereIn('status', self::BELUM_LUNAS);
    }

    public function scopeTerlambat(Builder $q, ?CarbonImmutable $hariIni = null): Builder
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');

        return $q->whereIn('status', self::BELUM_LUNAS)->whereDate('jatuh_tempo', '<', $hariIni->toDateString());
    }

    /** Tagihan penghuni demo tidak ikut pengingat, ringkasan, dan tunggakan. */
    public function scopeTanpaDemo(Builder $q): Builder
    {
        return $q->whereDoesntHave('lease.unit', fn ($u) => $u->where('nomor', 'like', AkunDemo::AWALAN_KAMAR.'%')->where('aktif', false));
    }

    public function sisa(): int
    {
        return max(0, $this->jumlah - $this->terbayar);
    }

    /** BR-16: Terlambat adalah penanda turunan, tidak disimpan. */
    public function isTerlambat(?CarbonImmutable $hariIni = null): bool
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');

        return in_array($this->status, self::BELUM_LUNAS, true) && $this->jatuh_tempo->lessThan($hariIni);
    }

    public function hariTelat(?CarbonImmutable $hariIni = null): int
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');

        return $this->isTerlambat($hariIni) ? (int) $this->jatuh_tempo->diffInDays($hariIni) : 0;
    }

    public function hariLagi(?CarbonImmutable $hariIni = null): int
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');

        return (int) $hariIni->diffInDays($this->jatuh_tempo, false);
    }

    /** Status untuk lencana: Terlambat menggantikan Belum Bayar atau Sebagian bila jatuh tempo lewat. */
    public function statusTampil(?CarbonImmutable $hariIni = null): string
    {
        return $this->isTerlambat($hariIni) ? 'terlambat' : $this->status;
    }

    public function labelPeriode(bool $panjang = false): string
    {
        $lease = $this->lease;
        if ($lease && $lease->siklus === 'tahunan') {
            $label = $this->periode_mulai->year.'/'.$this->periode_selesai->year;

            return $this->cicilan_ke ? $label.', cicilan '.$this->cicilan_ke.'/'.$lease->cicilan_jumlah : $label;
        }

        return ($panjang ? Format::BULAN_PANJANG : Format::BULAN_PENDEK)[$this->periode_mulai->month].' '.$this->periode_mulai->year;
    }
}
