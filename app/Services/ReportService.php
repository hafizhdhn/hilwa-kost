<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Category;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Property;
use App\Models\Unit;
use App\Support\Format;
use App\Support\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan di layar (FR-41) dan sumber data Excel (FR-43, FR-44). Angka layar dan Excel memakai query yang sama.
 */
final class ReportService
{
    /**
     * @param  array{property_id?: int|null, jenis?: string|null, category_id?: int|null, unit_id?: int|null}  $filter
     */
    public function incomes(Periode $p, array $filter = []): Builder
    {
        return Income::query()
            ->with(['property', 'unit', 'tenant', 'category', 'payment.bill', 'attachments', 'payment.attachments'])
            ->whereBetween('tanggal', [$p->dari->toDateString(), $p->sampai->toDateString()])
            ->when($filter['property_id'] ?? null, fn ($q, $v) => $q->where('property_id', $v))
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->whereHas('property', fn ($w) => $w->where('jenis', $v)))
            ->when($filter['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when($filter['unit_id'] ?? null, fn ($q, $v) => $q->where('unit_id', $v))
            ->orderBy('tanggal')->orderBy('id');
    }

    public function expenses(Periode $p, array $filter = []): Builder
    {
        return Expense::query()
            ->with(['property', 'unit', 'category', 'attachments'])
            ->whereBetween('tanggal', [$p->dari->toDateString(), $p->sampai->toDateString()])
            ->when($filter['property_id'] ?? null, fn ($q, $v) => $q->where('property_id', $v))
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->whereHas('property', fn ($w) => $w->where('jenis', $v)))
            ->when($filter['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when($filter['unit_id'] ?? null, fn ($q, $v) => $q->where('unit_id', $v))
            ->orderBy('tanggal')->orderBy('id');
    }

    /** Tagihan belum lunas yang jatuh temponya sampai akhir periode. */
    public function tunggakan(Periode $p, array $filter = []): Collection
    {
        return Bill::query()
            ->with('lease.unit.property', 'lease.penanggungJawab')
            ->tanpaDemo()
            ->whereIn('status', Bill::BELUM_LUNAS)
            ->whereDate('jatuh_tempo', '<=', min($p->sampai, CarbonImmutable::today('Asia/Jakarta'))->toDateString())
            ->when($filter['property_id'] ?? null, fn ($q, $v) => $q->whereHas('lease.unit', fn ($w) => $w->where('property_id', $v)))
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->whereHas('lease.unit.property', fn ($w) => $w->where('jenis', $v)))
            ->when($filter['unit_id'] ?? null, fn ($q, $v) => $q->whereHas('lease', fn ($w) => $w->where('unit_id', $v)))
            ->orderBy('jatuh_tempo')
            ->get();
    }

    /**
     * Ringkasan lengkap untuk layar.
     *
     * @return array<string, mixed>
     */
    public function ringkasan(Periode $p, array $filter = []): array
    {
        $masuk = $this->incomes($p, $filter)->get();
        $keluar = $this->expenses($p, $filter)->get();
        $deposit = Category::query()->where('kunci_sistem', Category::DEPOSIT)->value('id');
        $kembali = Category::query()->where('kunci_sistem', Category::PENGEMBALIAN_DEPOSIT)->value('id');

        $totalMasuk = (int) $masuk->sum('jumlah');
        $totalKeluar = (int) $keluar->sum('jumlah');
        $depositMasuk = (int) $masuk->where('category_id', $deposit)->sum('jumlah');
        $depositKembali = (int) $keluar->where('category_id', $kembali)->sum('jumlah');

        $properti = Property::query()->orderBy('jenis')->orderBy('id')->get();
        $perProperti = $properti
            ->when($filter['property_id'] ?? null, fn ($c, $v) => $c->where('id', $v))
            ->when($filter['jenis'] ?? null, fn ($c, $v) => $c->where('jenis', $v))
            ->map(fn (Property $pr) => [
                'nama' => $pr->nama,
                'jenis' => $pr->jenis,
                'masuk' => (int) $masuk->where('property_id', $pr->id)->sum('jumlah'),
                'keluar' => (int) $keluar->where('property_id', $pr->id)->sum('jumlah'),
            ])->values()->all();
        $umum = (int) $keluar->whereNull('property_id')->sum('jumlah');
        if ($umum > 0) {
            $perProperti[] = ['nama' => 'Umum', 'jenis' => 'umum', 'masuk' => 0, 'keluar' => $umum];
        }
        foreach ($perProperti as &$r) {
            $r['saldo'] = $r['masuk'] - $r['keluar'];
        }
        unset($r);

        $perKategori = collect();
        foreach (['pemasukan' => $masuk, 'pengeluaran' => $keluar] as $jenis => $data) {
            $total = (int) $data->sum('jumlah');
            foreach ($data->groupBy('category_id') as $rows) {
                $jml = (int) $rows->sum('jumlah');
                $perKategori->push(['jenis' => $jenis, 'nama' => $rows->first()->category->nama, 'total' => $jml, 'persen' => $total > 0 ? round($jml / $total * 100, 1) : 0]);
            }
        }

        $perBulan = [];
        $kumulatif = 0;
        $bulan = $p->dari->startOfMonth();
        while ($bulan->lessThanOrEqualTo($p->sampai)) {
            $awal = max($bulan, $p->dari);
            $akhir = min($bulan->endOfMonth()->startOfDay(), $p->sampai);
            $mIn = $masuk->filter(fn (Income $i) => $i->tanggal->betweenIncluded($awal, $akhir));
            $mOut = $keluar->filter(fn (Expense $e) => $e->tanggal->betweenIncluded($awal, $akhir));
            $kost = (int) $mIn->filter(fn ($i) => $i->property?->jenis === Property::KOST)->sum('jumlah');
            $kontrakan = (int) $mIn->filter(fn ($i) => $i->property?->jenis === Property::KONTRAKAN)->sum('jumlah');
            $out = (int) $mOut->sum('jumlah');
            $saldo = $kost + $kontrakan - $out;
            $kumulatif += $saldo;
            $perBulan[] = ['bulan' => $bulan, 'label' => Format::BULAN_PENDEK[$bulan->month].' '.$bulan->year, 'masuk_kost' => $kost, 'masuk_kontrakan' => $kontrakan, 'masuk' => $kost + $kontrakan, 'keluar' => $out, 'saldo' => $saldo, 'kumulatif' => $kumulatif];
            $bulan = $bulan->addMonth();
        }

        $tunggakan = $this->tunggakan($p, $filter);

        $unitQ = Unit::query()->aktif()->with('property')->withCount('activeOccupancies')
            ->when($filter['property_id'] ?? null, fn ($q, $v) => $q->where('property_id', $v))
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->whereHas('property', fn ($w) => $w->where('jenis', $v)));
        $units = $unitQ->get();

        // BR-46: hanya deposit yang sudah diterima dan belum dikembalikan, termasuk milik penghuni yang sudah keluar.
        $depositDipegang = Deposit::totalDipegang(Deposit::query()
            ->when($filter['property_id'] ?? null, fn ($q, $v) => $q->whereHas('lease.unit', fn ($w) => $w->where('property_id', $v)))
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->whereHas('lease.unit.property', fn ($w) => $w->where('jenis', $v))));

