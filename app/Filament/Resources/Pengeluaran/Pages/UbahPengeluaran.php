<?php

namespace App\Filament\Resources\Pengeluaran\Pages;

use App\Filament\Resources\Pengeluaran\PengeluaranResource;
use App\Filament\Support\Unggah;
use Filament\Resources\Pages\EditRecord;

class UbahPengeluaran extends EditRecord
{
    protected static string $resource = PengeluaranResource::class;

    protected static ?string $title = 'Ubah pengeluaran';

    private array $bukti = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);
        abort_if($this->record->trashed(), 403, 'Pengeluaran yang diarsipkan perlu dipulihkan dulu.');
        abort_unless($this->record->bisaDiubah(), 403, 'Pengembalian deposit tercatat otomatis dan tidak bisa diubah langsung.');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->bukti = Unggah::proses($data['bukti_baru'] ?? null, 'bukti');
        unset($data['bukti_baru']);

        return PengeluaranResource::rapikanData($data, $this->data['properti'] ?? null);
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
