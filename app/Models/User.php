<?php

namespace App\Models;

use App\Notifications\AturUlangSandi;
use App\Support\NomorWa;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use SensitiveParameter;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['nama', 'email', 'password', 'peran', 'no_wa', 'kanal_notifikasi', 'aktif', 'tenant_id', 'no_hp_hash', 'alasan_nonaktif', 'dinonaktifkan_at'])]
#[Hidden(['password', 'no_hp_hash', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName
{
    use HasFactory, HasPushSubscriptions, LogsActivity, Notifiable;

    public const PENGURUS = 'pengurus';

    public const PEMILIK = 'pemilik';

    public const PENGHUNI = 'penghuni';

    /** Peran yang mengelola atau memantau kost; penerima pengingat semua kamar (BR-09). */
    public const STAF = [self::PENGURUS, self::PEMILIK];

    public const LABEL_PERAN = ['pengurus' => 'Pengurus', 'pemilik' => 'Pemilik', 'penghuni' => 'Penghuni'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'kanal_notifikasi' => 'array',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'aktif' => 'boolean',
            'login_terakhir_at' => 'datetime',
            'dinonaktifkan_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('akun')
            ->logOnly(['nama', 'email', 'peran', 'no_wa', 'aktif', 'kanal_notifikasi', 'alasan_nonaktif'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function setNoWaAttribute(?string $value): void
    {
        $this->attributes['no_wa'] = NomorWa::normalisasi($value);
    }

    public function isPengurus(): bool
    {
        return $this->peran === self::PENGURUS;
    }

    public function isPemilik(): bool
    {
        return $this->peran === self::PEMILIK;
    }

    public function isPenghuni(): bool
    {
        return $this->peran === self::PENGHUNI;
    }

    /** Alamat awal menurut peran (FR-01). Null berarti peran tidak dikenal dan harus ditolak. */
    public function beranda(): ?string
    {
        return match ($this->peran) {
            self::PENGURUS => '/pengurus',
            self::PEMILIK => '/pemilik',
            self::PENGHUNI => '/penghuni',
            default => null,
        };
    }

    /** SEC-08: nomor HP untuk masuk dicari lewat hash HMAC, sama seperti NIK. */
    public static function hashHp(?string $nomor): ?string
    {
        $n = NomorWa::normalisasi($nomor);

        return $n === null ? null : hash_hmac('sha256', 'hp:'.$n, (string) config('hilwa.kunci_blind_index'));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function accountLinks(): HasMany
    {
        return $this->hasMany(AccountLink::class);
    }

    /** BR-36: Menunggu (belum membuat kata sandi), Aktif, atau Nonaktif. */
    public function statusAkun(): string
    {
        return match (true) {
            ! $this->aktif => 'nonaktif',
            $this->password === null => 'menunggu',
            default => 'aktif',
        };
    }

    public function scopeStaf(Builder $q): Builder
    {
        return $q->whereIn('peran', self::STAF);
    }

    public function kanalAktif(string $kanal): bool
    {
        return (bool) (($this->kanal_notifikasi ?? [])[$kanal] ?? false);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->aktif && $this->isPengurus();
    }

    public function getFilamentName(): string
    {
        return $this->nama;
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->two_factor_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->two_factor_secret = $secret;
        $this->save();
        activity('keamanan')->causedBy($this)->performedOn($this)->log($secret ? '2FA diaktifkan' : '2FA dinonaktifkan');
    }

    public function getAppAuthenticationHolderName(): string
    {
        return (string) $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->two_factor_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->two_factor_recovery_codes = $codes;
        $this->save();
    }

    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new AturUlangSandi($token));
    }

    public function exportTemplates()
    {
        return $this->hasMany(ExportTemplate::class);
    }
}
