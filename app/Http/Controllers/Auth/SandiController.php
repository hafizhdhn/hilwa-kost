<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit;
use App\Support\PerangkatTepercaya;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as AturanSandi;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** U03 Lupa dan atur ulang kata sandi (FR-04). Tautan berlaku 60 menit dan sekali pakai. */
class SandiController extends Controller
{
    public const PESAN_TERKIRIM = 'Jika email terdaftar, tautan untuk mengatur ulang kata sandi sudah dikirim. Periksa juga folder spam.';

    public function lupa(): View
    {
        return view('auth.lupa-sandi');
    }

    public function kirim(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:190']], [], ['email' => 'email']);

        $user = User::query()->aktif()->staf()->whereRaw('lower(email) = ?', [Str::lower($request->string('email'))])->first();
        if ($user) {
            // Hasil (terkirim, dibatasi, dll.) sengaja tidak ditampilkan agar email terdaftar tidak bisa ditebak.
            Password::broker()->sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', self::PESAN_TERKIRIM);
    }

    public function atur(Request $request, string $token): View
    {
        return view('auth.atur-sandi', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', AturanSandi::defaults()],
        ], [], ['password' => 'kata sandi baru', 'email' => 'email']);

        $status = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $sandi): void {
                $user->forceFill(['password' => $sandi, 'remember_token' => Str::random(60)])->save();
                // Keluarkan dari semua perangkat setelah sandi diganti.
                DB::table('sessions')->where('user_id', $user->id)->delete();
                PerangkatTepercaya::lupakan();
                Audit::catat('keamanan', 'Kata sandi diatur ulang', $user, [], $user);
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Tautan tidak berlaku atau sudah kedaluwarsa. Minta tautan baru.']);
        }

        return redirect()->route('login')->with('status', 'Kata sandi berhasil diganti. Silakan masuk dengan kata sandi baru.');
    }
}
