<?php

namespace App\Filament\Pages;

use App\Models\Bill;
use App\Services\DashboardService;
use App\Support\Format;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** P01 Dashboard (FR-51, FR-28, FR-40). */
class Dasbor extends Dashboard
{
    protected string $view = 'filament.halaman.dasbor';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = -10;

    public function getTitle(): string|Htmlable
    {
        $jam = now('Asia/Jakarta')->hour;
        $sapa = $jam < 11 ? 'pagi' : ($jam < 15 ? 'siang' : ($jam < 18 ? 'sore' : 'malam'));

        return 'Selamat '.$sapa.', '.explode(' ', auth()->user()->nama)[0];
    }

    public function getSubheading(): ?string
    {
        $telat = Bill::query()->tanpaDemo()->terlambat()->count();
        $segera = Bill::query()->tanpaDemo()->belumLunas()->whereBetween('jatuh_tempo', [now('Asia/Jakarta')->toDateString(), now('Asia/Jakarta')->addDays(7)->toDateString()])->count();
        $kalimat = match (true) {
            $telat > 0 && $segera > 0 => "Ada {$telat} tagihan terlambat dan {$segera} jatuh tempo minggu ini.",
            $telat > 0 => "Ada {$telat} tagihan terlambat.",
            $segera > 0 => "{$segera} tagihan jatuh tempo minggu ini.",
            default => 'Semua tagihan aman minggu ini.',
        };

        return Format::tanggalHari(now('Asia/Jakarta')).'. '.$kalimat;
    }

    public function getColumns(): int|array
    {
        return 1;
    }

    public function getWidgets(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('unduh')->label('Unduh Laporan')->icon(Heroicon::OutlinedArrowDownTray)->outlined()->color('gray')
                ->url(fn () => route('laporan.jadi', ['dari' => now('Asia/Jakarta')->startOfMonth()->toDateString(), 'sampai' => now('Asia/Jakarta')->toDateString()])),
            Action::make('bayar')->label('Catat Pembayaran')->icon(Heroicon::OutlinedBanknotes)
                ->url(fn () => '/pengurus/tagihan'),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $d = app(DashboardService::class);

        return [
            'r' => $d->ringkasan(),
            'jatuhTempo' => $d->jatuhTempoTerdekat(),
            'terlambat' => $d->terlambat(),
            'tindakan' => $d->perluTindakan(),
            'grafik' => $d->grafik(6),
        ];
    }
}
