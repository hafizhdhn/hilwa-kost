<?php

namespace App\Filament\Resources\Pengeluaran;

use App\Filament\Support\Keuangan;
use App\Filament\Support\Unggah;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Support\Format;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** P15 Pengeluaran, P16 Tambah pengeluaran input cepat 4 langkah (FR-38, FR-40, FR-42). */
class PengeluaranResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static ?string $slug = 'pengeluaran';

    protected static ?string $modelLabel = 'pengeluaran';

    protected static ?string $pluralModelLabel = 'pengeluaran';

    protected static ?string $breadcrumb = 'Pengeluaran';

    protected static bool $shouldRegisterNavigation = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    /** Nilai pilihan properti untuk pengeluaran bersama (tidak per properti). */
    public const UMUM = 'umum';

    public static function form(Schema $schema): Schema
    {
        $hp = str_contains((string) request()->userAgent(), 'Mobi');

        return $schema->columns(['default' => 1, 'lg' => 3])->components([
            Group::make()->columnSpan(['lg' => 2])->schema([
                Section::make('Input cepat')->columns(['default' => 1, 'md' => 2])->schema([
                    Unggah::field('bukti_baru', '1. Foto struk', banyak: true)
                        ->helperText('Ambil foto atau pilih file. JPG, PNG, WEBP, atau PDF, maksimal 4 MB.'),
                    Group::make()->schema([
                        TextInput::make('jumlah')->label('2. Jumlah')->required()->numeric()->integer()->minValue(1)->maxValue(1_000_000_000)
                            ->prefix('Rp')->inputMode('numeric')->autofocus(! $hp),
                        ToggleButtons::make('category_id')->label('3. Kategori')->required()->inline()
                            ->options(fn (?Expense $record) => Keuangan::opsiKategori('pengeluaran', $record?->category_id))
                            ->in(fn (?Expense $record) => array_keys(Keuangan::opsiKategori('pengeluaran', $record?->category_id))),
                    ]),
                ]),
                Section::make('Detail tambahan')->description('Boleh diisi nanti')->columns(['default' => 1, 'md' => 2])
                    ->collapsible()->collapsed($hp)->schema([
                        DatePicker::make('tanggal')->label('Tanggal')->required()->native(false)->displayFormat('j M Y')
                            ->default(now('Asia/Jakarta')->toDateString())->maxDate(now('Asia/Jakarta')->toDateString())
                            ->closeOnDateSelection()->helperText('Bawaan hari ini'),
                        Select::make('properti')->label('Properti')->required()->native(false)->live()->selectablePlaceholder(false)
                            ->options(fn () => Property::query()->pluck('nama', 'id')->all() + [self::UMUM => 'Umum, untuk semua properti'])
                            ->default(self::UMUM)
                            ->afterStateHydrated(fn (Select $component, ?Expense $record) => $record ? $component->state($record->property_id ? (string) $record->property_id : self::UMUM) : null)
                            ->afterStateUpdated(fn (Set $set) => $set('unit_id', null))
                            ->dehydrated(false),
                        Select::make('unit_id')->label('Kamar/unit')->native(false)->searchable()->placeholder('Umum, tidak per kamar')
                            ->options(fn (Get $get) => $get('properti') && $get('properti') !== self::UMUM ? Keuangan::opsiUnit((int) $get('properti')) : [])
                            ->disabled(fn (Get $get) => ! $get('properti') || $get('properti') === self::UMUM),
                        TextInput::make('dibayar_ke')->label('Dibayar ke')->maxLength(120)->placeholder('Contoh: Toko Berkah'),
                        Select::make('metode')->label('Metode')->required()->native(false)->selectablePlaceholder(false)
                            ->options(Payment::METODE)->default('tunai'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(500),
                    ]),
            ]),
            Callout::make('Di HP lebih cepat')->info()->columnSpan(1)
                ->description('Buka menu Uang lalu tombol Pengeluaran. Kamera langsung terbuka untuk foto struk.')
                ->visible(! $hp),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'property', 'category'])->withCount('attachments'))
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->sortable()->formatStateUsing(fn ($state) => Format::tanggal($state))
                    ->description(fn (Expense $record) => $record->kode),
                TextColumn::make('properti')->label('Properti')->state(fn (Expense $record) => $record->labelProperti()),
                TextColumn::make('kamar')->label('Kamar')->state(fn (Expense $record) => $record->unit?->namaLengkap())->placeholder('-'),
                TextColumn::make('category.nama')->label('Kategori'),
                TextColumn::make('dibayar_ke')->label('Dibayar ke')->placeholder('-')->wrap()
                    ->description(fn (Expense $record) => $record->keterangan ? str($record->keterangan)->limit(60) : null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($w) => $w->where('kode', 'ilike', "%{$search}%")
                        ->orWhere('dibayar_ke', 'ilike', "%{$search}%")->orWhere('keterangan', 'ilike', "%{$search}%"))),
                TextColumn::make('metode')->label('Metode')->formatStateUsing(fn ($state) => Payment::METODE[$state] ?? $state),
                Keuangan::kolomJumlah(),
                Keuangan::kolomBukti(),
                TextColumn::make('arsip')->label('')->badge()->color('gray')
                    ->state(fn (Expense $record) => $record->trashed() ? 'Diarsipkan' : null),
            ])
            ->searchPlaceholder('Cari dibayar ke')
            ->filters(Keuangan::filterUmum('pengeluaran', denganUmum: true))
            ->filtersFormColumns(2)
            ->recordActions([
                ActionGroup::make([
                    Keuangan::aksiLihat(
                        fn (Expense $r) => [
                            'Tanggal' => Format::tanggal($r->tanggal), 'Jumlah' => Format::rupiah($r->jumlah),
                            'Properti' => $r->labelProperti(), 'Kamar' => $r->unit?->namaLengkap(),
                            'Kategori' => $r->category?->nama, 'Metode' => Payment::METODE[$r->metode] ?? $r->metode,
                            'Dibayar ke' => $r->dibayar_ke, 'Keterangan' => $r->keterangan,
                        ],
                        fn (Expense $r) => $r->attachments()->get(),
                    ),
                    EditAction::make()->label('Ubah')->visible(fn (Expense $record) => $record->bisaDiubah() && ! $record->trashed()),
                    Keuangan::aksiArsip(fn (Expense $record) => $record->bisaDiubah()),
                    Keuangan::aksiPulihkan(),
                ]),
            ])
            ->emptyStateHeading('Belum ada pengeluaran pada periode ini');
    }

    /** Ubah pilihan properti ("umum" atau id) menjadi kolom property_id dan kosongkan kamar bila Umum. */
    public static function rapikanData(array $data, mixed $properti): array
    {
        $data['property_id'] = ($properti && $properti !== self::UMUM) ? (int) $properti : null;
        if (! $data['property_id']) {
            $data['unit_id'] = null;
        }

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\DaftarPengeluaran::route('/'),
            'create' => Pages\BuatPengeluaran::route('/buat'),
            'edit' => Pages\UbahPengeluaran::route('/{record}/ubah'),
        ];
    }
}
