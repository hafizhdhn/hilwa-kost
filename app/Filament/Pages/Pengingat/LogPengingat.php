<?php

namespace App\Filament\Pages\Pengingat;

use App\Filament\Support\FilterPeriode;
use App\Models\Bill;
use App\Models\Property;
use App\Models\ReminderLog;
use App\Models\Setting;
use App\Services\ReminderService;
use App\Support\Format;
use App\Support\JadwalPengingat;
use App\Support\TemplatePesan;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/** P22 Log pengingat (FR-23 sampai FR-25, FR-29, FR-30). */
class LogPengingat extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pengingat.log';

    protected static ?string $slug = 'pengingat';

    protected static ?string $title = 'Log Pengingat';

    protected static ?string $navigationLabel = 'Pengingat';

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 1;

    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public static function getNavigationItems(): array
    {
        return collect(parent::getNavigationItems())->map(fn ($item) => $item->isActiveWhen(fn () => request()->routeIs('filament.pengurus.pages.pengingat*')))->all();
    }

    public function getSubheading(): ?string
    {
        return 'Pengingat otomatis ke Pemilik dan Pengurus, ditambah pengingat WA manual ke penghuni.';
    }

    public static function labelJenis(ReminderLog $log): string
    {
        return $log->jenis === 'telat' ? 'Telat H+'.$log->hari_telat : (JadwalPengingat::LABEL[$log->jenis] ?? $log->jenis);
    }

    public static function waSudah(ReminderLog $log): bool
    {
        return $log->bill->waClickLogs->contains(fn ($w) => CarbonImmutable::parse($w->created_at)->setTimezone('Asia/Jakarta')->toDateString() >= $log->tanggal->toDateString());
    }

    /** Isi pesan seperti yang dikirim pada tanggal log. */
    public static function isiPesan(ReminderLog $log): string
    {
        $template = (string) Setting::ambil($log->jenis === 'telat' ? 'template_telat' : 'template_push');

        return TemplatePesan::render($template, TemplatePesan::nilaiTagihan($log->bill, $log->tanggal));
    }

    public function gagalTerbaru(): ?ReminderLog
    {
        return ReminderLog::query()->with('user')->where('status', 'gagal')
            ->where('tanggal', '>=', now('Asia/Jakarta')->subDays(7)->toDateString())->latest('updated_at')->first();
    }

    public function jumlahGagal(): int
    {
        return ReminderLog::query()->where('status', 'gagal')->where('tanggal', '>=', now('Asia/Jakarta')->subDays(7)->toDateString())->count();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pengaturan')->label('Pengaturan Pengingat')->icon(Heroicon::OutlinedCog6Tooth)->color('gray')->outlined()
                ->url(PengaturanPengingat::getUrl()),
        ];
    }

    public function kirimUlangGagalAction(): Action
    {
        return Action::make('kirimUlangGagal')->label('Kirim ulang yang gagal')->icon(Heroicon::OutlinedArrowRight)
            ->visible(fn () => $this->jumlahGagal() > 0)
            ->requiresConfirmation()->modalHeading('Kirim ulang semua yang gagal?')
            ->modalDescription(fn () => $this->jumlahGagal().' pengingat gagal dalam 7 hari terakhir akan dikirim ulang.')
            ->modalSubmitActionLabel('Kirim ulang')
            ->action(function () {
                $layanan = app(ReminderService::class);
                $hasil = ['ok' => 0, 'gagal' => 0];
                ReminderLog::query()->where('status', 'gagal')->where('tanggal', '>=', now('Asia/Jakarta')->subDays(7)->toDateString())
                    ->each(function (ReminderLog $log) use ($layanan, &$hasil) {
                        $hasil[$layanan->kirimUlang($log) ? 'ok' : 'gagal']++;
                    });
                Notification::make()->title($hasil['ok'].' terkirim, '.$hasil['gagal'].' masih gagal')
                    ->{$hasil['gagal'] ? 'warning' : 'success'}()->send();
            });
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ReminderLog::query()->with(['bill.lease.unit.property', 'bill.lease.penanggungJawab', 'bill.waClickLogs:id,bill_id,created_at', 'user']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('tanggal')->orderByDesc('id'))
            ->columns([
                TextColumn::make('waktu')->label('Waktu')->state(fn (ReminderLog $record) => Format::waktu($record->sent_at ?? $record->updated_at)),
                TextColumn::make('kamar')->label('Kamar')->state(fn (ReminderLog $record) => $record->bill->lease->unit->namaLengkap()),
                TextColumn::make('pj')->label('Penanggung jawab')->state(fn (ReminderLog $record) => $record->bill->lease->penanggungJawab?->nama)->wrap(),
                TextColumn::make('jatuh_tempo')->label('Jatuh tempo')->state(fn (ReminderLog $record) => Format::tanggal($record->bill->jatuh_tempo)),
                TextColumn::make('jenis')->label('Jenis')->state(fn (ReminderLog $record) => self::labelJenis($record)),
                TextColumn::make('user.nama')->label('Penerima'),
                TextColumn::make('kanal')->label('Kanal')->formatStateUsing(fn ($state) => ReminderLog::KANAL[$state] ?? $state),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => ReminderLog::STATUS[$state] ?? $state)
                    ->color(fn ($state) => ['terkirim' => 'success', 'gagal' => 'danger', 'terjadwal' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('error')->label('Alasan gagal')->placeholder('-')->limit(60)->wrap()
                    ->color(fn (ReminderLog $record) => $record->status === 'gagal' ? 'danger' : 'gray'),
                TextColumn::make('wa')->label('WA')->badge()
                    ->state(fn (ReminderLog $record) => self::waSudah($record) ? 'Sudah' : 'Belum')
                    ->color(fn ($state) => $state === 'Sudah' ? 'success' : 'gray'),
            ])
            ->filters([
                FilterPeriode::make('tanggal', 'Tanggal', '1b'),
                SelectFilter::make('jenis')->label('Jenis')->options(JadwalPengingat::LABEL),
                SelectFilter::make('properti')->label('Properti')->options(fn () => Property::query()->pluck('nama', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => $q->whereHas('bill.lease.unit', fn ($u) => $u->where('property_id', $v)))),
                SelectFilter::make('kanal')->label('Kanal')->options(ReminderLog::KANAL),
                SelectFilter::make('status')->label('Status')->options(ReminderLog::STATUS),
                TernaryFilter::make('wa')->label('Status WA')->trueLabel('Sudah diingatkan via WA')->falseLabel('Belum diingatkan via WA')
                    ->queries(
                        true: fn (Builder $query) => $query->whereExists(fn ($q) => $q->selectRaw('1')->from('wa_click_logs')->whereColumn('wa_click_logs.bill_id', 'reminder_logs.bill_id')
                            ->whereRaw("(wa_click_logs.created_at AT TIME ZONE 'Asia/Jakarta')::date >= reminder_logs.tanggal")),
                        false: fn (Builder $query) => $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('wa_click_logs')->whereColumn('wa_click_logs.bill_id', 'reminder_logs.bill_id')
                            ->whereRaw("(wa_click_logs.created_at AT TIME ZONE 'Asia/Jakarta')::date >= reminder_logs.tanggal")),
                    ),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                Action::make('lihat')->label('Lihat isi pesan')->icon(Heroicon::OutlinedEye)->iconButton()->color('gray')
                    ->modalHeading(fn (ReminderLog $record) => 'Isi pesan '.self::labelJenis($record).' ke '.$record->user->nama)
                    ->modalContent(fn (ReminderLog $record) => view('filament.pengingat.isi-pesan', ['log' => $record, 'isi' => self::isiPesan($record)]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('lg'),
                Action::make('kirimUlang')->label('Kirim ulang')->icon(Heroicon::OutlinedArrowRight)->iconButton()
                    ->visible(fn (ReminderLog $record) => $record->status === 'gagal')
                    ->requiresConfirmation()->modalHeading('Kirim ulang pengingat ini?')->modalSubmitActionLabel('Kirim ulang')
                    ->action(function (ReminderLog $record) {
                        $ok = app(ReminderService::class)->kirimUlang($record);
                        $record->refresh();
                        $ok ? Notification::make()->success()->title('Pengingat terkirim')->send()
                            : Notification::make()->danger()->title('Masih gagal')->body($record->error)->send();
                    }),
                Action::make('wa')->label('Ingatkan via WA')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->iconButton()->color('success')
                    ->visible(fn (ReminderLog $record) => in_array($record->bill->status, Bill::BELUM_LUNAS, true) && filled($record->bill->lease->penanggungJawab?->no_hp))
                    ->url(fn (ReminderLog $record) => route('tagihan.wa', $record->bill), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('Belum ada pengingat pada periode ini')
            ->emptyStateDescription('Pengingat dikirim otomatis setiap pagi pukul 08.00 WIB.');
    }
}
