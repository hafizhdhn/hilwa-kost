<?php

namespace App\Filament\Resources\Pemasukan\Pages;

use App\Filament\Resources\Pemasukan\PemasukanResource;
use App\Filament\Support\TabKeuangan;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class DaftarPemasukan extends ListRecords
{
    use TabKeuangan;

    protected static string $resource = PemasukanResource::class;

    protected static ?string $title = 'Pemasukan';

    public function getSubheading(): ?string
    {
        return 'Pemasukan dari pembayaran tagihan tercatat otomatis. Koreksi lewat Batalkan pembayaran di halaman Tagihan.';
    }

    protected function menuKeuangan(): string
    {
        return 'pemasukan';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Pemasukan')->icon(Heroicon::OutlinedPlus)];
    }
}
