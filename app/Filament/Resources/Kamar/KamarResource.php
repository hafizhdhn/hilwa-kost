<?php

namespace App\Filament\Resources\Kamar;

use App\Filament\Support\Lencana;
use App\Filament\Support\Unggah;
use App\Http\Controllers\BerkasController;
use App\Models\Bill;
use App\Models\Property;
use App\Models\Unit;
use App\Support\Format;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

/** P02 sampai P04 (FR-06 sampai FR-08, FR-35, FR-55). */
class KamarResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static ?string $slug = 'kamar';

    protected static ?string $modelLabel = 'kamar';

    protected static ?string $pluralModelLabel = 'kamar dan unit';

    protected static ?string $navigationLabel = 'Kamar & Unit';

    protected static string|\UnitEnum|null $navigationGroup = 'Hunian';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'nomor';

    public static function getGlobalSearchResultTitle(\Illuminate\Database\Eloquent\Model $record): string
    {
        return $record->namaLengkap().' ('.$record->property->nama.')';
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('property');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Data kamar')->columns(2)->schema([
                Select::make('property_id')->label('Properti')->relationship('property', 'nama')->required()->native(false)
                    ->default(fn () => Property::query()->orderBy('id')->value('id'))
                    ->disabledOn('edit'),
                TextInput::make('nomor')->label('Nomor')->required()->maxLength(10)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, $get) => $rule->where('property_id', $get('property_id')))
                    ->validationMessages(['unique' => 'Nomor ini sudah dipakai di properti yang sama.']),
                TextInput::make('lantai')->label('Lantai')->numeric()->minValue(0)->maxValue(20),
                TextInput::make('kapasitas')->label('Kapasitas (orang)')->required()->numeric()->minValue(1)->maxValue(20)->default(1),
                TextInput::make('harga_default')->label('Harga')->required()->numeric()->minValue(1)->prefix('Rp')
                    ->helperText('Per bulan untuk kost, per tahun untuk kontrakan.'),
                Toggle::make('perbaikan')->label('Sedang perbaikan')->helperText('Kamar perbaikan tidak bisa dipilih untuk penghuni baru.')->inline(false),
                Textarea::make('fasilitas')->label('Fasilitas')->rows(3)->columnSpanFull()->placeholder('Contoh: kasur, lemari, kamar mandi dalam, AC'),
                Unggah::field('foto_baru', 'Foto kamar', hanyaGambar: true)->image()->columnSpanFull()
                    ->helperText('Pakai foto asli kamar. JPG, PNG, atau WEBP, maksimal 4 MB.'),
                Toggle::make('aktif')->label('Aktif')->default(true)->visibleOn('edit')
                    ->helperText('Kamar yang sudah pernah dipakai hanya bisa dinonaktifkan, tidak dihapus.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $denah = ($table->getLivewire()->tampilan ?? 'denah') === 'denah';

        $kolomStatus = TextColumn::make('status')->label('Status')->badge()
            ->state(fn (Unit $record) => $record->status())
            ->formatStateUsing(fn ($state) => Lencana::LABEL_KAMAR[$state])
            ->color(fn ($state) => Lencana::WARNA_KAMAR[$state]);
        $kolomPenghuni = TextColumn::make('penghuni')->label('Penghuni')
            ->state(function (Unit $record) {
                $nama = $record->activeOccupancies->pluck('tenant.nama');

                return $nama->isEmpty() ? null : $nama->take(2)->implode(', ').($nama->count() > 2 ? ' +'.($nama->count() - 2) : '');
            })->placeholder('Belum ada penghuni');
        $kolomOrang = TextColumn::make('orang')->label('Orang')->state(fn (Unit $record) => $record->activeOccupancies->count().'/'.$record->kapasitas.' orang')
            ->color(fn (Unit $record) => $record->activeOccupancies->count() > $record->kapasitas ? 'danger' : null);
        $kolomHarga = TextColumn::make('harga_default')->label('Harga')->state(fn (Unit $record) => $record->labelHarga());
        $kolomJatuhTempo = TextColumn::make('jatuh_tempo')->label('Jatuh tempo')
            ->state(fn (Unit $record) => ($b = self::tagihanBerjalan($record)) ? 'Jatuh tempo '.Format::tanggal($b->jatuh_tempo) : null)
            ->placeholder('-');
        $kolomBayar = TextColumn::make('bayar')->label('Status bayar')->badge()
            ->state(function (Unit $record) {
                if (! $record->activeLease) {
                    return null;
                }
                $b = self::tagihanBerjalan($record);

                return $b ? $b->statusTampil() : 'lunas';
            })
            ->formatStateUsing(fn ($state) => $state === 'lunas' ? 'Sudah bayar' : Lencana::labelTagihan($state))
            ->color(fn ($state) => Lencana::WARNA_TAGIHAN[$state] ?? 'gray');

        $table = $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['property', 'activeOccupancies.tenant', 'activeLease.bills' => fn ($b) => $b->whereIn('status', Bill::BELUM_LUNAS)->orderBy('jatuh_tempo')]))
            ->defaultSort(fn (Builder $query) => $query->orderBy('lantai')->orderBy('nomor'))
            ->filters([
                SelectFilter::make('status')->label('Status')->options(Lencana::LABEL_KAMAR)
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'perbaikan' => $query->where('perbaikan', true),
                        'terisi' => $query->where('perbaikan', false)->whereHas('activeOccupancies'),
                        'kosong' => $query->where('perbaikan', false)->whereDoesntHave('activeOccupancies'),
                        default => $query,
                    }),
                SelectFilter::make('property_id')->label('Properti')->relationship('property', 'nama'),
                SelectFilter::make('lantai')->label('Lantai')->options(fn () => Unit::query()->whereNotNull('lantai')->distinct()->orderBy('lantai')->pluck('lantai', 'lantai')->map(fn ($l) => 'Lantai '.$l)->all()),
                SelectFilter::make('aktif')->label('Keaktifan')->options(['1' => 'Aktif', '0' => 'Nonaktif'])->default('1'),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Lihat'),
                    EditAction::make()->label('Ubah'),
                    Action::make('tambahPenghuni')->label('Tambah penghuni')->icon(Heroicon::OutlinedUserPlus)
                        ->url(fn (Unit $record) => '/pengurus/penghuni/buat?kamar='.$record->id)->visible(fn (Unit $record) => ! $record->perbaikan && $record->aktif),
                    self::aksiPerbaikan(),
                ]),
            ])
            ->recordUrl(fn (Unit $record) => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada kamar')
            ->emptyStateDescription('Tambahkan kamar pertama.')
            ->paginated([30, 60, 'all'])->defaultPaginationPageOption(30);

        if ($denah) {
            return $table
                ->contentGrid(['md' => 2, 'xl' => 3, '2xl' => 4])
                ->columns([
                    Stack::make([
                        Split::make([
                            TextColumn::make('nomor')->state(fn (Unit $record) => $record->namaLengkap())->weight('bold')->size('lg')->searchable(),
                            $kolomStatus->grow(false),
                        ]),
                        $kolomPenghuni->color('gray'),
                        Split::make([$kolomOrang->color('gray'), $kolomHarga->alignEnd()]),
                        Split::make([$kolomJatuhTempo->color('gray')->size('sm'), $kolomBayar->grow(false)]),
                    ])->space(3),
                ]);
        }

        return $table->columns([
            TextColumn::make('nomor')->label('Kamar')->state(fn (Unit $record) => $record->namaLengkap())->weight('semibold')->searchable()->sortable(),
            TextColumn::make('property.nama')->label('Properti')->toggleable(),
            TextColumn::make('lantai')->label('Lantai')->sortable()->placeholder('-'),
            $kolomStatus,
            $kolomPenghuni,
            $kolomOrang,
            $kolomHarga,
            $kolomJatuhTempo,
            $kolomBayar,
        ]);
    }

    public static function tagihanBerjalan(Unit $record): ?Bill
    {
        return $record->activeLease?->bills->first();
    }

    public static function aksiPerbaikan(): Action
    {
        return Action::make('perbaikan')
            ->label(fn (Unit $record) => $record->perbaikan ? 'Selesai perbaikan' : 'Tandai perbaikan')
            ->icon(Heroicon::OutlinedWrenchScrewdriver)
            ->requiresConfirmation()
            ->modalDescription(fn (Unit $record) => $record->perbaikan ? 'Kamar kembali bisa dipilih untuk penghuni baru.' : 'Kamar tidak bisa dipilih untuk penghuni baru sampai perbaikan selesai.')
            ->authorize('update')
            ->action(function (Unit $record) {
                $record->update(['perbaikan' => ! $record->perbaikan]);
                Notification::make()->title($record->perbaikan ? 'Kamar ditandai perbaikan' : 'Perbaikan selesai')->success()->send();
            });
    }

    public static function urlFoto(?string $path): ?string
    {
        return $path ? BerkasController::tautanFotoKamar($path) : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\DaftarKamar::route('/'),
            'create' => Pages\BuatKamar::route('/buat'),
            'view' => Pages\LihatKamar::route('/{record}'),
            'edit' => Pages\UbahKamar::route('/{record}/ubah'),
        ];
    }
}
