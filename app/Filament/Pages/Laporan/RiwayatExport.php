<?php

namespace App\Filament\Pages\Laporan;

use App\Exports\ExportKustom;
use App\Exports\LaporanJadi;
use App\Models\ExportLog;
use App\Support\Format;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** P21 Riwayat export (FR-47): semua unduhan, bisa dibuat ulang dengan pengaturan yang sama. */
class RiwayatExport extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.laporan.riwayat';

    protected static ?string $slug = 'laporan/riwayat';

    protected static ?string $title = 'Riwayat Export';

    protected static bool $shouldRegisterNavigation = false;

    public function getSubheading(): ?string
    {
        return 'Semua file yang pernah diunduh, bisa dibuat ulang dengan pengaturan yang sama.';
    }

    public function getBreadcrumbs(): array
    {
        return [Laporan::getUrl() => 'Laporan', 'Riwayat Export'];
    }

    /** @return array<string, mixed> */
    private static function filterLaporan(ExportLog $log): array
    {
        $f = (array) $log->filter;

        return array_filter(array_intersect_key($f['filter'] ?? $f, array_flip(['property_id', 'jenis', 'category_id', 'unit_id'])));
    }

    public static function ringkas(ExportLog $log): string
    {
        $f = (array) $log->filter;
        $label = app(LaporanJadi::class)->labelFilter(self::filterLaporan($log));

        return match ($log->jenis) {
            'kustom' => ExportKustom::KELOMPOK[$f['kelompok'] ?? 'tanpa'].', '.count((array) ($f['kolom'] ?? [])).' kolom, '.mb_strtolower($label),
            'zip' => $label.(isset($f['jumlah_file']) ? ', '.$f['jumlah_file'].' file' : ''),
            default => $label,
        };
    }

    public static function urlBuatUlang(ExportLog $log): string
    {
        $f = (array) $log->filter;
        $waktu = ['dari' => $log->dari->toDateString(), 'sampai' => $log->sampai->toDateString()];
        $filter = self::filterLaporan($log);

        return match ($log->jenis) {
            'jadi' => route('laporan.jadi', $waktu + $filter),
            'kustom' => route('laporan.kustom', $waktu + $filter + [
                'kolom' => (array) ($f['kolom'] ?? ExportKustom::KOLOM_BAWAAN), 'kelompok' => $f['kelompok'] ?? 'tanpa',
                'sumber' => (array) ($f['sumber'] ?? array_keys(ExportKustom::SUMBER)),
                'sheet_ringkasan' => (int) ($f['sheet_ringkasan'] ?? true), 'sheet_tunggakan' => (int) ($f['sheet_tunggakan'] ?? false), 'hyperlink' => (int) ($f['hyperlink'] ?? true),
            ]),
            default => ExportKustomPage::getUrl($waktu + $filter + ['zip' => 1]),
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ExportLog::query()->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->sortable()->formatStateUsing(fn ($state) => Format::waktu($state)),
                TextColumn::make('user.nama')->label('Pengguna')->placeholder('Sistem')->weight('semibold'),
                TextColumn::make('jenis')->label('Jenis')->badge()
                    ->formatStateUsing(fn ($state) => ExportLog::JENIS[$state] ?? $state)
                    ->color(fn ($state) => ['jadi' => 'primary', 'kustom' => 'info', 'zip' => 'gray'][$state] ?? 'gray'),
                TextColumn::make('periode')->label('Periode')->state(fn (ExportLog $record) => Format::tanggal($record->dari).' sampai '.Format::tanggal($record->sampai)),
                TextColumn::make('ringkas')->label('Filter ringkas')->state(fn (ExportLog $record) => self::ringkas($record))->wrap(),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(ExportLog::JENIS),
                SelectFilter::make('user_id')->label('Pengguna')->relationship('user', 'nama'),
            ])
            ->recordActions([
                Action::make('buatUlang')->label('Buat ulang')->icon(Heroicon::OutlinedArrowDownTray)->button()->color('gray')
                    ->url(fn (ExportLog $record) => self::urlBuatUlang($record)),
            ])
            ->emptyStateHeading('Belum ada export')
            ->emptyStateDescription('Unduhan Laporan Jadi, Export Kustom, dan ZIP bukti tercatat di sini.');
    }
}
