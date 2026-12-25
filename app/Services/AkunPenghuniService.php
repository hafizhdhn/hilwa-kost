<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\AccountLink;
use App\Models\Occupancy;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use App\Support\NomorWa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Akun Penghuni (FR-57 sampai FR-59, BR-34 sampai BR-36, SEC-17). Peran selalu Penghuni dan tidak bisa diganti.
 */
final class AkunPenghuniService
{
    /** @return array{user: User, tautan: string} tautan undangan hanya tampil sekali */
    public function buat(Tenant $tenant, ?User $oleh): array
    {
        return DB::transaction(function () use ($tenant, $oleh) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            if (! $tenant->isAktif()) {
                throw new KonflikException('Akun hanya bisa dibuat untuk penghuni yang masih tinggal.');
            }
            if (User::query()->where('tenant_id', $tenant->id)->exists()) {
                throw new KonflikException('Penghuni ini sudah punya akun.');
            }
            $user = User::query()->create([
                'nama' => $tenant->nama, 'peran' => User::PENGHUNI, 'tenant_id' => $tenant->id, 'no_hp_hash' => $this->hashSah($tenant),
                'aktif' => true, 'kanal_notifikasi' => ['push' => true, 'email' => false, 'aplikasi' => false],
            ]);
            Audit::catat('akun', 'Akun penghuni dibuat', $user, ['penghuni' => $tenant->kode], $oleh);

            return ['user' => $user, 'tautan' => $this->buatTautan($user, AccountLink::UNDANGAN, $oleh)];
        });
    }

    /** Undangan baru; tautan lama langsung mati (BR-35). */
    public function kirimUlang(User $user, ?User $oleh): string
    {
        return DB::transaction(function () use ($user, $oleh) {
            $user = $this->kunci($user);
            if ($user->statusAkun() !== 'menunggu') {
                throw new KonflikException('Undangan hanya untuk akun yang belum membuat kata sandi.');
            }
            Audit::catat('akun', 'Undangan akun dikirim ulang', $user, [], $oleh);

            return $this->buatTautan($user, AccountLink::UNDANGAN, $oleh);
        });
    }

    /** Tautan atur ulang kata sandi. Kata sandi lama tetap berlaku sampai yang baru disimpan. */
    public function aturUlang(User $user, ?User $oleh): string
    {
        return DB::transaction(function () use ($user, $oleh) {
            $user = $this->kunci($user);
            if ($user->statusAkun() !== 'aktif') {
                throw new KonflikException('Atur ulang kata sandi hanya untuk akun yang aktif.');
            }
            Audit::catat('akun', 'Tautan atur ulang kata sandi dibuat', $user, [], $oleh);

            return $this->buatTautan($user, AccountLink::RESET, $oleh);
        });
    }

    public function nonaktifkan(User $user, string $alasan, ?User $oleh): void
    {
        $alasan = mb_substr(trim($alasan), 0, 255);
        if ($alasan === '') {
            throw ValidationException::withMessages(['alasan' => 'Alasan menonaktifkan wajib diisi.']);
        }
        DB::transaction(function () use ($user, $alasan, $oleh) {
            $user = $this->kunci($user);
            if (! $user->aktif) {
                return;
            }
            $user->update(['aktif' => false, 'alasan_nonaktif' => $alasan, 'dinonaktifkan_at' => now()]);
            $this->matikanTautan($user);
            $user->pushSubscriptions()->delete();
            self::akhiriSesi($user);
            Audit::catat('akun', 'Akun penghuni dinonaktifkan', $user, ['alasan' => $alasan], $oleh);
        });
        $user->refresh();
    }

    /** @return string|null tautan undangan baru bila penghuni belum pernah membuat kata sandi */
    public function aktifkan(User $user, ?User $oleh): ?string
    {
        $tautan = DB::transaction(function () use ($user, $oleh) {
            $user = $this->kunci($user);
            if ($user->aktif) {
                throw new KonflikException('Akun ini sudah aktif.');
            }
            if (! $user->tenant->isAktif()) {
                throw new KonflikException('Penghuni ini sudah tidak tinggal di Hilwa Kost.');
            }
            $user->update(['aktif' => true, 'alasan_nonaktif' => null, 'dinonaktifkan_at' => null, 'no_hp_hash' => $this->hashSah($user->tenant, $user)]);
            Audit::catat('akun', 'Akun penghuni diaktifkan lagi', $user, [], $oleh);

            return $user->password === null ? $this->buatTautan($user, AccountLink::UNDANGAN, $oleh) : null;
        });
        $user->refresh();

        return $tautan;
    }

    public function cariTautan(string $token): ?AccountLink
    {
        $link = AccountLink::query()->with('user.tenant.activeOccupancy.unit.property')->berlaku()->where('token_hash', AccountLink::hash($token))->first();

        return $link && $link->user->aktif && $link->user->isPenghuni() && ! self::harusNonaktif($link->user) ? $link : null;
    }

    /** Tautan baru dianggap terpakai saat kata sandi disimpan, bukan saat dibuka. Null bila tautan sudah tidak berlaku. */
    public function pakaiTautan(string $token, #[\SensitiveParameter] string $sandi): ?User
    {
        return DB::transaction(function () use ($token, $sandi) {
            $link = AccountLink::query()->where('token_hash', AccountLink::hash($token))->lockForUpdate()->first();
            if (! $link || ! $this->cariTautan($token)) {
                return null;
            }
            $user = $this->kunci($link->user);
            $user->forceFill(['password' => $sandi])->save();
            $link->update(['dipakai_at' => now()]);
            $this->matikanTautan($user);
            self::akhiriSesi($user);
            Audit::catat('keamanan', $link->jenis === AccountLink::UNDANGAN ? 'Kata sandi pertama dibuat' : 'Kata sandi diatur ulang', $user, [], $user);

            return $user;
        });
    }

    /** Mengeluarkan akun dari semua perangkat, termasuk cookie "ingat saya". */
    public static function akhiriSesi(User $user, ?string $kecualiSesi = null): void
    {
        DB::table('sessions')->where('user_id', $user->id)->when($kecualiSesi, fn ($q) => $q->where('id', '!=', $kecualiSesi))->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }

    /** BR-36: akun mati sekian hari setelah tanggal keluar. Diperiksa juga di setiap permintaan, tidak menunggu proses harian. */
    public static function harusNonaktif(User $user, ?CarbonImmutable $hariIni = null): bool
    {
        if (! $user->isPenghuni() || ! $user->tenant_id) {
            return false;
        }
        $hunian = Occupancy::query()->where('tenant_id', $user->tenant_id);
        if ((clone $hunian)->whereNull('selesai')->exists()) {
            return false;
        }
        $keluar = $hunian->max('selesai');
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');

        return $keluar === null || CarbonImmutable::parse($keluar, 'Asia/Jakarta')->addDays(ParameterService::ambil(ParameterService::AKUN_NONAKTIF))->lessThanOrEqualTo($hariIni);
    }

    public function nonaktifkanYangKeluar(?CarbonImmutable $hariIni = null): int
    {
        $jumlah = 0;
        User::query()->aktif()->where('peran', User::PENGHUNI)->whereDoesntHave('tenant.activeOccupancy')->get()->each(function (User $u) use ($hariIni, &$jumlah) {
            if (self::harusNonaktif($u, $hariIni)) {
                $this->nonaktifkan($u, 'Sudah keluar dari kamar', null);
                $jumlah++;
            }
        });

        return $jumlah;
    }

    /** FR-57: nomor untuk masuk mengikuti No. HP di data penghuni. Dipanggil saat data penghuni disimpan. */
    public static function sinkronHp(Tenant $tenant): void
    {
        $user = User::query()->where('tenant_id', $tenant->id)->first();
        if (! $user) {
            return;
        }
        $ubah = $user->nama === $tenant->nama ? [] : ['nama' => $tenant->nama];
        $hash = User::hashHp($tenant->no_hp);
        if ($hash !== $user->no_hp_hash && ($user->aktif || $hash !== null)) {
            $ubah['no_hp_hash'] = $user->aktif ? (new self)->hashSah($tenant, $user) : $hash;
        }
        if ($ubah) {
            $user->update($ubah);
            if (isset($ubah['no_hp_hash'])) {
                Audit::catat('akun', 'Nomor HP untuk masuk diperbarui', $user, [], auth()->user());
            }
        }
    }

    /** Akun ikut dihapus bersama data identitas penghuni (FR-36). */
    public static function hapus(Tenant $tenant, ?User $oleh): void
    {
        if ($user = User::query()->where('tenant_id', $tenant->id)->first()) {
            self::akhiriSesi($user);
            $user->pushSubscriptions()->delete();
            Audit::catat('akun', 'Akun penghuni dihapus', $user, ['penghuni' => $tenant->kode], $oleh);
            $user->delete();
        }
    }

    /** Pesan siap kirim untuk tombol Kirim via WA. */
    public static function pesanWa(User $user, string $tautan, string $jenis = AccountLink::UNDANGAN): string
    {
        $depan = explode(' ', trim($user->nama))[0];
        $usaha = (string) Setting::ambil('nama_usaha');

        return $jenis === AccountLink::UNDANGAN
            ? "Assalamualaikum {$depan}, akun {$usaha} kamu sudah dibuat. Masuk pakai nomor HP ini. Buat kata sandi lewat tautan ini (berlaku ".ParameterService::ambil(ParameterService::UNDANGAN)." jam): {$tautan}. Jangan bagikan tautan ini ke siapa pun."
            : "Assalamualaikum {$depan}, ini tautan untuk mengatur ulang kata sandi akun {$usaha} kamu (berlaku ".ParameterService::ambil(ParameterService::RESET)." menit): {$tautan}. Jangan bagikan tautan ini ke siapa pun.";
    }

    private function hashSah(Tenant $tenant, ?User $kecuali = null): string
    {
        if (! NomorWa::valid($tenant->no_hp)) {
            throw ValidationException::withMessages(['no_hp' => 'Isi nomor HP penghuni yang benar dulu. Nomor itu dipakai untuk masuk.']);
        }
        $hash = User::hashHp($tenant->no_hp);
        if (User::query()->aktif()->where('no_hp_hash', $hash)->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali->id))->exists()) {
            throw ValidationException::withMessages(['no_hp' => 'Nomor HP ini sudah dipakai akun lain yang aktif.']);
        }

        return $hash;
    }

    private function kunci(User $user): User
    {
        $u = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        if (! $u->isPenghuni()) {
            throw new KonflikException('Aksi ini hanya untuk akun Penghuni.');
        }

        return $u;
    }

    private function matikanTautan(User $user): void
    {
        $user->accountLinks()->whereNull('dipakai_at')->whereNull('dibatalkan_at')->update(['dibatalkan_at' => now()]);
    }

    private function buatTautan(User $user, string $jenis, ?User $oleh): string
    {
        $this->matikanTautan($user);
        $token = bin2hex(random_bytes(32));
        $user->accountLinks()->create([
            'jenis' => $jenis, 'token_hash' => AccountLink::hash($token), 'dibuat_oleh' => $oleh?->id,
            'kedaluwarsa_at' => $jenis === AccountLink::UNDANGAN
                ? now()->addHours(ParameterService::ambil(ParameterService::UNDANGAN))
                : now()->addMinutes(ParameterService::ambil(ParameterService::RESET)),
        ]);

        return url('/undangan/'.$token);
    }
}
