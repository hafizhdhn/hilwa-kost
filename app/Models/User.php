<?php

namespace App\Models;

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
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use SensitiveParameter;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['nama', 'email', 'password', 'peran', 'no_wa', 'kanal_notifikasi', 'aktif'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName
{
    use HasFactory, HasPushSubscriptions, LogsActivity, Notifiable;

    public const PENGURUS = 'pengurus';

    public const PEMILIK = 'pemilik';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'kanal_notifikasi' => 'array',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'aktif' => 'boolean',
            'login_terakhir_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('akun')
            ->logOnly(['nama', 'email', 'peran', 'no_wa', 'aktif', 'kanal_notifikasi'])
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
        return $this->email;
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
        $this->notify(new \App\Notifications\AturUlangSandi($token));
    }

    public function exportTemplates()
    {
        return $this->hasMany(ExportTemplate::class);
    }
}
