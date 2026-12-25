<?php

namespace App\Http\Middleware;

use App\Services\AkunPenghuniService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Membatasi rute untuk peran tertentu. Akun nonaktif langsung dikeluarkan. */
class PastikanPeran
{
    public function handle(Request $request, Closure $next, string ...$peran): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }
        // BR-36: akun penghuni yang sudah keluar mati tepat waktu walau proses harian belum jalan.
        if ($user->aktif && AkunPenghuniService::harusNonaktif($user)) {
            app(AkunPenghuniService::class)->nonaktifkan($user, 'Sudah keluar dari kamar', null);
        }
        if (! $user->aktif) {
            auth()->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('status', 'Akun kamu dinonaktifkan. Hubungi Pengurus.');
        }
        if (! in_array($user->peran, $peran, true)) {
            if ($user->isPengurus() && ! $request->expectsJson()) {
                return redirect('/pengurus');
            }
            abort(403, 'Kamu tidak punya akses ke halaman ini.');
        }

        return $next($request);
    }
}
