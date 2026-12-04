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
        $data['foto_path'] = Unggah::simpanSatu($data['foto_baru'] ?? null, 'kamar');
        unset($data['foto_baru']);
        $data['aktif'] = true;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
