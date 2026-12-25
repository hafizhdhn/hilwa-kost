<?php

namespace App\Filament\Resources\Tagihan;

use App\Filament\Support\FilterPeriode;
use App\Filament\Support\Lencana;
use App\Filament\Support\Unggah;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\Property;
use App\Services\Audit;
use App\Services\BillingService;
use App\Services\PaymentService;
use App\Support\Format;
use App\Support\Halaman;
use App\Support\JadwalPengingat;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** P11 Tagihan dan jatuh tempo, P12 Catat pembayaran (FR-18 sampai FR-22, FR-29, FR-42). */
class TagihanResource extends Resource
{
    protected static ?string $model = Bill::class;

    protected static ?string $slug = 'tagihan';

    protected static ?string $modelLabel = 'tagihan';

    protected static ?string $pluralModelLabel = 'tagihan';

    protected static ?string $breadcrumb = 'Tagihan';

    protected static ?string $navigationLabel = 'Tagihan';

    protected static string|\UnitEnum|null $navigationGroup = 'Uang';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'kode';

    public static function getNavigationBadge(): ?string
    {
        $n = Bill::query()->tanpaDemo()->terlambat()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Tagihan terlambat';
    }

    public static function table(Table $table): Table
    {
        $hariIni = CarbonImmutable::today('Asia/Jakarta');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['lease.unit.property', 'lease.penanggungJawab', 'reminderLogs' => fn ($r) => $r->where('status', 'terkirim')])
                ->withMax('waClickLogs', 'created_at'))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw("case when status in ('belum_bayar', 'sebagian') then 0 else 1 end")
                ->orderByRaw("case when status in ('belum_bayar', 'sebagian') then jatuh_tempo end asc")
                ->orderByDesc('jatuh_tempo'))
            ->columns([
                TextColumn::make('kamar')->label('Kamar')->weight('semibold')
                    ->state(fn (Bill $record) => $record->lease->unit->namaLengkap())
                    ->description(fn (Bill $record) => $record->lease->unit->property->nama),
                TextColumn::make('pj')->label('Penanggung jawab')
                    ->state(fn (Bill $record) => $record->lease->penanggungJawab?->nama ?? '-')
                    ->description(fn (Bill $record) => $record->labelPeriode())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($w) => $w
                        ->where('kode', 'ilike', '%'.$search.'%')
                        ->orWhereHas('lease.penanggungJawab', fn ($t) => $t->where('nama', 'ilike', '%'.$search.'%'))
                        ->orWhereHas('lease.unit', fn ($u) => $u->where('nomor', 'ilike', '%'.$search.'%')))),
                TextColumn::make('jatuh_tempo')->label('Jatuh tempo')->sortable()
                    ->formatStateUsing(fn ($state) => Format::tanggal($state))
                    ->description(fn (Bill $record) => self::keteranganWaktu($record, $hariIni))
                    ->color(fn (Bill $record) => $record->isTerlambat($hariIni) ? 'danger' : null),
                TextColumn::make('jumlah')->label('Jumlah')->alignEnd()->sortable()
                    ->formatStateUsing(fn ($state) => Format::rupiah($state))
                    ->description(fn (Bill $record) => 'Terbayar '.Format::rupiah($record->terbayar)),
                TextColumn::make('sisa')->label('Sisa')->alignEnd()->weight('bold')
                    ->state(fn (Bill $record) => $record->status === 'dibatalkan' ? 0 : $record->sisa())
                    ->formatStateUsing(fn ($state) => Format::rupiah($state)),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (Bill $record) => $record->statusTampil($hariIni))
                    ->formatStateUsing(fn ($state) => Bill::STATUS[$state] ?? $state)
                    ->color(fn ($state) => Lencana::WARNA_TAGIHAN[$state] ?? 'gray'),
                TextColumn::make('pengingat')->label('Pengingat')->badge()->color('success')
                    ->state(fn (Bill $record) => $record->reminderLogs
                        ->map(fn ($l) => JadwalPengingat::label($l->jenis, (int) $l->hari))
                        ->unique()->values()->all())
                    ->placeholder('-')
                    ->description(fn (Bill $record) => 'WA: '.($record->wa_click_logs_max_created_at ? Format::tanggal($record->wa_click_logs_max_created_at) : (in_array($record->status, Bill::BELUM_LUNAS, true) ? 'belum' : 'tidak perlu'))),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')
                    ->options(['terlambat' => 'Terlambat', 'belum_bayar' => 'Belum Bayar', 'sebagian' => 'Sebagian', 'lunas' => 'Lunas', 'dibatalkan' => 'Dibatalkan'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'terlambat' => $query->terlambat($hariIni),
                        'belum_bayar', 'sebagian' => $query->where('status', $data['value'])->whereDate('jatuh_tempo', '>=', $hariIni->toDateString()),
                        'lunas', 'dibatalkan' => $query->where('status', $data['value']),
                        default => $query->where('status', '!=', 'dibatalkan'),
                    }),
                SelectFilter::make('properti')->label('Properti')
                    ->options(fn () => Property::query()->pluck('nama', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($w, $v) => $w->whereHas('lease.unit', fn ($u) => $u->where('property_id', $v)))),
                FilterPeriode::make('jatuh_tempo', 'Jatuh tempo'),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                Action::make('wa')->label('Ingatkan via WA')->iconButton()->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->color('success')
                    ->tooltip('Ingatkan via WA')
                    ->url(fn (Bill $record) => route('tagihan.wa', $record->kode), shouldOpenInNewTab: true)
                    ->visible(fn (Bill $record) => in_array($record->status, Bill::BELUM_LUNAS, true) && filled($record->lease->penanggungJawab?->no_hp)),
                self::aksiBayar('bayar')->iconButton()->tooltip('Catat pembayaran')
                    ->visible(fn (Bill $record) => in_array($record->status, Bill::BELUM_LUNAS, true)),
                ActionGroup::make([
                    self::aksiLihat(),
                    self::aksiBatalBayar(),
                    self::aksiBatalkan(),
                ]),
            ])
            ->emptyStateHeading('Tidak ada tagihan')
            ->emptyStateDescription('Tagihan dibuat otomatis selama sewa aktif.');
    }

    public static function keteranganWaktu(Bill $b, CarbonImmutable $hariIni): ?string
    {
        if ($b->status === 'dibatalkan') {
            return $b->alasan_batal ? 'Batal: '.$b->alasan_batal : null;
        }
        if ($b->isTerlambat($hariIni)) {
            return 'Telat '.$b->hariTelat($hariIni).' hari';
        }
        if (! in_array($b->status, Bill::BELUM_LUNAS, true)) {
            return null;
        }
        $lagi = $b->hariLagi($hariIni);

        return $lagi === 0 ? 'Hari ini' : $lagi.' hari lagi';
    }

    /** Tagihan yang dipilih: dari baris tabel, dari argumen (?bayar=KODE, kalender), atau dari isian form. */
    private static function tagihan(?Bill $record, array $arguments, ?int $pilihan = null): ?Bill
    {
        if ($record) {
            return $record->loadMissing('lease.unit.property', 'lease.penanggungJawab');
        }
        $q = Bill::query()->with('lease.unit.property', 'lease.penanggungJawab');
        if (! empty($arguments['kode'])) {
            return $q->where('kode', $arguments['kode'])->first();
        }

        return $pilihan ? $q->find($pilihan) : null;
    }

    /** Total sisa tagihan ini dan tagihan berikutnya pada sewa yang sama (untuk bayar beberapa periode). */
    private static function sisaBerjalan(Bill $b): int
    {
        return (int) Bill::query()->where('lease_id', $b->lease_id)->whereIn('status', Bill::BELUM_LUNAS)
            ->where(fn ($q) => $q->whereKey($b->id)->orWhere('jatuh_tempo', '>', $b->jatuh_tempo)
                ->orWhere(fn ($w) => $w->where('jatuh_tempo', $b->jatuh_tempo)->where('cicilan_ke', '>', (int) $b->cicilan_ke)))
            ->get()->sum(fn (Bill $x) => $x->sisa());
    }

    /** P12 Catat pembayaran. */
    public static function aksiBayar(string $nama): Action
    {
        return Action::make($nama)->label('Catat pembayaran')->icon(Heroicon::OutlinedBanknotes)
            ->authorize(fn () => auth()->user()?->isPengurus())
            ->modalHeading('Catat pembayaran')
            ->modalDescription(function (?Bill $record, array $arguments) {
                $b = self::tagihan($record, $arguments);

                return $b ? $b->lease->unit->namaLengkap().', '.$b->lease->unit->property->nama.', '.($b->lease->penanggungJawab?->nama ?? '-') : 'Pilih tagihan yang dibayar.';
            })
            ->modalSubmitActionLabel('Simpan pembayaran')
            ->modalWidth('2xl')
            ->fillForm(function (?Bill $record, array $arguments) {
                $b = self::tagihan($record, $arguments);

                return [
                    'bill_id' => $b?->id,
                    'tanggal' => now('Asia/Jakarta')->toDateString(),
                    'jumlah' => $b?->sisa(),
                    'metode' => 'tunai',
                    'isi_cepat' => $b ? 'sisa' : null,
                    'beberapa' => false,
                ];
            })
            ->schema(fn (?Bill $record, array $arguments) => [
                Select::make('bill_id')->label('Tagihan')->required()->native(false)->searchable()->live()
                    ->visible(fn () => ! self::tagihan($record, $arguments))
                    ->options(fn () => Bill::query()->whereIn('status', Bill::BELUM_LUNAS)->with('lease.unit', 'lease.penanggungJawab')
                        ->orderBy('jatuh_tempo')->limit(200)->get()
                        ->mapWithKeys(fn (Bill $b) => [$b->id => $b->lease->unit->namaLengkap().', '.($b->lease->penanggungJawab?->nama ?? '-').', '.$b->labelPeriode().', sisa '.Format::rupiah($b->sisa())])->all())
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        $b = $state ? Bill::find($state) : null;
                        $set('jumlah', $b?->sisa());
                        $set('isi_cepat', $b ? 'sisa' : null);
                    }),
                Html::make(fn (Get $get) => self::ringkasanTagihan(self::tagihan($record, $arguments, (int) $get('bill_id'))))
                    ->visible(fn (Get $get) => (bool) self::tagihan($record, $arguments, (int) $get('bill_id'))),
                Grid::make(2)->schema([
                    DatePicker::make('tanggal')->label('Tanggal bayar')->required()->native(false)->displayFormat('j M Y')
                        ->maxDate(now('Asia/Jakarta')->toDateString())->closeOnDateSelection(),
                    TextInput::make('jumlah')->label('Jumlah')->required()->numeric()->integer()->prefix('Rp')->minValue(1)
                        ->maxValue(function (Get $get) use ($record, $arguments) {
                            $b = self::tagihan($record, $arguments, (int) $get('bill_id'));

                            return $b ? ($get('beberapa') ? self::sisaBerjalan($b) : $b->sisa()) : null;
                        })
                        ->helperText('Default sama dengan sisa.')
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set) => $set('isi_cepat', null)),
                ]),
                ToggleButtons::make('isi_cepat')->label('Isi cepat')->inline()->live()
                    ->options(['25' => '25%', '50' => '50%', '75' => '75%', 'sisa' => 'Sisa'])
                    ->helperText('Persen dari harga sewa setahun.')
                    ->visible(fn (Get $get) => (bool) self::tagihan($record, $arguments, (int) $get('bill_id'))?->lease->isTahunan())
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) use ($record, $arguments) {
                        $b = self::tagihan($record, $arguments, (int) $get('bill_id'));
                        if (! $b || ! $state) {
                            return;
                        }
                        if ($state === 'sisa') {
                            $set('jumlah', $b->sisa());

                            return;
                        }
                        $nilai = (int) round($b->lease->hargaPada($b->periode_mulai) * ((int) $state) / 100);
                        $set('beberapa', $nilai > $b->sisa());
                        $set('jumlah', min($nilai, self::sisaBerjalan($b)));
                    }),
                ToggleButtons::make('metode')->label('Metode')->required()->inline()->options(Payment::METODE),
                Unggah::field('bukti', 'Bukti pembayaran', banyak: true),
                Textarea::make('keterangan')->label('Keterangan')->rows(2)->maxLength(500),
                Checkbox::make('beberapa')->label('Bayar untuk beberapa periode sekaligus')->live()
                    ->helperText(function (Get $get) use ($record, $arguments) {
                        $b = self::tagihan($record, $arguments, (int) $get('bill_id'));

                        return $b ? 'Kelebihan dipakai untuk periode atau cicilan berikutnya. Total yang bisa dibayar: '.Format::rupiah(self::sisaBerjalan($b)).'.' : null;
                    }),
                Callout::make('Setelah disimpan')->info()
                    ->description(function (Get $get) use ($record, $arguments) {
                        $b = self::tagihan($record, $arguments, (int) $get('bill_id'));
                        $jumlah = (int) $get('jumlah');
                        if (! $b || $jumlah < 1) {
                            return 'Status tagihan dan pemasukan diperbarui otomatis.';
                        }
                        $status = $jumlah >= $b->sisa() ? 'Lunas' : 'Sebagian';

                        return 'Status tagihan berubah jadi '.$status.', pemasukan '.Format::rupiah($jumlah).' tercatat otomatis'.($status === 'Lunas' ? ', dan pengingat tagihan ini dibatalkan.' : '.');
                    }),
            ])
            ->action(function (?Bill $record, array $arguments, array $data) {
                $b = self::tagihan($record, $arguments, (int) ($data['bill_id'] ?? 0));
                abort_unless($b, 404);
                $bukti = array_values(array_filter((array) ($data['bukti'] ?? []), fn ($f) => $f instanceof TemporaryUploadedFile));
                $jumlah = (int) $data['jumlah'];
                if (empty($data['beberapa']) && $jumlah > $b->sisa()) {
                    Notification::make()->title('Jumlah melebihi sisa tagihan')->body('Centang Bayar untuk beberapa periode sekaligus bila memang membayar lebih.')->danger()->send();

                    return;
                }
                $hasil = app(PaymentService::class)->catat($b, $jumlah, CarbonImmutable::parse($data['tanggal']), $data['metode'], $data['keterangan'] ?? null, $bukti, auth()->user());
                Notification::make()->title('Pembayaran '.Format::rupiah($jumlah).' tersimpan')
                    ->body(count($hasil) > 1 ? 'Dibagi ke '.count($hasil).' tagihan.' : null)->success()->send();
            });
    }

    private static function ringkasanTagihan(?Bill $b): HtmlString
    {
        if (! $b) {
            return new HtmlString('');
        }
        $lease = $b->lease;
        $progres = '';
        if ($b->cicilan_ke) {
            $cicilan = Bill::query()->where('lease_id', $lease->id)->where('periode_mulai', $b->periode_mulai)->where('status', '!=', 'dibatalkan')->pluck('status');
            $lunas = $cicilan->filter(fn ($st) => $st === 'lunas')->count();
            $progres = '<div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-200"><span class="block h-full rounded-full bg-primary-600" style="width:'.round($lunas / max(1, $cicilan->count()) * 100).'%"></span></div>'
                .'<p class="mt-2 text-sm text-gray-500">'.$lunas.' dari '.$cicilan->count().' cicilan lunas</p>';
        }
        $sewa = $lease->isTahunan() ? ', sewa '.Format::tanggal($b->periode_mulai).' sampai '.Format::tanggal($b->periode_selesai) : '';

        return new HtmlString('<div class="rounded-xl bg-gray-50 p-4 ring-1 ring-gray-200">'
            .'<p class="text-sm text-gray-500">Tagihan '.e($b->kode).'</p>'
            .'<p class="font-semibold text-gray-950">'.e($b->labelPeriode().$sewa).'</p>'
            .$progres
            .'<p class="mt-2 flex flex-wrap justify-between gap-2 text-sm"><span>Jatuh tempo '.e(Format::tanggal($b->jatuh_tempo)).'</span><span class="font-semibold">Sisa '.e(Format::rupiah($b->sisa())).'</span></p>'
            .'</div>');
    }

    private static function aksiLihat(): Action
    {
        return Action::make('lihat')->label('Lihat')->icon(Heroicon::OutlinedEye)
            ->modalHeading(fn (Bill $record) => 'Tagihan '.$record->kode)
            ->modalDescription(fn (Bill $record) => $record->lease->unit->namaLengkap().', '.($record->lease->penanggungJawab?->nama ?? '-').', '.$record->labelPeriode())
            ->modalContent(fn (Bill $record) => view('filament.komponen.detail-tagihan', [
                'b' => $record->load(['items', 'payments.attachments', 'payments.pencatat']),
                'pengingat' => Halaman::bagi($record->reminderLogs()->with('user')->orderByDesc('id'), 'pengingat-'.$record->id),
                'klikWa' => Halaman::bagi($record->waClickLogs()->with('user')->orderByDesc('id'), 'wa-'.$record->id),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->slideOver();
    }

    /** FR-22: pembayaran yang salah dibatalkan dengan alasan, tidak dihapus. */
    private static function aksiBatalBayar(): Action
    {
        return Action::make('batalBayar')->label('Batalkan pembayaran')->icon(Heroicon::OutlinedArrowUturnLeft)->color('warning')
            ->authorize(fn () => auth()->user()?->isPengurus())
            ->visible(fn (Bill $record) => $record->payments()->where('status', 'aktif')->exists())
            ->modalHeading('Batalkan pembayaran')
            ->modalDescription('Pembayaran tetap tersimpan dengan status Dibatalkan. Status tagihan dihitung ulang dan pemasukannya dihapus.')
            ->schema(fn (Bill $record) => [
                Select::make('payment_id')->label('Pembayaran')->required()->native(false)
                    ->options($record->payments()->where('status', 'aktif')->get()
                        ->mapWithKeys(fn (Payment $p) => [$p->id => Format::tanggal($p->tanggal).', '.Format::rupiah($p->jumlah).', '.(Payment::METODE[$p->metode] ?? $p->metode)])->all()),
                Textarea::make('alasan')->label('Alasan')->required()->rows(2)->maxLength(500),
            ])
            ->modalSubmitActionLabel('Batalkan pembayaran')
            ->action(function (Bill $record, array $data) {
                $p = $record->payments()->where('status', 'aktif')->findOrFail($data['payment_id']);
                app(PaymentService::class)->batalkan($p, $data['alasan'], auth()->user());
                Notification::make()->title('Pembayaran dibatalkan')->success()->send();
            });
    }

    private static function aksiBatalkan(): Action
    {
        return Action::make('batalkan')->label('Batalkan tagihan')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->authorize(fn () => auth()->user()?->isPengurus())
            ->visible(fn (Bill $record) => in_array($record->status, Bill::BELUM_LUNAS, true))
            ->modalHeading('Batalkan tagihan')
            ->modalDescription('Tagihan yang dibatalkan tidak ditagih dan tidak diingatkan lagi. Data tetap tersimpan.')
            ->schema([Textarea::make('alasan')->label('Alasan')->required()->rows(2)->maxLength(500)])
            ->modalSubmitActionLabel('Batalkan tagihan')
            ->action(function (Bill $record, array $data) {
                if ($record->payments()->where('status', 'aktif')->exists()) {
                    Notification::make()->title('Tagihan ini sudah ada pembayarannya')->body('Batalkan pembayarannya dulu, lalu batalkan tagihan.')->danger()->send();

                    return;
                }
                app(BillingService::class)->batalkan($record, $data['alasan']);
                Audit::catat('tagihan', 'Tagihan dibatalkan', $record, ['kode' => $record->kode, 'alasan' => $data['alasan']], auth()->user());
                Notification::make()->title('Tagihan dibatalkan')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\DaftarTagihan::route('/'),
        ];
    }
}
