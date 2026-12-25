<?php

namespace App\Filament\Resources\Kamar\Pages;

use App\Filament\Resources\Kamar\KamarResource;
use App\Models\Property;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/** P02 Denah dan daftar kamar. */
class DaftarKamar extends ListRecords
{
    protected static string $resource = KamarResource::class;

    protected static ?string $title = 'Kamar dan unit';

    #[Url]
    public string $tampilan = 'denah';

    public function getTabs(): array
    {
        return collect(Property::JENIS)->mapWithKeys(fn ($label, $jenis) => [
            $jenis => Tab::make($label)
                ->badge(fn () => Unit::query()->aktif()->whereHas('property', fn ($q) => $q->where('jenis', $jenis))->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('property', fn ($p) => $p->where('jenis', $jenis))),
        ])->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('denah')->label('Denah')->icon(Heroicon::OutlinedSquares2x2)->color($this->tampilan === 'denah' ? 'primary' : 'gray')->outlined($this->tampilan !== 'denah')
                ->action(fn () => $this->tampilan = 'denah'),
            Action::make('tabel')->label('Tabel')->icon(Heroicon::OutlinedTableCells)->color($this->tampilan === 'tabel' ? 'primary' : 'gray')->outlined($this->tampilan !== 'tabel')
                ->action(fn () => $this->tampilan = 'tabel'),
            CreateAction::make()->label('Tambah kamar'),
        ];
    }

    public function updatedTampilan(): void
    {
        $this->resetTable();
    }
}
