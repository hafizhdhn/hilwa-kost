<?php

namespace App\Filament\Resources\Pengeluaran\Pages;

use App\Filament\Resources\Pengeluaran\PengeluaranResource;
use App\Filament\Support\Unggah;
use App\Services\KodeGenerator;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Icons\Heroicon;

class BuatPengeluaran extends CreateRecord
{
    protected static string $resource = PengeluaranResource::class;

    protected static ?string $title = 'Tambah pengeluaran';

    protected static bool $canCreateAnother = false;

    private array $bukti = [];

    public function getSubheading(): ?string
    {
        return 'Input cepat: foto struk, isi jumlah, pilih kategori, simpan.';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('4. Simpan pengeluaran')->icon(Heroicon::OutlinedCheck);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->bukti = Unggah::proses($data['bukti_baru'] ?? null, 'bukti');
        unset($data['bukti_baru']);
        $data = PengeluaranResource::rapikanData($data, $this->data['properti'] ?? null);

        return $data + [
            'kode' => KodeGenerator::buat('PL', CarbonImmutable::parse($data['tanggal'])),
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
