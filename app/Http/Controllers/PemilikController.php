<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Occupancy;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit;
use App\Services\DashboardService;
use App\Services\ReportService;
use App\Support\Halaman;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** O01 sampai O07: Mode Pemilik, baca saja (FR-48 sampai FR-50, BR-25). */
class PemilikController extends Controller
{
    public function __construct(private readonly DashboardService $dasbor) {}

    private function tampil(string $view, array $data = []): View
    {
        $telat = Bill::query()->tanpaDemo()->terlambat()->count();

        return view($view, $data + ['jumlahTelat' => $telat]);
    }

    public function beranda(): View
    {
        $terlambat = $this->dasbor->terlambat();

        return $this->tampil('pemilik.beranda', [
            'r' => $this->dasbor->ringkasan(),
            'segera' => $this->dasbor->kueriAkanJatuhTempo()->limit(3)->get(),
            'telatJumlah' => $terlambat->pluck('lease.unit_id')->unique()->count(),
            'telatTotal' => (int) $terlambat->sum(fn (Bill $b) => $b->sisa()),
        ]);
    }

    public function kamar(Request $request): View
    {
        $jenis = $request->query('jenis') === Property::KONTRAKAN ? Property::KONTRAKAN : Property::KOST;
        $hari = CarbonImmutable::today('Asia/Jakarta')->toDateString();
        $units = Halaman::bagi(Unit::query()->aktif()
            ->whereHas('property', fn ($q) => $q->where('jenis', $jenis))
            ->with(['property', 'activeOccupancies.tenant', 'activeLease'])
            ->withCount(['activeOccupancies'])
            ->withExists(['leases as ada_telat' => fn ($q) => $q->where('status', 'aktif')->whereHas('bills', fn ($b) => $b->whereIn('status', Bill::BELUM_LUNAS)->whereDate('jatuh_tempo', '<', $hari))])
            ->orderBy('lantai')->orderBy('nomor')->orderBy('id'));

        return $this->tampil('pemilik.kamar', compact('units', 'jenis'));
    }

    public function detailKamar(Unit $unit): View
    {
        Gate::authorize('view', $unit);
        $unit->load(['property', 'activeLease.penanggungJawab', 'activeOccupancies.tenant']);
        $tagihan = $unit->activeLease?->bills()->whereIn('status', Bill::BELUM_LUNAS)->orderBy('jatuh_tempo')->first();
        $riwayat = Halaman::bagi(Occupancy::query()->with('tenant')->where('unit_id', $unit->id)->whereNotNull('selesai')
            ->orderByDesc('selesai')->orderByDesc('id'));

        return $this->tampil('pemilik.kamar-detail', compact('unit', 'tagihan', 'riwayat'));
    }

    public function penghuni(Tenant $tenant): View
    {
        Gate::authorize('view', $tenant);
        $tenant->load(['activeOccupancy.unit.property', 'activeDocuments.type']);
        $hunian = Halaman::bagi($tenant->occupancies()->with('unit'), 'hunian');
        $pembayaran = Halaman::bagi(Payment::query()->with('bill.lease.unit')
            ->where('status', 'aktif')
            ->whereHas('bill.lease.occupancies', fn ($q) => $q->where('tenant_id', $tenant->id))
            ->orderByDesc('tanggal')->orderByDesc('id'), 'bayar');

        return $this->tampil('pemilik.penghuni', compact('tenant', 'hunian', 'pembayaran'));
    }

    public function tagihan(): View
    {
        return $this->tampil('pemilik.tagihan', [
            'terlambat' => Halaman::bagi($this->dasbor->kueriTerlambat(), 'terlambat'),
            'segera' => Halaman::bagi($this->dasbor->kueriAkanJatuhTempo(), 'segera'),
            'hariIni' => CarbonImmutable::today('Asia/Jakarta'),
        ]);
    }

    public function laporan(Request $request, ReportService $report): View
    {
        $cepat = $request->query('cepat', '1b');
        $p = LaporanController::periode($request);
        $r = $report->ringkasan($p);

        return $this->tampil('pemilik.laporan', [
            'p' => $p,
            'r' => $r,
            'cepat' => $request->filled('dari') ? 'bebas' : $cepat,
            'kategori' => collect($r['per_kategori'])->where('jenis', 'pengeluaran')->take(5)->values(),
        ]);
    }

    public function akun(Request $request): View
    {
        $pengurus = User::query()->aktif()->where('peran', User::PENGURUS)->whereNotNull('no_wa')->orderBy('id')->first();

        return $this->tampil('pemilik.akun', ['user' => $request->user(), 'pengurus' => $pengurus]);
    }

    public function gantiSandi(Request $request): RedirectResponse
    {
        $request->validate([
            'sandi_lama' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:sandi_lama'],
        ], [], ['sandi_lama' => 'kata sandi lama', 'password' => 'kata sandi baru']);

        $user = $request->user();
        $user->forceFill(['password' => $request->string('password')->toString()])->save();
        // Keluarkan sesi lain, sesi ini tetap.
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $request->session()->put('password_hash_web', $user->getAuthPassword());
        Audit::catat('keamanan', 'Kata sandi diganti', $user, [], $user);

        return back()->with('status', 'Kata sandi berhasil diganti.');
    }
}
