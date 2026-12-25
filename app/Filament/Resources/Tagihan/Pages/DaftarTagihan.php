<?php

namespace App\Filament\Resources\Tagihan\Pages;

use App\Filament\Resources\Tagihan\TagihanResource;
use App\Models\Bill;
use App\Models\Property;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** P11 Tagihan dan jatuh tempo: tampilan daftar dan kalender. */
class DaftarTagihan extends ListRecords
{
    protected static string $resource = TagihanResource::class;

    protected static ?string $title = 'Tagihan dan jatuh tempo';

    #[Url]
    public string $tampilan = 'daftar';

    #[Url]
    public ?string $bulan = null;

    public function mount(): void
    {
        parent::mount();
        if (filled($kode = request()->query('bayar'))) {
            $this->defaultAction = 'bayar';
            $this->defaultActionArguments = ['kode' => (string) $kode];
        }
        if (! $this->bulan || ! preg_match('/^\d{4}-\d{2}$/', $this->bulan)) {
            $this->bulan = now('Asia/Jakarta')->format('Y-m');
        }
    }

    public function getSubheading(): ?string
    {
        $r = $this->ringkasan();

        return Format::bulanTahun(CarbonImmutable::today('Asia/Jakarta')).'. '.$r['terlambat_n'].' terlambat, '.$r['minggu_ini'].' jatuh tempo minggu ini, total belum dibayar '.Format::rupiah($r['total_belum']).'.';
    }

    public function getTabs(): array
    {
        return ['semua' => Tab::make('Semua')] + collect(Property::JENIS)->mapWithKeys(fn ($label, $jenis) => [
            $jenis => Tab::make($label)->modifyQueryUsing(fn (Builder $query) => $query->whereHas('lease.unit.property', fn ($p) => $p->where('jenis', $jenis))),
        ])->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('daftar')->label('Daftar')->icon(Heroicon::OutlinedListBullet)->color($this->tampilan === 'daftar' ? 'primary' : 'gray')->outlined($this->tampilan !== 'daftar')
                ->action(fn () => $this->tampilan = 'daftar'),
            Action::make('kalender')->label('Kalender')->icon(Heroicon::OutlinedCalendarDays)->color($this->tampilan === 'kalender' ? 'primary' : 'gray')->outlined($this->tampilan !== 'kalender')
                ->action(fn () => $this->tampilan = 'kalender'),
            TagihanResource::aksiBayar('catat')->icon(Heroicon::OutlinedPlus),
        ];
    }

    /** Dipakai oleh ?bayar=KODE dan oleh kalender. */
    public function bayarAction(): Action
    {
        return TagihanResource::aksiBayar('bayar');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.komponen.ringkasan-tagihan')->viewData(fn () => ['r' => $this->ringkasan()]),
            $this->getTabsContentComponent(),
            EmbeddedTable::make()->visible(fn () => $this->tampilan !== 'kalender'),
            View::make('filament.komponen.kalender-tagihan')->visible(fn () => $this->tampilan === 'kalender')
                ->viewData(fn () => $this->dataKalender()),
        ]);
    }

    public function geserBulan(int $arah): void
    {
        $this->bulan = CarbonImmutable::createFromFormat('Y-m-d', $this->bulan.'-01', 'Asia/Jakarta')->addMonthsNoOverflow($arah > 0 ? 1 : -1)->format('Y-m');
    }

    /** @return array<string, int> */
    public function ringkasan(): array
    {
        $hari = CarbonImmutable::today('Asia/Jakarta');
        $akhirBulan = $hari->endOfMonth()->toDateString();
        $belum = Bill::query()->tanpaDemo()->whereIn('status', Bill::BELUM_LUNAS)->whereDate('jatuh_tempo', '<=', $akhirBulan)->get();
        $telat = $belum->filter(fn (Bill $b) => $b->isTerlambat($hari));
        $belumBayar = $belum->filter(fn (Bill $b) => ! $b->isTerlambat($hari) && $b->status === 'belum_bayar');
        $sebagian = $belum->filter(fn (Bill $b) => ! $b->isTerlambat($hari) && $b->status === 'sebagian');
        $lunas = Bill::query()->where('status', 'lunas')->whereBetween('jatuh_tempo', [$hari->startOfMonth()->toDateString(), $akhirBulan])->get();

        return [
            'terlambat' => (int) $telat->sum(fn (Bill $b) => $b->sisa()), 'terlambat_n' => $telat->count(),
            'belum' => (int) $belumBayar->sum(fn (Bill $b) => $b->sisa()), 'belum_n' => $belumBayar->count(),
            'sebagian' => (int) $sebagian->sum(fn (Bill $b) => $b->sisa()), 'sebagian_n' => $sebagian->count(),
            'lunas' => (int) $lunas->sum('jumlah'), 'lunas_n' => $lunas->count(),
            'total_belum' => (int) $belum->sum(fn (Bill $b) => $b->sisa()),
            'minggu_ini' => $belum->filter(fn (Bill $b) => ! $b->isTerlambat($hari) && $b->jatuh_tempo->lessThanOrEqualTo($hari->addDays(6)))->count(),
        ];
    }

    /** @return array{bulan: CarbonImmutable, minggu: list<list<CarbonImmutable>>, tagihan: Collection<string, Collection<int, Bill>>, hariIni: CarbonImmutable} */
    private function dataKalender(): array
    {
        $awal = CarbonImmutable::createFromFormat('Y-m-d', $this->bulan.'-01', 'Asia/Jakarta')->startOfDay();
        $mulai = $awal->startOfWeek(CarbonImmutable::MONDAY);
        $selesai = $awal->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();
        $tagihan = Bill::query()->with(['lease.unit.property', 'lease.penanggungJawab'])
            ->where('status', '!=', 'dibatalkan')
            ->whereBetween('jatuh_tempo', [$mulai->toDateString(), $selesai->toDateString()])
            ->when(in_array($this->activeTab, array_keys(Property::JENIS), true), fn ($q) => $q->whereHas('lease.unit.property', fn ($p) => $p->where('jenis', $this->activeTab)))
            ->orderBy('jatuh_tempo')->get()
            ->groupBy(fn (Bill $b) => $b->jatuh_tempo->toDateString());
        $minggu = [];
        for ($d = $mulai; $d->lessThanOrEqualTo($selesai); $d = $d->addWeek()) {
            $minggu[] = array_map(fn ($i) => $d->addDays($i), range(0, 6));
        }

        return ['bulan' => $awal, 'minggu' => $minggu, 'tagihan' => $tagihan, 'hariIni' => CarbonImmutable::today('Asia/Jakarta')];
    }

    public function updatedTampilan(): void
    {
        $this->resetTable();
    }
}
