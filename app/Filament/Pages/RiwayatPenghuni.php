<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Penghuni\PenghuniResource;
use App\Models\Bill;
use App\Models\Occupancy;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Support\Format;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** P10 Riwayat penghuni (FR-33): semua orang yang pernah tinggal, baca saja (BR-20). */
class RiwayatPenghuni extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.halaman.tabel';

    protected static ?string $slug = 'riwayat-penghuni';

    protected static ?string $title = 'Riwayat penghuni';

    protected static ?string $navigationLabel = 'Riwayat penghuni';

    protected static string|\UnitEnum|null $navigationGroup = 'Hunian';

    protected static ?string $navigationParentItem = 'Penghuni';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 4;

    public function getSubheading(): ?string
    {
        return 'Semua penghuni, yang masih tinggal maupun yang sudah keluar. Data di halaman ini hanya bisa dibaca.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Tenant::query()
                ->whereHas('occupancies')
                ->with(['occupancyTerakhir.unit.property', 'occupancyTerakhir.lease.bills' => fn ($b) => $b->whereIn('status', Bill::BELUM_LUNAS)])
                ->withCount([
                    'occupancies as jumlah_pindah' => fn ($o) => $o->where('jenis_akhir', 'pindah'),
                    'activeDocuments as jumlah_dokumen',
                    'activeOccupancy as masih_aktif',
                ])
                ->addSelect([
                    'masuk_pertama' => Occupancy::query()->selectRaw('min(mulai)')->whereColumn('tenant_id', 'tenants.id'),
                    'keluar_terakhir' => Occupancy::query()->selectRaw('max(selesai)')->whereColumn('tenant_id', 'tenants.id')->where('jenis_akhir', 'keluar'),
                ]))
            ->columns([
                TextColumn::make('nama')->label('Nama')->weight('semibold')->description(fn (Tenant $record) => $record->kode)
                    ->searchable(query: fn (Builder $query, string $search) => $query->cari($search))->sortable(),
                TextColumn::make('kamar')->label('Kamar terakhir')
                    ->state(fn (Tenant $record) => $record->occupancyTerakhir?->unit?->namaLengkap())
                    ->description(fn (Tenant $record) => $record->occupancyTerakhir?->unit?->property?->nama),
                TextColumn::make('masuk_pertama')->label('Masuk')->formatStateUsing(fn ($state) => Format::tanggal($state))->sortable(),
                TextColumn::make('keluar_terakhir')->label('Keluar')
                    ->state(fn (Tenant $record) => $record->masih_aktif ? null : $record->keluar_terakhir)
                    ->formatStateUsing(fn ($state) => Format::tanggal($state))->placeholder('Masih tinggal')->sortable(),
                TextColumn::make('lama')->label('Lama tinggal')
                    ->state(fn (Tenant $record) => $record->masuk_pertama ? Format::lamaTinggal($record->masuk_pertama, $record->masih_aktif ? null : $record->keluar_terakhir) : null),
                TextColumn::make('alasan')->label('Alasan keluar')
                    ->state(fn (Tenant $record) => ! $record->masih_aktif && $record->occupancyTerakhir?->jenis_akhir === 'keluar' ? $record->occupancyTerakhir->alasan : null)
                    ->placeholder('-')->wrap(),
                TextColumn::make('jumlah_pindah')->label('Pindah')->numeric()->alignEnd(),
                TextColumn::make('tunggakan')->label('Tunggakan terakhir')->alignEnd()
                    ->state(fn (Tenant $record) => (int) ($record->occupancyTerakhir?->lease?->bills->sum(fn (Bill $b) => $b->sisa()) ?? 0))
                    ->formatStateUsing(fn ($state) => $state ? Format::rupiah($state) : '-')
                    ->color(fn ($state) => $state ? 'danger' : null),
                TextColumn::make('jumlah_dokumen')->label('Dokumen')->numeric()->alignEnd(),
            ])
            ->defaultSort('masuk_pertama', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(['aktif' => 'Masih tinggal', 'keluar' => 'Sudah keluar'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'aktif' => $query->whereHas('activeOccupancy'),
                        'keluar' => $query->whereDoesntHave('activeOccupancy'),
                        default => $query,
                    }),
                SelectFilter::make('properti')->label('Properti')->options(fn () => Property::query()->pluck('nama', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($w, $v) => $w->whereHas('occupancies.unit', fn ($u) => $u->where('property_id', $v)))),
                SelectFilter::make('kamar')->label('Kamar')->searchable()
                    ->options(fn () => Unit::query()->with('property')->orderBy('nomor')->get()->mapWithKeys(fn (Unit $u) => [$u->id => $u->namaLengkap().' ('.$u->property->nama.')'])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($w, $v) => $w->whereHas('occupancies', fn ($o) => $o->where('unit_id', $v)))),
                SelectFilter::make('alasan')->label('Alasan keluar')->options(array_combine(Occupancy::ALASAN_KELUAR, Occupancy::ALASAN_KELUAR))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($w, $v) => $w->whereHas('occupancies', fn ($o) => $o->where('jenis_akhir', 'keluar')->where('alasan', $v)))),
                self::rentang('masuk', 'Masuk', 'mulai', null),
                self::rentang('keluar', 'Keluar', 'selesai', 'keluar'),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(4)
            ->recordUrl(fn (Tenant $record) => PenghuniResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada riwayat penghuni');
    }

    private static function rentang(string $nama, string $label, string $kolom, ?string $jenisAkhir): Filter
    {
        return Filter::make($nama)
            ->schema([
                DatePicker::make('dari')->label($label.' dari')->native(false)->displayFormat('j M Y')->closeOnDateSelection(),
                DatePicker::make('sampai')->label($label.' sampai')->native(false)->displayFormat('j M Y')->closeOnDateSelection()->afterOrEqual('dari'),
            ])
            ->columns(2)->columnSpan(2)
            ->query(fn (Builder $query, array $data) => $query->when(($data['dari'] ?? null) || ($data['sampai'] ?? null), fn ($w) => $w->whereHas('occupancies', fn ($o) => $o
                ->when($jenisAkhir, fn ($x) => $x->where('jenis_akhir', $jenisAkhir))
                ->when($data['dari'] ?? null, fn ($x, $v) => $x->whereDate($kolom, '>=', $v))
                ->when($data['sampai'] ?? null, fn ($x, $v) => $x->whereDate($kolom, '<=', $v)))))
            ->indicateUsing(function (array $data) use ($label) {
                if (! ($data['dari'] ?? null) && ! ($data['sampai'] ?? null)) {
                    return null;
                }

                return $label.': '.(($data['dari'] ?? null) ? Format::tanggal($data['dari']) : 'awal').' sampai '.(($data['sampai'] ?? null) ? Format::tanggal($data['sampai']) : 'sekarang');
            });
    }
}
