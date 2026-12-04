<?php

namespace App\Filament\Resources\Pemasukan\Pages;

use App\Filament\Resources\Pemasukan\PemasukanResource;
use App\Filament\Support\Unggah;
use App\Services\KodeGenerator;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;

class BuatPemasukan extends CreateRecord
{
    protected static string $resource = PemasukanResource::class;

    protected static ?string $title = 'Tambah pemasukan';

    protected static bool $canCreateAnother = false;

    private array $bukti = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->bukti = Unggah::proses($data['bukti_baru'] ?? null, 'bukti');
        unset($data['bukti_baru']);

        return $data + [
            'kode' => KodeGenerator::buat('PM', CarbonImmutable::parse($data['tanggal'])),
            'sumber' => 'manual',
            'dicatat_oleh' => auth()->id(),
        ];
    }

    protected function afterCreate(): void
    {
        Unggah::lampirkan($this->record, $this->bukti);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
