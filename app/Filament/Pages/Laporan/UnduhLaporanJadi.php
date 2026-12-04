<?php

namespace App\Filament\Pages\Laporan;

use App\Exports\LaporanJadi;
use App\Services\ReportService;
use Filament\Pages\Page;

/** P19 Unduh Laporan Jadi (FR-43): Excel baku satu klik dengan rumus hidup. */
class UnduhLaporanJadi extends Page
{
    use FilterLaporan;

    protected string $view = 'filament.laporan.jadi';

    protected static ?string $slug = 'laporan/jadi';

    protected static ?string $title = 'Unduh Laporan Jadi';

    protected static bool $shouldRegisterNavigation = false;

    public function getSubheading(): ?string
    {
        return 'File Excel siap pakai dengan format yang sama setiap bulan.';
    }

    public function getBreadcrumbs(): array
    {
        return [Laporan::getUrl() => 'Laporan', 'Unduh Laporan Jadi'];
    }

    protected function getViewData(): array
    {
        $p = $this->periode();
        $r = app(ReportService::class)->ringkasan($p, $this->filter());
        $n = $r['pemasukan']->count() + $r['pengeluaran']->count();

        return [
            'o' => $this->opsiFilter(),
            'r' => $r,
            'namaBerkas' => app(LaporanJadi::class)->namaBerkas($p),
            // Perkiraan kasar: kerangka sekitar 20 KB ditambah sekitar 120 byte per baris detail.
            'ukuran' => max(20, (int) round((20_000 + 120 * ($n + $r['tunggakan']->count())) / 1000 / 10) * 10),
            'unduh' => route('laporan.jadi', $this->kueri()),
        ];
    }
}
