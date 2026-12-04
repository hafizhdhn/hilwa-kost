<?php

namespace App\Filament\Resources\Kamar\Pages;

use App\Filament\Resources\Kamar\KamarResource;
use App\Filament\Support\Unggah;
use App\Services\FileVault;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class UbahKamar extends EditRecord
{
    protected static string $resource = KamarResource::class;

    protected static ?string $title = 'Ubah kamar';

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($baru = Unggah::simpanSatu($data['foto_baru'] ?? null, 'kamar')) {
            if ($this->record->foto_path) {
                app(FileVault::class)->hapus($this->record->foto_path);
            }
            $data['foto_path'] = $baru;
        }
        unset($data['foto_baru']);
        if (($data['aktif'] ?? true) === false && $this->record->activeOccupancies()->exists()) {
            $data['aktif'] = true;
            \Filament\Notifications\Notification::make()->title('Kamar masih berpenghuni, tidak bisa dinonaktifkan.')->warning()->send();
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
