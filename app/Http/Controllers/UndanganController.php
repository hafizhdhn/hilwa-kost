<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\MasukController;
use App\Models\AccountLink;
use App\Services\AkunPenghuniService;
use App\Services\ParameterService;
use App\Services\PenghuniService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** U05: Penghuni membuat kata sandinya sendiri lewat tautan undangan atau atur ulang (FR-58, BR-35, SEC-17). */
class UndanganController extends Controller
{
    public function __construct(private readonly AkunPenghuniService $akun) {}

    /** Membuka tautan tidak menghanguskannya; tautan mati saat kata sandi disimpan. */
    public function tampil(string $token): View|Response
    {
        $link = $this->akun->cariTautan($token);
        if (! $link) {
            return $this->tidakBerlaku($token);
        }

        return view('auth.undangan', [
            'token' => $token,
            'undangan' => $link->jenis === AccountLink::UNDANGAN,
            'depan' => explode(' ', trim($link->user->nama))[0],
            'kamar' => $link->user->tenant->activeOccupancy?->unit->namaLengkap(),
            'hp' => Format::samarkanHp($link->user->tenant->no_hp),
        ]);
    }

    public function simpan(Request $request, string $token): RedirectResponse|Response
    {
        if (! $this->akun->cariTautan($token)) {
            return $this->tidakBerlaku($token);
        }
        $request->validate(['password' => ['required', 'string', 'max:200', 'confirmed', Password::defaults()]], [], ['password' => 'kata sandi']);

        $user = $this->akun->pakaiTautan($token, $request->string('password')->toString());
        if (! $user) {
            return $this->tidakBerlaku($token);
        }
        // Bila perangkat ini sedang dipakai akun lain, akun itu dikeluarkan dulu.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return MasukController::selesaikan($request, $user, false);
    }

    private function tidakBerlaku(string $token): Response
    {
        $reset = AccountLink::query()->where('token_hash', AccountLink::hash($token))->value('jenis') === AccountLink::RESET;
        $batas = $reset ? ParameterService::ambil(ParameterService::RESET).' menit' : ParameterService::ambil(ParameterService::UNDANGAN).' jam';

        return response()->view('auth.undangan-tidak-berlaku', ['batas' => $batas, 'kontak' => app(PenghuniService::class)->kontakPengurus()], 410);
    }
}
