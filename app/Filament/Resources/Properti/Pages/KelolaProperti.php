<?php

namespace App\Filament\Resources\Properti\Pages;

use App\Filament\Resources\Properti\PropertiResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class KelolaProperti extends ManageRecords
{
    protected static string $resource = PropertiResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah properti')];
    }
}
