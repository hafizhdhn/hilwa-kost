<?php

namespace App\Filament\Pages\Laporan;

use App\Models\Expense;
use App\Models\Income;
use App\Services\ReportService;
use App\Support\Halaman;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** P18 Laporan di layar (FR-41, FR-42). Angka sama dengan Excel karena memakai ReportService yang sama. */
class Laporan extends Page
{
    use FilterLaporan;

    protected string $view = 'filament.laporan.laporan';

    protected static ?string $slug = 'laporan';

    protected static ?string $title = 'Laporan';

    protected static ?string $navigationLabel = 'Laporan';

    protected static string|\UnitEnum|null $navigationGroup = 'Uang';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 3;

    public int $hal = 1;

    public static function getNavigationItems(): array
    {
        return collect(parent::getNavigationItems())->map(fn ($item) => $item->isActiveWhen(fn () => request()->routeIs('filament.pengurus.pages.laporan*')))->all();
    }

    public function getSubheading(): ?string
    {
        return 'Periode aktif: '.$this->periode()->label().', '.mb_strtolower($this->labelFilter()).'.';
    }

    protected function setelahFilterBerubah(): void
    {
        $this->hal = 1;
    }

    public function keHalaman(int $hal): void
    {
        $this->hal = max(1, $hal);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kustom')->label('Export Kustom')->icon(Heroicon::OutlinedFunnel)->outlined()
                ->url(fn () => ExportKustomPage::getUrl($this->kueri())),
            Action::make('jadi')->label('Unduh Laporan Jadi (Excel)')->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn () => route('laporan.jadi', $this->kueri())),
        ];
    }

    protected function getViewData(): array
    {
        $r = app(ReportService::class)->ringkasan($this->periode(), $this->filter());
        /** @var Collection<int, Income|Expense> $transaksi */
        $transaksi = $r['pemasukan']->concat($r['pengeluaran'])
            ->sortBy([fn ($a, $b) => $b->tanggal <=> $a->tanggal, fn ($a, $b) => $b->id <=> $a->id])->values();
        $perHal = Halaman::UKURAN;
        $jumlahHal = max(1, (int) ceil($transaksi->count() / $perHal));
        $this->hal = min($this->hal, $jumlahHal);

        return [
            'o' => $this->opsiFilter(),
            'r' => $r,
            'tanpaBukti' => $r['pengeluaran']->filter(fn (Expense $e) => $e->attachments->isEmpty())->count(),
            'transaksi' => $transaksi->forPage($this->hal, $perHal),
            'totalTransaksi' => $transaksi->count(),
            'jumlahHal' => $jumlahHal,
            'perHal' => $perHal,
        ];
    }
}
