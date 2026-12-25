<?php

namespace App\Http\Controllers;

use App\Services\AkunPenghuniService;
use App\Services\Audit;
use App\Services\ParameterService;
use App\Services\PenghuniService;
use App\Services\PopupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** H01 sampai H04: Mode Penghuni, hanya melihat tagihan dan data dasar sendiri (FR-60 sampai FR-65, BR-37). */
class PenghuniController extends Controller
{
    public function __construct(private readonly PenghuniService $data) {}

    public function beranda(Request $request): View
    {
        return view('penghuni.beranda', ['d' => $this->data->beranda($request->user())]);
    }

    public function tagihan(Request $request): View
    {
        $tahun = $request->query('tahun');

        return view('penghuni.tagihan', [
            'd' => $this->data->tagihan($request->user(), is_string($tahun) && ctype_digit($tahun) && strlen($tahun) === 4 ? (int) $tahun : null),
            'bukanPj' => $this->data->bukanPenanggungJawab($request->user()),
        ]);
    }

    /** Kode milik orang lain dan kode yang tidak ada dibalas halaman 404 yang sama (SEC-16). */
    public function detail(Request $request, string $kode): View|Response
    {
        $t = $this->data->detail($request->user(), $kode);

        return $t ? view('penghuni.tagihan-detail', ['t' => $t]) : response()->view('penghuni.tidak-ditemukan', [], 404);
    }

    public function tutupPopup(Request $request, string $kode, PopupService $popup): RedirectResponse|Response
    {
        $bill = $this->data->cari($request->user(), $kode);
        if (! $bill) {
            return response()->view('penghuni.tidak-ditemukan', [], 404);
        }
        $popup->tutup($request->user(), $bill);

        return $request->boolean('lihat') ? redirect()->route('penghuni.tagihan.detail', $bill->kode) : redirect()->route('penghuni.beranda');
    }

    public function akun(Request $request): View
    {
        return view('penghuni.akun', [
            'hari' => ParameterService::ambil(ParameterService::POPUP),
            'langganan' => $request->user()->pushSubscriptions()->pluck('endpoint')->map(fn (string $e) => hash('sha256', $e))->implode(','),
        ]);
    }

    /** FR-64: hanya kata sandi yang berubah, isian lain diabaikan. Perangkat lain keluar. */
    public function gantiSandi(Request $request): RedirectResponse
    {
        $request->validate([
            'sandi_lama' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::defaults(), 'different:sandi_lama'],
        ], [], ['sandi_lama' => 'kata sandi lama', 'password' => 'kata sandi baru']);

        $user = $request->user();
        $user->forceFill(['password' => $request->string('password')->toString()])->save();
        AkunPenghuniService::akhiriSesi($user, $request->session()->getId());
        $request->session()->put('password_hash_web', $user->getAuthPassword());
        Audit::catat('keamanan', 'Kata sandi diganti', $user, [], $user);

        return redirect()->route('penghuni.akun')->with('status', 'Kata sandi berhasil diganti. Perangkat lain sudah keluar.');
    }

    public function tolak(Request $request): never
    {
        abort($request->isMethodSafe() ? 404 : 403);
    }
}
