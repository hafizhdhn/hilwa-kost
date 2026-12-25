<?php

namespace App\Filament\Resources\Penghuni;

use App\Filament\Support\FormDeposit;
use App\Filament\Support\Jalankan;
use App\Filament\Support\Lencana;
use App\Models\Bill;
use App\Models\Deposit;
use App\Models\Property;
use App\Models\Reason;
use App\Models\Tenant;
use App\Models\Unit;
use App\Services\ParameterService;
use App\Services\TenancyService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** P05 sampai P09 (FR-09 sampai FR-16, FR-31, FR-32, FR-34). */
class PenghuniResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static ?string $slug = 'penghuni';

    protected static ?string $modelLabel = 'penghuni';

    protected static ?string $pluralModelLabel = 'penghuni';

    protected static ?string $breadcrumb = 'Penghuni';

    protected static ?string $navigationLabel = 'Penghuni';

    protected static string|\UnitEnum|null $navigationGroup = 'Hunian';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'nama';

    public static function getGloballySearchableAttributes(): array
    {
        return ['nama', 'kode'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Kamar' => $record->activeOccupancy?->unit?->namaLengkap() ?? 'Sudah keluar'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('activeOccupancy.unit.property');
    }

    public static function avatar(Tenant $t): string
    {
        if ($t->foto_path) {
            return route('berkas.foto-penghuni', $t);
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#F3EADB"/><text x="50%" y="50%" dy=".35em" text-anchor="middle" font-family="Arial,sans-serif" font-size="24" font-weight="700" fill="#735730">'.e(Format::inisial($t->nama)).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function table(Table $table): Table
    {
        $hari = CarbonImmutable::today('Asia/Jakarta')->toDateString();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->aktif()->with([
                'activeOccupancy.unit.property', 'activeOccupancy.lease',
                'activeOccupancy.lease.bills' => fn ($b) => $b->whereIn('status', Bill::BELUM_LUNAS)->orderBy('jatuh_tempo'),
                'activeDocuments.type',
            ]))
            ->columns([
                ImageColumn::make('foto')->label('')->state(fn (Tenant $record) => self::avatar($record))->circular()->imageSize(40),
                TextColumn::make('nama')->label('Nama')->weight('semibold')->description(fn (Tenant $record) => $record->kode)
                    ->searchable(query: fn (Builder $query, string $search) => $query->cari($search))->sortable(),
                TextColumn::make('kamar')->label('Kamar')->state(fn (Tenant $record) => $record->activeOccupancy?->unit?->namaLengkap())
                    ->description(fn (Tenant $record) => $record->activeOccupancy?->unit?->property?->nama),
                TextColumn::make('activeOccupancy.mulai')->label('Masuk')->formatStateUsing(fn ($state) => Format::tanggal($state)),
                TextColumn::make('lama')->label('Lama tinggal')->state(fn (Tenant $record) => $record->activeOccupancy ? Format::lamaTinggal($record->activeOccupancy->mulai) : null)->toggleable(),
                IconColumn::make('pj')->label('PJ')->tooltip('Penanggung jawab sewa')
                    ->state(fn (Tenant $record) => $record->activeOccupancy?->lease?->penanggung_jawab_id === $record->id)->boolean()
                    ->trueIcon(Heroicon::OutlinedCheckBadge)->falseIcon(Heroicon::OutlinedMinus)->trueColor('primary')->falseColor('gray'),
                TextColumn::make('no_hp')->label('No. HP')->formatStateUsing(fn ($state) => Format::samarkanHp($state))->toggleable(),
                TextColumn::make('tagihan')->label('Tagihan')->badge()
                    ->state(fn (Tenant $record) => ($b = $record->activeOccupancy?->lease?->bills->first()) ? $b->statusTampil() : 'lunas')
                    ->formatStateUsing(fn ($state) => $state === 'lunas' ? 'Lunas' : Lencana::labelTagihan($state))
                    ->color(fn ($state) => Lencana::WARNA_TAGIHAN[$state] ?? 'gray'),
                IconColumn::make('ktp')->label('KTP')->tooltip(fn ($state) => $state ? 'KTP sudah diunggah' : 'KTP belum ada')
                    ->state(fn (Tenant $record) => $record->activeDocuments->contains(fn ($d) => $d->type->wajib))->boolean()
                    ->trueIcon(Heroicon::OutlinedIdentification)->falseIcon(Heroicon::OutlinedExclamationTriangle)->falseColor('danger'),
            ])
            ->defaultSort('nama')
            ->filters([
                SelectFilter::make('properti')->label('Properti')->options(fn () => Property::query()->pluck('nama', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($w, $v) => $w->whereHas('activeOccupancy.unit', fn ($u) => $u->where('property_id', $v)))),
                SelectFilter::make('kamar')->label('Kamar')->searchable()
                    ->options(fn () => Unit::query()->with('property')->orderBy('nomor')->get()->mapWithKeys(fn (Unit $u) => [$u->id => $u->namaLengkap().' ('.$u->property->nama.')'])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($w, $v) => $w->whereHas('activeOccupancy', fn ($o) => $o->where('unit_id', $v)))),
                SelectFilter::make('status_tagihan')->label('Status tagihan')->options(['terlambat' => 'Terlambat', 'belum' => 'Belum lunas', 'lunas' => 'Lunas'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'terlambat' => $query->whereHas('activeOccupancy.lease.bills', fn ($b) => $b->whereIn('status', Bill::BELUM_LUNAS)->whereDate('jatuh_tempo', '<', $hari)),
                        'belum' => $query->whereHas('activeOccupancy.lease.bills', fn ($b) => $b->whereIn('status', Bill::BELUM_LUNAS)),
                        'lunas' => $query->whereDoesntHave('activeOccupancy.lease.bills', fn ($b) => $b->whereIn('status', Bill::BELUM_LUNAS)),
                        default => $query,
                    }),
                TernaryFilter::make('dokumen')->label('Kelengkapan dokumen')->trueLabel('KTP lengkap')->falseLabel('KTP belum ada')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('activeDocuments', fn ($d) => $d->whereHas('type', fn ($t) => $t->where('wajib', true))),
                        false: fn (Builder $query) => $query->whereDoesntHave('activeDocuments', fn ($d) => $d->whereHas('type', fn ($t) => $t->where('wajib', true))),
                    ),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Lihat'),
                    self::aksiPindah(),
                    self::aksiKeluar(),
                    Action::make('bayar')->label('Catat pembayaran')->icon(Heroicon::OutlinedBanknotes)
                        ->url(fn (Tenant $record) => ($b = $record->activeOccupancy?->lease?->bills->first()) ? '/pengurus/tagihan?bayar='.$b->kode : null)
                        ->visible(fn (Tenant $record) => (bool) $record->activeOccupancy?->lease?->bills->first()),
                ]),
            ])
            ->recordUrl(fn (Tenant $record) => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada penghuni aktif')
            ->emptyStateDescription('Tambahkan penghuni pertama lewat tombol Tambah penghuni.');
    }

    /** P08 Pindah kamar. */
    public static function aksiPindah(): Action
    {
        return Action::make('pindah')->label('Pindah kamar')->icon(Heroicon::OutlinedArrowsRightLeft)
            ->authorize('update')
            ->visible(fn (Tenant $record) => $record->isAktif())
            ->modalHeading(fn (Tenant $record) => 'Pindah kamar: '.$record->nama)
            ->modalSubmitActionLabel('Simpan pindah')
            ->schema(fn (Tenant $record) => [
                Text::make('Kamar asal: '.$record->activeOccupancy?->unit?->namaLengkap().' ('.$record->activeOccupancy?->unit?->property?->nama.')'),
                Select::make('unit_id')->label('Kamar tujuan')->required()->native(false)->searchable()->live()
                    ->options(fn () => self::opsiKamarTersedia($record->activeOccupancy?->unit_id)),
                Grid::make(2)->schema([
                    DatePicker::make('tanggal')->label('Tanggal pindah')->required()->default(now('Asia/Jakarta'))->native(false)->displayFormat('j M Y')
                        ->minDate(fn () => $record->activeOccupancy?->mulai),
                    TextInput::make('harga_baru')->label('Harga baru')->numeric()->prefix('Rp')->minValue(1)
                        ->placeholder(fn (Get $get) => ($u = Unit::find($get('unit_id'))) ? number_format($u->hargaPada(), 0, ',', '.') : null)
                        ->helperText('Kosongkan untuk memakai harga kamar tujuan. Tidak dipakai bila bergabung ke sewa yang sudah ada.'),
                ]),
                Callout::make('Sewa AC')->info()->visible(fn (Get $get) => self::keteranganAcPindah($record, $get('unit_id')) !== null)
                    ->description(fn (Get $get) => self::keteranganAcPindah($record, $get('unit_id'))),
                ...self::kolomAlasan(Reason::PINDAH),
                Radio::make('penanganan')->label('Tagihan berjalan di kamar asal')->required()
                    ->options(['pertahankan' => 'Pertahankan (tetap ditagih)', 'batalkan' => 'Batalkan tagihan yang belum dibayar mulai tanggal pindah']),
                Select::make('pj_pengganti_id')->label('Penanggung jawab pengganti kamar asal')->native(false)
                    ->options(fn () => self::opsiTeman($record))
                    ->visible(fn () => $record->activeOccupancy?->lease?->penanggung_jawab_id === $record->id && count(self::opsiTeman($record)) > 0)
                    ->required(fn () => $record->activeOccupancy?->lease?->penanggung_jawab_id === $record->id && count(self::opsiTeman($record)) > 0),
            ])
            ->requiresConfirmation()
            ->modalDescription('Periksa ringkasan sebelum menyimpan. Riwayat hunian lama tetap tersimpan.')
            ->action(function (Tenant $record, array $data) {
                Jalankan::aman(fn () => app(TenancyService::class)->pindah($record, $data, auth()->user()));
                Notification::make()->title($record->nama.' sudah dipindah')->success()->send();
            });
    }

    /** P09 Keluar. */
    public static function aksiKeluar(): Action
    {
        return Action::make('keluar')->label('Keluar')->icon(Heroicon::OutlinedArrowRightStartOnRectangle)->color('danger')
            ->authorize('update')
            ->visible(fn (Tenant $record) => $record->isAktif())
            ->modalHeading('Penghuni Keluar')
            ->modalDescription(fn (Tenant $record) => $record->nama.', '.$record->activeOccupancy?->unit?->property?->nama.' '.$record->activeOccupancy?->unit?->nomor)
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Konfirmasi keluar')
            ->schema(function (Tenant $record) {
                $lease = $record->activeOccupancy?->lease;
                $pj = $lease?->penanggung_jawab_id === $record->id;
                $sendiri = $lease && $lease->activeOccupancies()->count() === 1;
                $tunggakan = $lease ? (int) $lease->bills()->whereIn('status', Bill::BELUM_LUNAS)->get()->sum(fn ($b) => $b->sisa()) : 0;

                $dipegang = $sendiri ? $lease->deposits()->with('leaseService.service', 'lease')->get()->filter(fn (Deposit $d) => ! $d->sudahKembali() && $d->terkumpul() > 0)->values() : collect();

                return [
                    Grid::make(2)->schema([
                        DatePicker::make('tanggal')->label('Tanggal keluar')->required()->default(now('Asia/Jakarta'))->native(false)->displayFormat('j M Y')
                            ->minDate(fn () => $record->activeOccupancy?->mulai),
                        self::kolomAlasan(Reason::KELUAR)[0],
                    ]),
                    self::kolomAlasan(Reason::KELUAR)[1],
                    Select::make('pj_pengganti_id')->label('Penanggung jawab pengganti')->native(false)
                        ->options(fn () => self::opsiTeman($record))->visible($pj && ! $sendiri)->required($pj && ! $sendiri),
                    Html::make('<div class="grid gap-3 sm:grid-cols-2"><div class="rounded-xl p-4 '.($tunggakan ? 'bg-danger-50 text-danger-700' : 'bg-success-50 text-success-700').'"><p class="text-sm">Status tagihan terakhir</p><p class="mt-1 font-semibold">'.($tunggakan ? 'Belum lunas '.e(Format::rupiah($tunggakan)) : 'Lunas').'</p></div>'
                        .'<div class="rounded-xl bg-gray-100 p-4"><p class="text-sm text-gray-500">Deposit dipegang</p><p class="mt-1 font-semibold text-gray-950">'.e(Format::rupiah($dipegang->sum(fn (Deposit $d) => $d->terkumpul()))).'</p></div></div>')->visible($sendiri),
                    ...FormDeposit::kolom($dipegang),
                    Callout::make('Setelah keluar')->info()->description(implode(' ', array_filter([
                        $sendiri ? 'Tagihan setelah tanggal keluar dibatalkan.' : 'Penghuni lain di kamar ini tetap tinggal, jadi sewa dan depositnya tetap berjalan.',
                        $sendiri && $record->activeOccupancy->unit->status_ac === 'sewaan' ? 'AC tetap terpasang dan '.$record->activeOccupancy->unit->namaLengkap().' tercatat punya AC sewaan, bisa diubah di halaman kamar.' : null,
                        $record->user?->aktif ? 'Akun penghuni nonaktif otomatis '.ParameterService::ambil(ParameterService::AKUN_NONAKTIF).' hari setelah tanggal keluar.' : null,
                        'Data dan dokumen tetap tersimpan di Riwayat penghuni.',
                    ]))),
                ];
            })
            ->action(function (Tenant $record, array $data) {
                $data['deposit'] = FormDeposit::tercentang($data);
                Jalankan::aman(fn () => app(TenancyService::class)->keluar($record, $data, [], auth()->user()));
                Notification::make()->title($record->nama.' tercatat keluar')->success()->send();
            });
    }

    /** @return array{0: Select, 1: Textarea} Alasan dari Master Data; Lainnya wajib diberi keterangan (FR-75). */
    private static function kolomAlasan(string $jenis): array
    {
        $lainnya = fn (Get $get) => $get('reason_id') && (bool) Reason::query()->whereKey($get('reason_id'))->value('sistem');

        return [
            Select::make('reason_id')->label('Alasan')->required()->options(fn () => Reason::pilihan($jenis))->native(false)->live(),
            Textarea::make('keterangan')->label('Keterangan')->rows(2)->maxLength(500)->required($lainnya)
                ->helperText(fn (Get $get) => $lainnya($get) ? 'Wajib diisi untuk alasan Lainnya.' : null),
        ];
    }

    /** Apa yang terjadi dengan sewa AC saat pindah kamar (BR-45), supaya Pengurus tahu sebelum menyimpan. */
    private static function keteranganAcPindah(Tenant $t, mixed $unitId): ?string
    {
        $asal = $t->activeOccupancy?->unit;
        $tujuan = $unitId ? Unit::query()->with('property', 'activeLease')->find($unitId) : null;
        if (! $asal || ! $tujuan || $tujuan->property->jenis !== Property::KOST || $tujuan->activeLease) {
            return null;
        }
        if ($asal->sewaAcAktif() && $t->activeOccupancy->lease->activeOccupancies()->count() === 1) {
            return $tujuan->status_ac === 'bawaan'
                ? 'Kamar tujuan sudah punya AC bawaan, jadi sewa AC berhenti dan deposit AC bisa dikembalikan lewat Riwayat penghuni.'
                : 'Sewa AC ikut ke kamar tujuan tanpa biaya pemasangan dan deposit baru.';
        }

        return $tujuan->status_ac === 'sewaan' ? 'Kamar tujuan punya AC sewaan, jadi sewa AC dan deposit AC ikut ditagih tanpa biaya pemasangan.' : null;
    }

    /** @return array<int, string> */
    public static function opsiKamarTersedia(?int $kecuali = null): array
    {
        return Unit::query()->aktif()->where('perbaikan', false)->with('property')->withCount('activeOccupancies')
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))
            ->orderBy('property_id')->orderBy('lantai')->orderBy('nomor')->get()
            ->mapWithKeys(fn (Unit $u) => [$u->id => $u->namaLengkap().' ('.$u->property->nama.'), '.$u->active_occupancies_count.'/'.$u->kapasitas.' orang'.($u->active_occupancies_count >= $u->kapasitas ? ', penuh' : '')])
            ->all();
    }

    /** @return array<int, string> */
    public static function opsiTeman(Tenant $t): array
    {
        $lease = $t->activeOccupancy?->lease;
        if (! $lease) {
            return [];
        }

        return $lease->activeOccupancies()->with('tenant')->where('tenant_id', '!=', $t->id)->get()->pluck('tenant.nama', 'tenant_id')->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\DaftarPenghuni::route('/'),
            'create' => Pages\BuatPenghuni::route('/buat'),
            'view' => Pages\LihatPenghuni::route('/{record}'),
            'edit' => Pages\UbahPenghuni::route('/{record}/ubah'),
        ];
    }
}