        return [
            'periode' => $p,
            'masuk' => $totalMasuk,
            'keluar' => $totalKeluar,
            'saldo' => $totalMasuk - $totalKeluar,
            'deposit_masuk' => $depositMasuk,
            'deposit_kembali' => $depositKembali,
            'saldo_tanpa_deposit' => ($totalMasuk - $depositMasuk) - ($totalKeluar - $depositKembali),
            'deposit_dipegang' => $depositDipegang,
            'per_properti' => $perProperti,
            'per_kategori' => $perKategori->sortByDesc('total')->values()->all(),
            'per_bulan' => $perBulan,
            'tunggakan' => $tunggakan,
            'total_tunggakan' => (int) $tunggakan->sum(fn (Bill $b) => $b->sisa()),
            'kamar_terisi' => $units->where('active_occupancies_count', '>', 0)->count(),
            'kamar_kosong' => $units->where('active_occupancies_count', 0)->count(),
            'kamar_per_jenis' => $units->groupBy(fn ($u) => $u->property->jenis)->map(fn ($g) => ['terisi' => $g->where('active_occupancies_count', '>', 0)->count(), 'total' => $g->count()])->all(),
            'pemasukan' => $masuk,
            'pengeluaran' => $keluar,
        ];
    }

    /** Lima kategori pengeluaran terbesar (O06). */
    public function kategoriPengeluaranTerbesar(Periode $p, int $n = 5): array
    {
        return collect($this->ringkasan($p)['per_kategori'])->where('jenis', 'pengeluaran')->take($n)->values()->all();
    }
}
