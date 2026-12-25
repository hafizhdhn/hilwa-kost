<?php

namespace App\Filament\Resources\Kamar\Pages;

use App\Filament\Resources\Kamar\KamarResource;
use App\Filament\Support\Unggah;
use App\Services\FileVault;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class UbahKamar extends EditRecord
{
    protected static string $resource = KamarResource::class;

    protected static ?string $title = 'Ubah kamar';

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['harga'] = $this->record->hargaPada();
        $data['fasilitas'] = $this->record->facilities()->pluck('facilities.id')->map(fn ($id) => (string) $id)->all();

        return $data;
    }

    protected function afterSave(): void
    {
        KamarResource::simpanFasilitas($this->record, (array) ($this->data['fasilitas'] ?? []));
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $foto = $data['foto_baru'] ?? null;
        $data = KamarResource::siapkan($data, $this->record);
        if ($baru = Unggah::simpanSatu($foto, 'kamar')) {
            if ($this->record->foto_path) {
                app(FileVault::class)->hapus($this->record->foto_path);
            }
            $data['foto_path'] = $baru;
        }
        if (($data['aktif'] ?? true) === false && $this->record->activeOccupancies()->exists()) {
            $data['aktif'] = true;
            Notification::make()->title('Kamar masih berpenghuni, tidak bisa dinonaktifkan.')->warning()->send();
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Hapus kamar')
                ->visible(fn () => ! $this->record->sudahDipakai())
                ->modalDescription('Kamar yang belum pernah dipakai bisa dihapus. Kamar yang sudah pernah dipakai cukup dinonaktifkan.'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
