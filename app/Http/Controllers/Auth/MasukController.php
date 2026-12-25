<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PemberitahuanSistem;
use App\Services\AkunPenghuniService;
use App\Services\Audit;
use App\Support\NomorWa;
use App\Support\PerangkatTepercaya;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** U01 Masuk (FR-01, FR-03, SEC-05). */
class MasukController extends Controller
{
    public const PESAN_GAGAL = 'Email, nomor HP, atau kata sandi salah.';

    /** Hanya tampil bila kata sandinya benar, supaya status akun tidak bisa ditebak orang lain. */
    public const PESAN_NONAKTIF = 'Akun kamu dinonaktifkan. Hubungi Pengurus.';

    public function create(): View
    {
        return view('auth.masuk');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
            'ingat' => ['nullable', 'boolean'],
        ], [], ['email' => 'email atau nomor HP', 'password' => 'kata sandi']);

        $kunci = self::kunciLimiter('masuk', self::identitas($data['email']), $request->ip());
        $maks = (int) config('hilwa.maks_gagal_login', 5);
        $detik = (int) config('hilwa.kunci_login_menit', 15) * 60;

        if (RateLimiter::tooManyAttempts($kunci, $maks)) {
            throw ValidationException::withMessages(['email' => self::pesanTerkunci(RateLimiter::availableIn($kunci))])->status(429);
        }

        $user = self::cariAkun($data['email']);

        // Hash tetap dihitung walau email tidak ada, supaya waktu respons tidak membocorkan email terdaftar.
        $cocok = Hash::check($data['password'], $user?->password ?? '$2y$12$abcdefghijklmnopqrstuuQ0r1A2b3C4d5E6f7G8h9I0j1K2l3M4m');

        if ($user && $cocok && AkunPenghuniService::harusNonaktif($user) && $user->aktif) {
            app(AkunPenghuniService::class)->nonaktifkan($user, 'Sudah keluar dari kamar', null);
        }

        if (! $user || ! $cocok || ! $user->aktif || $user->beranda() === null) {
            RateLimiter::hit($kunci, $detik);
            Audit::catat('keamanan', 'Gagal masuk', $user, ['masuk' => self::samarkan($data['email'])]);
            if (RateLimiter::tooManyAttempts($kunci, $maks)) {
                $this->beritahuTerkunci($data['email'], $request);

                throw ValidationException::withMessages(['email' => self::pesanTerkunci($detik)])->status(429);
            }

            throw ValidationException::withMessages(['email' => $user && $cocok && ! $user->aktif ? self::PESAN_NONAKTIF : self::PESAN_GAGAL]);
        }

        RateLimiter::clear($kunci);
        $ingat = $request->boolean('ingat');

        if ($user->isPengurus() && filled($user->getAppAuthenticationSecret()) && ! PerangkatTepercaya::berlaku($request, $user)) {
            $request->session()->put('login.id', $user->id);
            $request->session()->put('login.ingat', $ingat);
            $request->session()->put('login.sampai', now()->addMinutes(10)->getTimestamp());

            return redirect()->route('login.2fa');
        }

        return self::selesaikan($request, $user, $ingat);
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($user = $request->user()) {
            Audit::catat('keamanan', 'Keluar', $user, [], $user);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    public static function selesaikan(Request $request, User $user, bool $ingat): RedirectResponse
    {
        Auth::guard('web')->login($user, $ingat);
        $request->session()->regenerate();
        $request->session()->forget(['login.id', 'login.ingat', 'login.sampai']);
        $user->forceFill(['login_terakhir_at' => now()])->saveQuietly();
        Audit::catat('keamanan', 'Masuk', $user, ['ingat' => $ingat], $user);

        // Penghuni hanya boleh kembali ke halamannya sendiri, bukan ke alamat panel yang sempat dibuka sebelum masuk.
        if ($user->isPenghuni() && ! str_starts_with((string) parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH), '/penghuni')) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended(self::beranda($user));
    }

    public static function beranda(User $user): string
    {
        return $user->beranda() ?? abort(403, 'Peran akun ini tidak dikenal.');
    }

    public static function kunciLimiter(string $jenis, string $identitas, ?string $ip): string
    {
        return $jenis.':'.sha1(Str::lower($identitas).'|'.$ip);
    }

    public static function pesanTerkunci(int $detik): string
    {
        $menit = max(1, (int) ceil($detik / 60));

        return "Terlalu banyak percobaan, coba lagi dalam {$menit} menit.";
    }

    /** Nomor HP ditulis 08xx, 628xx, atau +62 8xx dianggap sama, supaya kunci 5 kali gagal tidak bisa diakali. */
    private static function identitas(string $isian): string
    {
        return str_contains($isian, '@') ? trim($isian) : (NomorWa::normalisasi($isian) ?? trim($isian));
    }

    /** Email untuk Pengurus dan Pemilik, nomor HP untuk Penghuni (FR-01). Akun aktif didahulukan bila nomor pernah dipakai akun lama. */
    private static function cariAkun(string $isian): ?User
    {
        if (str_contains($isian, '@')) {
            return User::query()->whereRaw('lower(email) = ?', [Str::lower(trim($isian))])->first();
        }
        $hash = User::hashHp($isian);

        return $hash ? User::query()->where('peran', User::PENGHUNI)->where('no_hp_hash', $hash)->orderByDesc('aktif')->orderByDesc('id')->first() : null;
    }

    private static function samarkan(string $isian): string
    {
        if (! str_contains($isian, '@')) {
            return str_repeat('*', max(0, mb_strlen($isian) - 3)).mb_substr($isian, -3);
        }

        return preg_replace('/(?<=.).(?=[^@]*@)/u', '*', $isian) ?? $isian;
    }

    private function beritahuTerkunci(string $email, Request $request): void
    {
        $samar = self::samarkan($email);
        Audit::catat('keamanan', 'Login terkunci', null, ['masuk' => $samar, 'ip' => $request->ip()]);
        $pengurus = User::query()->aktif()->where('peran', User::PENGURUS)->get();
        Notification::send($pengurus, new PemberitahuanSistem(
            'Login terkunci 15 menit',
            "Ada {$this->maks()} kali gagal masuk untuk akun {$samar}. Bila bukan kamu, segera ganti kata sandi.",
            '/pengurus/audit',
            'keamanan'
        ));
    }

    private function maks(): int
    {
        return (int) config('hilwa.maks_gagal_login', 5);
    }
}
