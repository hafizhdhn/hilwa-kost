<?php

namespace App\Models;

use App\Services\AkunPenghuniService;
use App\Support\Format;
use App\Support\NomorWa;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['kode', 'nama', 'nik', 'no_kk', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'no_hp', 'alamat_asal', 'pekerjaan', 'kontak_darurat', 'foto_path', 'persetujuan_at', 'simpan_sampai', 'alasan_perpanjang', 'catatan'])]
#[Hidden(['nik', 'no_kk', 'nik_hash'])]
class Tenant extends Model
{
    use HasFactory, LogsActivity;

    /** Kolom sensitif yang disamarkan di jejak audit (FR-52). */
    public const SENSITIF = ['nik', 'no_kk', 'no_hp', 'alamat_asal', 'kontak_darurat'];

    protected function casts(): array
    {
        return [
            'nik' => 'encrypted',
            'no_kk' => 'encrypted',
            'no_hp' => 'encrypted',
            'alamat_asal' => 'encrypted',
            'kontak_darurat' => 'encrypted:array',
            'tanggal_lahir' => 'date:Y-m-d',
            'persetujuan_at' => 'date:Y-m-d',
            'simpan_sampai' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (Tenant $t) => AkunPenghuniService::sinkronHp($t));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('penghuni')
            ->logOnly(['kode', 'nama', 'nik', 'no_kk', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'no_hp', 'alamat_asal', 'pekerjaan', 'kontak_darurat', 'persetujuan_at', 'simpan_sampai', 'alasan_perpanjang', 'catatan'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /** SEC-08: NIK dicari lewat hash HMAC (blind index). */
    public static function hashNik(string $nik): string
    {
        return hash_hmac('sha256', preg_replace('/\D+/', '', $nik) ?? '', (string) config('hilwa.kunci_blind_index'));
    }

    public function setNikAttribute(?string $value): void
    {
        $bersih = $value === null ? null : (preg_replace('/\D+/', '', $value) ?: null);
        $this->attributes['nik'] = $bersih === null ? null : $this->castAttributeAsEncryptedString('nik', $bersih);
        $this->attributes['nik_hash'] = $bersih === null ? null : self::hashNik($bersih);
    }

    public function setNoHpAttribute(?string $value): void
    {
        $n = NomorWa::normalisasi($value);
        $this->attributes['no_hp'] = $n === null ? null : $this->castAttributeAsEncryptedString('no_hp', $n);
    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(Occupancy::class)->orderByDesc('mulai')->orderByDesc('id');
    }

    public function activeOccupancy(): HasOne
    {
        return $this->hasOne(Occupancy::class)->whereNull('selesai');
    }

    /** Hunian terakhir (aktif atau yang terakhir ditutup). */
    public function occupancyTerakhir(): HasOne
    {
        return $this->hasOne(Occupancy::class)->ofMany(['mulai' => 'max', 'id' => 'max']);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TenantDocument::class);
    }

    public function activeDocuments(): HasMany
    {
        return $this->hasMany(TenantDocument::class)->where('status', 'aktif');
    }

    /** Akun untuk masuk ke Mode Penghuni, bila sudah dibuat. */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** Deposit dari sewa yang ditanggung penghuni ini. */
    public function deposits(): HasManyThrough
    {
        return $this->hasManyThrough(Deposit::class, Lease::class, 'penanggung_jawab_id', 'lease_id')->orderBy('deposits.id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class)->orderBy('id');
    }

    /** Tagihan atas nama penghuni ini; dasar hak lihat Penghuni (BR-38). */
    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function akun(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function leasesAsPenanggungJawab(): HasMany
    {
        return $this->hasMany(Lease::class, 'penanggung_jawab_id');
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(DocumentAccessLog::class)->latest('created_at');
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->whereHas('activeOccupancy');
    }

    public function scopeCari(Builder $q, ?string $kata): Builder
    {
        if (! $kata) {
            return $q;
        }
        $kata = trim($kata);
        if (preg_match('/^\d{16}$/', $kata)) {
            return $q->where('nik_hash', self::hashNik($kata));
        }

        return $q->where(fn ($w) => $w->where('nama', 'ilike', '%'.$kata.'%')->orWhere('kode', 'ilike', '%'.$kata.'%')
            ->orWhereHas('vehicles', fn ($v) => $v->whereRaw("replace(nomor_polisi, ' ', '') ilike ?", ['%'.str_replace(' ', '', $kata).'%'])));
    }

    /** Kontak darurat dalam satu baris, mis. "Ibu Sari (Orang tua) 0813xxxx". */
    public function labelKontakDarurat(): string
    {
        $k = (array) ($this->kontak_darurat ?? []);
        if (! array_filter($k)) {
            return '-';
        }
        $teks = trim(($k['nama'] ?? '').(! empty($k['hubungan']) ? ' ('.$k['hubungan'].')' : ''));

        return trim($teks.' '.(! empty($k['no_hp']) ? Format::hpLokal(NomorWa::normalisasi($k['no_hp'])) : ''));
    }

    public function isAktif(): bool
    {
        return $this->activeOccupancy()->exists();
    }

    public function punyaKtp(): bool
    {
        return $this->activeDocuments()->whereHas('type', fn ($q) => $q->where('wajib', true))->exists();
    }

    public function tanggalMasukPertama(): ?string
    {
        return $this->occupancies()->reorder()->orderBy('mulai')->value('mulai');
    }

    public function tanggalKeluar(): ?string
    {
        return $this->occupancies()->reorder()->where('jenis_akhir', 'keluar')->orderByDesc('selesai')->value('selesai');
    }
}
