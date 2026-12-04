<?php

namespace App\Filament\Resources\Properti;

use App\Models\Property;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** P04 bagian properti (FR-06). */
class PropertiResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static ?string $slug = 'properti';

    protected static ?string $modelLabel = 'properti';

    protected static ?string $pluralModelLabel = 'properti';

    protected static ?string $navigationLabel = 'Properti';

    protected static string|\UnitEnum|null $navigationGroup = 'Hunian';

    protected static ?string $navigationParentItem = 'Kamar & Unit';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nama')->label('Nama properti')->required()->maxLength(100),
            Radio::make('jenis')->label('Jenis')->options(Property::JENIS)->required()->inline()
                ->descriptions(['kost' => 'Sewa bulanan per kamar', 'kontrakan' => 'Sewa tahunan per unit'])
                ->disabled(fn (?Property $record) => $record?->jenisTerkunci())
                ->helperText(fn (?Property $record) => $record?->jenisTerkunci() ? 'Jenis terkunci karena sudah ada sewa.' : null),
            Textarea::make('alamat')->label('Alamat')->rows(2)->maxLength(500),
            Textarea::make('catatan')->label('Catatan')->rows(2)->maxLength(1000),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nama')->label('Nama')->weight('semibold')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->badge()->formatStateUsing(fn ($state) => Property::JENIS[$state] ?? $state)
                    ->color(fn ($state) => $state === 'kost' ? 'primary' : 'info'),
                TextColumn::make('units_count')->label('Jumlah kamar')->counts('units')->numeric(),
                TextColumn::make('alamat')->label('Alamat')->limit(60)->placeholder('-'),
            ])
            ->recordActions([EditAction::make()->label('Ubah')])
            ->emptyStateHeading('Belum ada properti');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\KelolaProperti::route('/')];
    }
}
