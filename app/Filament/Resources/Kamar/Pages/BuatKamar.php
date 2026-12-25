<?php

namespace App\Filament\Resources\Kamar\Pages;

use App\Filament\Resources\Kamar\KamarResource;
use App\Filament\Support\Unggah;
use Filament\Resources\Pages\CreateRecord;

class BuatKamar extends CreateRecord
{
    protected static string $resource = KamarResource::class;

    protected static ?string $title = 'Tambah kamar';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $foto = $data['foto_baru'] ?? null;
        $data = KamarResource::siapkan($data);
        $data['foto_path'] = Unggah::simpanSatu($foto, 'kamar');
        $data['aktif'] = true;

        return $data;
    }

    protected function afterCreate(): void
    {
        KamarResource::simpanFasilitas($this->record, (array) ($this->data['fasilitas'] ?? []));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
