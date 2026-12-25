<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Property;
use App\Models\ReminderLog;
use App\Models\Tenant;
use App\Models\Unit;
use App\Support\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Data untuk P01 Dashboard Pengurus dan O01 Beranda Pemilik (FR-48, FR-51).
 * Angka uang memakai ReportService dengan periode bulan berjalan supaya sama dengan Laporan.
 */
final class DashboardService
{
    public function __construct(private readonly ReportService $report) {}

    private function hariIni(): CarbonImmutable
    {
        return CarbonImmutable::today('Asia/Jakarta');
    }

    /** @return array<string, mixed> */
    public function ringkasan(): array
    {
        $r = $this->report->ringkasan(Periode::bulanIni($this->hariIni()));
        $kamar = Unit::query()->aktif()->with('property')->withCount('activeOccupancies')->get()
            ->groupBy(fn (Unit $u) => $u->property->jenis)
            ->map(fn ($g) => ['terisi' => $g->where('active_occupancies_count', '>', 0)->count(), 'total' => $g->count()]);

        return [
            'masuk' => $r['masuk'],
            'keluar' => $r['keluar'],
            'saldo' => $r['saldo'],
            'kost' => $kamar[Property::KOST] ?? ['terisi' => 0, 'total' => 0],
            'kontrakan' => $kamar[Property::KONTRAKAN] ?? ['terisi' => 0, 'total' => 0],
            'penghuni_aktif' => Tenant::query()->aktif()->whereDoesntHave('activeOccupancy.unit', fn ($u) => $u->where('nomor', 'like', AkunDemo::AWALAN_KAMAR.'%')->where('aktif', false))->count(),
        ];
    }

    private function tagihanQuery(): Builder
    {
        return Bill::query()->with('lease.unit.property', 'lease.penanggungJawab')->tanpaDemo()->whereIn('status', Bill::BELUM_LUNAS);
    }

    /** P01: kost 7 hari, kontrakan 35 hari ke depan (termasuk hari ini). */
    public function jatuhTempoTerdekat(int $batas = 8): Collection
    {
        $hari = $this->hariIni();

        return $this->tagihanQuery()
            ->whereDate('jatuh_tempo', '>=', $hari->toDateString())
            ->where(fn ($q) => $q
                ->where(fn ($k) => $k->whereDate('jatuh_tempo', '<=', $hari->addDays(7)->toDateString())->whereHas('lease.unit.property', fn ($p) => $p->where('jenis', Property::KOST)))
                ->orWhere(fn ($k) => $k->whereDate('jatuh_tempo', '<=', $hari->addDays(35)->toDateString())->whereHas('lease.unit.property', fn ($p) => $p->where('jenis', Property::KONTRAKAN))))
            ->orderBy('jatuh_tempo')->orderBy('id')
            ->limit($batas)->get();
    }

    /** Tagihan yang jatuh tempo dalam N hari ke depan (O05 dan O01). */
    public function kueriAkanJatuhTempo(int $hari = 35): Builder
    {
        $h = $this->hariIni();

        return $this->tagihanQuery()
            ->whereBetween('jatuh_tempo', [$h->toDateString(), $h->addDays($hari)->toDateString()])
            ->orderBy('jatuh_tempo')->orderBy('id');
    }

    public function kueriTerlambat(): Builder
    {
        return $this->tagihanQuery()->whereDate('jatuh_tempo', '<', $this->hariIni()->toDateString())->orderBy('jatuh_tempo')->orderBy('id');
    }

    public function terlambat(): Collection
    {
        return $this->kueriTerlambat()->get();
    }

    /** @return list<array{judul: string, jumlah: int, url: string, warna: string}> */
    public function perluTindakan(): array
    {
        $hari = $this->hariIni();
        $awalBulan = $hari->startOfMonth()->toDateString();

        $pemasukanTanpaBukti = Income::query()->where('tanggal', '>=', $awalBulan)->where('sumber', '!=', 'deposit')
            ->whereDoesntHave('attachments')
            ->where(fn ($q) => $q->whereDoesntHave('payment')->orWhereHas('payment', fn ($p) => $p->whereDoesntHave('attachments')))
            ->where('metode', '!=', 'tunai')->count();
        $pengeluaranTanpaBukti = Expense::query()->where('tanggal', '>=', $awalBulan)->whereDoesntHave('attachments')->count();
        $tanpaKtp = Tenant::query()->aktif()->whereDoesntHave('activeDocuments', fn ($q) => $q->whereHas('type', fn ($t) => $t->where('wajib', true)))->count();
        $lebihKapasitas = Unit::query()->aktif()->withCount('activeOccupancies')->get()->filter(fn (Unit $u) => $u->active_occupancies_count > $u->kapasitas)->count();
        $pengingatGagal = ReminderLog::query()->where('status', 'gagal')->whereDate('tanggal', '>=', $hari->subDays(7)->toDateString())->count();
        $hariHapus = ParameterService::ambil(ParameterService::PERINGATAN_HAPUS);
        $akanDihapus = Tenant::query()->whereDoesntHave('activeOccupancy')->whereNotNull('simpan_sampai')
            ->whereBetween('simpan_sampai', [$hari->toDateString(), $hari->addDays($hariHapus)->toDateString()])->count();

        $depositBelumKembali = Deposit::query()->belumKembali()->count();

        return array_values(array_filter([
            ['judul' => 'Deposit belum dikembalikan', 'jumlah' => $depositBelumKembali, 'url' => '/pengurus/riwayat-penghuni?filters[deposit][value]=belum_kembali', 'warna' => 'warning'],
            ['judul' => 'Pengeluaran tanpa bukti bulan ini', 'jumlah' => $pengeluaranTanpaBukti, 'url' => '/pengurus/pengeluaran?filters[bukti][value]=0', 'warna' => 'warning'],
            ['judul' => 'Pemasukan non-tunai tanpa bukti', 'jumlah' => $pemasukanTanpaBukti, 'url' => '/pengurus/pemasukan?filters[bukti][value]=0', 'warna' => 'warning'],
            ['judul' => 'Penghuni belum ada KTP', 'jumlah' => $tanpaKtp, 'url' => '/pengurus/penghuni?filters[dokumen][value]=0', 'warna' => 'danger'],
            ['judul' => 'Kamar melebihi kapasitas', 'jumlah' => $lebihKapasitas, 'url' => '/pengurus/kamar', 'warna' => 'warning'],
            ['judul' => 'Pengingat gagal 7 hari terakhir', 'jumlah' => $pengingatGagal, 'url' => '/pengurus/pengingat?filters[status][value]=gagal', 'warna' => 'danger'],
            ['judul' => 'Data penghuni akan dihapus '.$hariHapus.' hari lagi', 'jumlah' => $akanDihapus, 'url' => '/pengurus/pengaturan/privasi', 'warna' => 'gray'],
        ], fn ($i) => $i['jumlah'] > 0));
    }

    /** @return list<array{label: string, masuk: int, keluar: int}> */
    public function grafik(int $bulan = 6): array
    {
        $h = $this->hariIni();
        $p = new Periode($h->startOfMonth()->subMonthsNoOverflow($bulan - 1), $h->endOfMonth()->startOfDay());

        return array_map(fn ($b) => ['label' => $b['label'], 'masuk' => $b['masuk'], 'keluar' => $b['keluar']], $this->report->ringkasan($p)['per_bulan']);
    }
}
