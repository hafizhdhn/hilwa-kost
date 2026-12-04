<?php

namespace App\Filament\Resources\Penghuni\Pages;

use App\Filament\Resources\Penghuni\PenghuniResource;
use App\Models\Property;
use App\Models\Tenant;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/** P05 Penghuni aktif: ringkasan jumlah per properti lewat tab. */
class DaftarPenghuni extends ListRecords
{
    protected static string $resource = PenghuniResource::class;

    protected static ?string $title = 'Penghuni aktif';

    public function getTabs(): array
    {
        $tabs = ['semua' => Tab::make('Semua')->badge(fn () => Tenant::query()->aktif()->count())];
        foreach (Property::query()->orderBy('id')->get() as $p) {
            $tabs['p'.$p->id] = Tab::make($p->nama)
                ->badge(fn () => Tenant::query()->whereHas('activeOccupancy.unit', fn ($u) => $u->where('property_id', $p->id))->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('activeOccupancy.unit', fn ($u) => $u->where('property_id', $p->id)));
        }

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah penghuni')];
    }
}
