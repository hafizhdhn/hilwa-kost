<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit;
use App\Support\PerangkatTepercaya;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** U02 Verifikasi 2 langkah (FR-02, SEC-04). Hanya untuk Pengurus yang sudah lolos kata sandi. */
class DuaLangkahController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->penggunaTertunda($request)) {
            return redirect()->route('login')->with('status', 'Sesi verifikasi berakhir. Silakan masuk lagi.');
        }

        return view('auth.dua-langkah', ['cadangan' => $request->boolean('cadangan')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->penggunaTertunda($request);
        if (! $user) {
            return redirect()->route('login')->with('status', 'Sesi verifikasi berakhir. Silakan masuk lagi.');
        }

        $pakaiCadangan = $request->boolean('cadangan');
        $data = $request->validate([
            'kode' => $pakaiCadangan ? ['required', 'string', 'max:64'] : ['required', 'string', 'regex:/^\s*\d{3}\s?\d{3}\s*$/'],
        ], ['kode.regex' => 'Kode harus 6 digit angka.'], ['kode' => 'kode']);

        $kunci = MasukController::kunciLimiter('2fa', (string) $user->id, $request->ip());
        $maks = (int) config('hilwa.maks_gagal_login', 5);
        $detik = (int) config('hilwa.kunci_login_menit', 15) * 60;

        if (RateLimiter::tooManyAttempts($kunci, $maks)) {
            throw ValidationException::withMessages(['kode' => MasukController::pesanTerkunci(RateLimiter::availableIn($kunci))]);
        }

        $mfa = AppAuthentication::make()->recoverable();
        $kode = preg_replace('/\s+/', '', $data['kode']);
        $sah = $pakaiCadangan
            ? $mfa->verifyRecoveryCode($kode, $user)
            : $mfa->verifyCode($kode, $user->getAppAuthenticationSecret());

        if (! $sah) {
            RateLimiter::hit($kunci, $detik);
            if (RateLimiter::tooManyAttempts($kunci, $maks)) {
                Audit::catat('keamanan', '2FA terkunci', $user, ['ip' => $request->ip()]);
                throw ValidationException::withMessages(['kode' => MasukController::pesanTerkunci($detik)]);
            }

            throw ValidationException::withMessages(['kode' => $pakaiCadangan ? 'Kode cadangan salah atau sudah dipakai.' : 'Kode salah atau sudah kedaluwarsa.']);
        }

        RateLimiter::clear($kunci);
        $ingat = (bool) $request->session()->get('login.ingat', false);
        if ($ingat) {
            PerangkatTepercaya::tandai($user);
        }
        if ($pakaiCadangan) {
            Audit::catat('keamanan', 'Masuk memakai kode cadangan', $user, [], $user);
        }

        return MasukController::selesaikan($request, $user, $ingat);
    }

    private function penggunaTertunda(Request $request): ?User
    {
        $id = $request->session()->get('login.id');
        $sampai = (int) $request->session()->get('login.sampai', 0);
        if (! $id || $sampai < now()->getTimestamp()) {
            return null;
        }
        $user = User::query()->find($id);

        return $user && $user->aktif && $user->isPengurus() ? $user : null;
    }
}
