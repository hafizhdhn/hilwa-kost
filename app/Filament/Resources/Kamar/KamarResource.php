<?php

namespace App\Filament\Resources\Kamar;

use App\Filament\Support\AksiSewa;
use App\Filament\Support\Lencana;
use App\Filament\Support\Unggah;
use App\Http\Controllers\BerkasController;
use App\Models\Bill;
use App\Models\Facility;
use App\Models\Property;
use App\Models\Unit;
use App\Models\UnitType;
use App\Services\Audit;
use App\Services\HargaService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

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

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->namaLengkap().' ('.$record->property->nama.')';
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('property');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'xl' => 3])->components([
            Group::make([
                Section::make('Data kamar')->columns(['default' => 1, 'sm' => 6])->schema([
                    Select::make('property_id')->label('Properti')->relationship('property', 'nama')->required()->native(false)->columnSpan(['sm' => 3])
                        ->default(fn () => Property::query()->orderBy('id')->value('id'))
                        ->live()->afterStateUpdated(function ($state, Set $set) {
                            $set('unit_type_id', self::tipeBawaan($state)?->id);
                            $set('status_ac', 'tanpa');
                            $set('harga', self::hargaTipe(self::tipeBawaan($state)?->id));
                        })
                        ->disabledOn('edit'),
                    TextInput::make('nomor')->label('Nomor/nama kamar')->required()->maxLength(10)->columnSpan(['sm' => 3])
                        ->helperText('Harus unik di properti ini.')
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, $get) => $rule->where('property_id', $get('property_id')))
                        ->validationMessages(['unique' => 'Nomor ini sudah dipakai di properti yang sama.']),
                    Select::make('unit_type_id')->label('Tipe kamar')->required()->native(false)->columnSpanFull()->selectablePlaceholder(false)
                        ->options(fn (Get $get, ?Unit $record) => self::opsiTipe($get('property_id'), $record))
                        ->default(fn () => self::tipeBawaan(Property::query()->orderBy('id')->value('id'))?->id)
                        ->disabled(fn (?Unit $record) => $record?->status_ac === 'bawaan')
                        ->live()->afterStateUpdated(function ($state, Set $set) {
                            $tipe = UnitType::query()->find($state);
                            $set('harga', self::hargaTipe($state));
                            $set('status_ac', $tipe?->kunci_sistem === UnitType::AC_BAWAAN ? 'bawaan' : 'tanpa');
                            if ($tipe) {
                                $set('kapasitas', $tipe->kapasitas);
                            }
                        })
                        ->helperText(fn (?Unit $record) => $record?->status_ac === 'bawaan' ? 'Mengikuti Status AC. Ubah lewat kartu AC kamar di halaman kamar.' : 'Mengisi harga otomatis dari Master Data.'),
                    Select::make('status_ac')->label('Status AC')->required()->native(false)->columnSpanFull()->selectablePlaceholder(false)
                        ->options(Unit::STATUS_AC)->default('tanpa')->live()
                        ->visible(fn (Get $get, string $operation) => $operation === 'create' && self::jenis($get('property_id')) === Property::KOST)
                        ->afterStateUpdated(function ($state, Get $get, Set $set) {
                            $bawaan = UnitType::sistem(UnitType::AC_BAWAAN)->id;
                            $tipe = $state === 'bawaan' ? $bawaan : ((int) $get('unit_type_id') === $bawaan ? UnitType::sistem(UnitType::NON_AC)->id : (int) $get('unit_type_id'));
                            if ($tipe !== (int) $get('unit_type_id')) {
                                $set('unit_type_id', $tipe);
                                $set('harga', self::hargaTipe($tipe));
                            }
                        })
                        ->helperText('Tanpa AC, AC bawaan kost, AC sewaan, atau AC milik penghuni.'),
                    TextInput::make('lantai')->label('Lantai')->numeric()->minValue(0)->maxValue(20)->columnSpan(['sm' => 2]),
                    TextInput::make('kapasitas')->label('Kapasitas (orang)')->required()->numeric()->minValue(1)->maxValue(20)->default(1)->helperText('Minimal 1')->columnSpan(['sm' => 2]),
                    TextInput::make('harga')->label(fn (Get $get) => self::jenis($get('property_id')) === Property::KONTRAKAN ? 'Harga per tahun' : 'Harga per bulan')
                        ->required()->numeric()->minValue(1)->maxValue(HargaService::MAKS_HARGA)->prefix('Rp')->columnSpan(['sm' => 2])
                        ->default(fn () => self::hargaTipe(self::tipeBawaan(Property::query()->orderBy('id')->value('id'))?->id))
                        ->helperText(fn (Get $get) => ($h = self::hargaTipe($get('unit_type_id'))) ? 'Harga tipe ini '.Format::rupiah($h).'. Bisa diubah khusus kamar ini.' : 'Dari tipe kamar, bisa diubah.'),
                    AksiSewa::kolomToken($schema->getRecord()?->id)->columnSpanFull(),
                    ToggleButtons::make('fasilitas')->label('Fasilitas')->multiple()->inline()->columnSpanFull()
                        ->options(fn (?Unit $record) => Facility::query()->where(fn ($q) => $q->where('aktif', true)->when($record, fn ($w) => $w->orWhereHas('units', fn ($u) => $u->whereKey($record->id))))->orderBy('id')->pluck('nama', 'id')->all())
                        ->helperText('Pilihan diatur di Master Data.'),
                ]),
                Section::make('Foto kamar')->description('JPG, PNG, atau WEBP, maksimal 4 MB. Pakai foto asli kamar.')->schema([
                    Unggah::field('foto_baru', 'Foto', hanyaGambar: true)->image()->hiddenLabel(),
                ]),
            ])->columnSpan(['xl' => 2]),
            Group::make([
                Section::make('Status')->schema([
                    Radio::make('perbaikan')->hiddenLabel()->options(['0' => 'Siap dihuni', '1' => 'Sedang perbaikan'])->default('0')->required()
                        ->formatStateUsing(fn ($state) => $state ? '1' : '0')->dehydrateStateUsing(fn ($state) => $state === '1' || $state === true || $state === 1)
                        ->helperText('Kamar perbaikan tidak bisa dipilih untuk penghuni baru.'),
                    Toggle::make('aktif')->label('Aktif')->default(true)->visibleOn('edit')
                        ->helperText('Kamar yang sudah pernah dipakai hanya bisa dinonaktifkan, tidak dihapus.'),
                ]),
                Callout::make(fn (Get $get) => 'Jenis properti: '.(Property::JENIS[self::jenis($get('property_id'))] ?? '-'))->info()
                    ->description(fn (Get $get) => self::jenis($get('property_id')) === Property::KONTRAKAN ? 'Harga ditampilkan per tahun dan jatuh tempo tahunan.' : 'Harga ditampilkan per bulan dan jatuh tempo bulanan.'),
            ]),
        ]);
    }

    private static function jenis(mixed $propertiId): ?string
    {
        return $propertiId ? Property::query()->whereKey($propertiId)->value('jenis') : null;
    }

    private static function tipeBawaan(mixed $propertiId): ?UnitType
    {
        return match (self::jenis($propertiId)) {
            Property::KOST => UnitType::sistem(UnitType::NON_AC),
            Property::KONTRAKAN => UnitType::sistem(UnitType::KONTRAKAN),
            default => null,
        };
    }

    private static function hargaTipe(mixed $tipeId): ?int
    {
        return $tipeId ? UnitType::query()->find($tipeId)?->hargaPada(CarbonImmutable::today('Asia/Jakarta')) : null;
    }

    /** Pindah ke atau dari AC bawaan hanya lewat Status AC, supaya tipe dan status selalu cocok (BR-48). */
    private static function opsiTipe(mixed $propertiId, ?Unit $unit): array
    {
        return UnitType::query()->where('jenis_properti', self::jenis($propertiId))
            ->where(fn ($q) => $q->where('aktif', true)->when($unit, fn ($w) => $w->orWhere('id', $unit->unit_type_id)))
            ->when($unit && $unit->status_ac !== 'bawaan', fn ($q) => $q->where(fn ($w) => $w->whereNull('kunci_sistem')->orWhere('kunci_sistem', '!=', UnitType::AC_BAWAAN)))
            ->orderBy('id')->pluck('nama', 'id')->all();
    }

    /** Menyiapkan data formulir untuk disimpan. Dipakai saat menambah dan mengubah. */
    public static function siapkan(array $data, ?Unit $unit = null): array
    {
        $properti = Property::query()->findOrFail($unit?->property_id ?? $data['property_id']);
        $tipe = UnitType::query()->findOrFail($unit?->status_ac === 'bawaan' ? $unit->unit_type_id : $data['unit_type_id']);
        if ($tipe->jenis_properti !== $properti->jenis) {
            throw ValidationException::withMessages(['data.unit_type_id' => 'Tipe kamar tidak cocok dengan properti ini.']);
        }
        if ($unit) {
            unset($data['status_ac'], $data['property_id']);
            if ($unit->status_ac !== 'bawaan' && $tipe->kunci_sistem === UnitType::AC_BAWAAN) {
                throw ValidationException::withMessages(['data.unit_type_id' => 'Ubah ke AC bawaan lewat kartu AC kamar di halaman kamar.']);
            }
        } else {
            $status = $properti->jenis === Property::KOST ? ($data['status_ac'] ?? 'tanpa') : 'tanpa';
            $data['status_ac'] = $tipe->kunci_sistem === UnitType::AC_BAWAAN ? 'bawaan' : ($status === 'bawaan' ? 'tanpa' : $status);
        }
        $data['unit_type_id'] = $tipe->id;
        $data['harga_khusus'] = app(HargaService::class)->normalkanHargaKamar($tipe, $data['harga'] ?? null);
        unset($data['harga'], $data['fasilitas'], $data['foto_baru']);

        return $data;
    }

    public static function simpanFasilitas(Unit $unit, array $pilihan): void
    {
        $lama = $unit->facilities()->pluck('nama')->implode(', ');
        if (array_filter($unit->facilities()->sync(Facility::query()->whereKey($pilihan)->pluck('id')->all()))) {
            Audit::catat('kamar', 'Fasilitas kamar diubah', $unit, ['kamar' => $unit->nomor, 'dari' => $lama ?: '-', 'ke' => $unit->facilities()->pluck('nama')->implode(', ') ?: '-'], auth()->user());
        }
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
        $kolomHarga = TextColumn::make('harga')->label('Harga')->state(fn (Unit $record) => $record->labelHarga());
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['property', 'type.riwayatHarga', 'activeOccupancies.tenant', 'activeLease.bills' => fn ($b) => $b->whereIn('status', Bill::BELUM_LUNAS)->orderBy('jatuh_tempo')]))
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
