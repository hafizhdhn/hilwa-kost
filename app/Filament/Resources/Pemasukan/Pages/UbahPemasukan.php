<?php

namespace App\Filament\Resources\Pemasukan\Pages;

use App\Filament\Resources\Pemasukan\PemasukanResource;
use App\Filament\Support\Unggah;
use Filament\Resources\Pages\EditRecord;

class UbahPemasukan extends EditRecord
{
    protected static string $resource = PemasukanResource::class;

    protected static ?string $title = 'Ubah pemasukan';

    private array $bukti = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);
        // FR-37: pemasukan dari pembayaran atau deposit tidak bisa diubah langsung.
        abort_unless($this->record->bisaDiubah() && ! $this->record->trashed(), 403, 'Pemasukan ini tidak bisa diubah langsung.');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->bukti = Unggah::proses($data['bukti_baru'] ?? null, 'bukti');
        unset($data['bukti_baru']);

        return $data;
    }

    protected function afterSave(): void
    {
        Unggah::lampirkan($this->record, $this->bukti);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
