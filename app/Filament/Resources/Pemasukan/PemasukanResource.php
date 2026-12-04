<?php

namespace App\Filament\Resources\Pemasukan;

use App\Filament\Support\Keuangan;
use App\Filament\Support\Unggah;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Support\Format;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** P13 Pemasukan, P14 Tambah atau ubah pemasukan (FR-37, FR-40, FR-42). */
class PemasukanResource extends Resource
{
    protected static ?string $model = Income::class;

    protected static ?string $slug = 'pemasukan';

    protected static ?string $modelLabel = 'pemasukan';

    protected static ?string $pluralModelLabel = 'pemasukan';

    protected static ?string $breadcrumb = 'Pemasukan';

    protected static ?string $navigationLabel = 'Keuangan';

    protected static string|\UnitEnum|null $navigationGroup = 'Uang';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static ?int $navigationSort = 2;

    /** Satu menu Keuangan untuk Pemasukan, Pengeluaran, dan Kategori (IA P13 sampai P17). */
    public static function getNavigationItems(): array
    {
        return collect(parent::getNavigationItems())->map(fn ($item) => $item->isActiveWhen(fn () => request()->routeIs(
            'filament.pengurus.resources.pemasukan.*', 'filament.pengurus.resources.pengeluaran.*', 'filament.pengurus.resources.kategori.*',
        )))->all();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pemasukan')->columns(2)->schema([
                DatePicker::make('tanggal')->label('Tanggal')->required()->native(false)->displayFormat('j M Y')
                    ->default(now('Asia/Jakarta')->toDateString())->maxDate(now('Asia/Jakarta')->toDateString())->closeOnDateSelection(),
                TextInput::make('jumlah')->label('Jumlah')->required()->numeric()->integer()->minValue(1)->maxValue(1_000_000_000)->prefix('Rp'),
                Select::make('property_id')->label('Properti')->required()->native(false)->live()
                    ->options(fn () => Property::query()->pluck('nama', 'id')->all())
                    ->afterStateUpdated(fn (Set $set) => $set('unit_id', null)),
                Select::make('unit_id')->label('Kamar')->native(false)->searchable()->live()
                    ->options(fn (Get $get) => Keuangan::opsiUnit($get('property_id') ? (int) $get('property_id') : null))
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        $t = $state ? Unit::find($state)?->activeLease?->penanggung_jawab_id : null;
                        if ($t) {
                            $set('tenant_id', $t);
                        }
                    }),
                Select::make('tenant_id')->label('Penghuni')->native(false)->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Tenant::query()->cari($search)->limit(20)->pluck('nama', 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => Tenant::find($value)?->nama)->exists(Tenant::class, 'id'),
                Keuangan::pilihKategori('pemasukan'),
                ToggleButtons::make('metode')->label('Metode')->required()->inline()->options(Payment::METODE)->default('tunai')->columnSpanFull(),
                Textarea::make('keterangan')->label('Keterangan')->rows(2)->maxLength(500)->columnSpanFull(),
                Unggah::field('bukti_baru', 'Bukti', banyak: true)->columnSpanFull()
                    ->helperText('Ambil foto atau pilih file. JPG, PNG, WEBP, atau PDF, maksimal 4 MB. Bukti yang sudah ada tidak terhapus.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit.property', 'property', 'tenant', 'category', 'payment.bill.lease', 'payment.attachments'])->withCount('attachments'))
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->sortable()->formatStateUsing(fn ($state) => Format::tanggal($state))
                    ->description(fn (Income $record) => $record->kode),
                TextColumn::make('kamar')->label('Kamar')
                    ->state(fn (Income $record) => $record->unit?->namaLengkap() ?? $record->property?->nama)->placeholder('-')
                    ->description(fn (Income $record) => $record->unit ? $record->property?->nama : null),
                TextColumn::make('tenant.nama')->label('Penghuni')->placeholder('-')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($w) => $w->where('kode', 'ilike', "%{$search}%")
                        ->orWhere('keterangan', 'ilike', "%{$search}%")->orWhereHas('tenant', fn ($t) => $t->where('nama', 'ilike', "%{$search}%")))),
                TextColumn::make('category.nama')->label('Kategori'),
                TextColumn::make('periode')->label('Periode')->state(fn (Income $record) => $record->payment?->bill?->labelPeriode())->placeholder('-'),
                TextColumn::make('metode')->label('Metode')->formatStateUsing(fn ($state) => Payment::METODE[$state] ?? $state),
                Keuangan::kolomJumlah(),
                Keuangan::kolomBukti(fn (Income $record) => $record->attachments_count > 0 || ($record->payment?->attachments->isNotEmpty() ?? false)),
                TextColumn::make('sumber')->label('Sumber')->badge()->color(fn ($state) => $state === 'manual' ? 'gray' : 'primary')
                    ->formatStateUsing(fn ($state, Income $record) => ($record->trashed() ? 'Diarsipkan, ' : '').(Income::SUMBER[$state] ?? $state)),
            ])
            ->filters(Keuangan::filterUmum('pemasukan', denganUmum: false))
            ->filtersFormColumns(2)
            ->recordActions([
                ActionGroup::make([
                    Keuangan::aksiLihat(
                        fn (Income $r) => [
                            'Tanggal' => Format::tanggal($r->tanggal), 'Jumlah' => Format::rupiah($r->jumlah),
                            'Properti' => $r->property?->nama, 'Kamar' => $r->unit?->namaLengkap(), 'Penghuni' => $r->tenant?->nama,
                            'Kategori' => $r->category?->nama, 'Metode' => Payment::METODE[$r->metode] ?? $r->metode,
                            'Sumber' => (Income::SUMBER[$r->sumber] ?? $r->sumber).($r->payment ? ' '.$r->payment->kode.', '.$r->payment->bill?->labelPeriode() : ''),
                            'Keterangan' => $r->keterangan,
                        ],
                        fn (Income $r) => Keuangan::gabungBukti($r->attachments()->get(), $r->payment?->attachments ?? collect()),
                    ),
                    EditAction::make()->label('Ubah')->visible(fn (Income $record) => $record->bisaDiubah() && ! $record->trashed()),
                    Keuangan::aksiArsip(fn (Income $record) => $record->bisaDiubah()),
                    Keuangan::aksiPulihkan(),
                ]),
            ])
            ->emptyStateHeading('Belum ada pemasukan pada periode ini');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\DaftarPemasukan::route('/'),
            'create' => Pages\BuatPemasukan::route('/buat'),
            'edit' => Pages\UbahPemasukan::route('/{record}/ubah'),
        ];
    }
}
