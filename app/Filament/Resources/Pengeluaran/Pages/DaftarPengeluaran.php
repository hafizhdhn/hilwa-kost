<?php

namespace App\Filament\Resources\Pengeluaran\Pages;

use App\Filament\Resources\Pengeluaran\PengeluaranResource;
use App\Filament\Support\TabKeuangan;
use App\Models\Expense;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;

class DaftarPengeluaran extends ListRecords
{
    use TabKeuangan;

    protected static string $resource = PengeluaranResource::class;

    protected static ?string $title = 'Pengeluaran';

    public function getSubheading(): ?string
    {
        return 'Semua uang keluar untuk operasional kost dan kontrakan.';
    }

    protected function menuKeuangan(): string
    {
        return 'pengeluaran';
    }

    protected function komponenAtasTabel(): array
    {
        return [
            View::make('filament.komponen.banner-bukti')->viewData(fn () => [
                'jumlah' => Expense::query()->where('tanggal', '>=', now('Asia/Jakarta')->startOfMonth()->toDateString())->whereDoesntHave('attachments')->count(),
            ]),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Pengeluaran')->icon(Heroicon::OutlinedPlus)];
    }
}
