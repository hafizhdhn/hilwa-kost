<?php

namespace App\Filament\Pages\Pengaturan;

use App\Exceptions\KonflikException;
use App\Models\Tenant;
use App\Services\ParameterService;
use App\Services\RetentionService;
use App\Support\Format;
use App\Support\Halaman;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;

/** P29 Privasi dan masa simpan (FR-16, FR-36, FR-56). */
class Privasi extends Page
{
    use HalamanPengaturan;
    use WithPagination;

    protected string $view = 'filament.pengaturan.privasi';

    protected static ?string $slug = 'pengaturan/privasi';

    protected static bool $shouldRegisterNavigation = false;

    /** Penghuni yang dipilih untuk ekspor atau hapus permanen. */
    public ?string $penghuni = null;

    public function menuPengaturan(): string
    {
        return 'privasi';
    }

    public function getSubheading(): ?string
    {
        return 'Aturan penyimpanan data pribadi penghuni.';
    }

    /** Penghuni yang sudah keluar dan masih punya data identitas. */
    private static function masihAdaData(Builder $q): Builder
    {
        return $q->whereDoesntHave('activeOccupancy')->whereNotNull('simpan_sampai')
            ->where(fn ($w) => $w->whereNotNull('nik_hash')->orWhereHas('documents', fn ($d) => $d->where('status', '!=', 'dihapus')));
    }

    /** @return LengthAwarePaginator<int, Tenant> */
    public function diperpanjang(): LengthAwarePaginator
    {
        return Halaman::bagi(self::masihAdaData(Tenant::query())->whereNotNull('alasan_perpanjang')->orderBy('simpan_sampai')->orderBy('id'), 'diperpanjang');
    }

    /** @return LengthAwarePaginator<int, Tenant> */
    public function akanDihapus(): LengthAwarePaginator
    {
        $hari = CarbonImmutable::today('Asia/Jakarta');

        return Halaman::bagi(self::masihAdaData(Tenant::query())
            ->whereDate('simpan_sampai', '<=', $hari->addDays(ParameterService::ambil(ParameterService::PERINGATAN_HAPUS))->toDateString())
            ->withCount(['documents' => fn ($d) => $d->where('status', '!=', 'dihapus')])
            ->orderBy('simpan_sampai')->orderBy('id'), 'dihapus');
    }

    /** @return array<int, string> */
    public function opsiPenghuni(): array
    {
        return Tenant::query()->where('nama', 'not like', 'Data dihapus (%')->orderBy('nama')->get(['id', 'nama', 'kode'])
            ->mapWithKeys(fn (Tenant $t) => [$t->id => $t->nama.' ('.$t->kode.')'])->all();
    }

    public function terpilih(): ?Tenant
    {
        return $this->penghuni ? Tenant::query()->find((int) $this->penghuni) : null;
    }

    public function perpanjangAction(): Action
    {
        return Action::make('perpanjang')->label('Perpanjang')->modalWidth('md')->modalSubmitActionLabel('Perpanjang')
            ->modalHeading(fn (array $arguments) => 'Perpanjang masa simpan '.Tenant::query()->find($arguments['id'] ?? 0)?->nama)
            ->modalDescription('Data identitas tetap disimpan sampai tanggal baru. Alasan dicatat di log aktivitas.')
            ->fillForm(function (array $arguments) {
                $t = Tenant::query()->findOrFail($arguments['id'] ?? 0);

                return ['sampai' => $t->simpan_sampai?->copy()->addYear()->toDateString(), 'alasan' => $t->alasan_perpanjang];
            })
            ->schema(fn (array $arguments) => [
                DatePicker::make('sampai')->label('Simpan sampai')->required()->native(false)->displayFormat('j M Y')->closeOnDateSelection()
                    ->minDate(fn () => Tenant::query()->find($arguments['id'] ?? 0)?->simpan_sampai?->copy()->addDay()->toDateString())
                    ->maxDate(CarbonImmutable::today('Asia/Jakarta')->addYears(5)->toDateString())
                    ->helperText('Paling lama 5 tahun dari hari ini.'),
                Textarea::make('alasan')->label('Alasan')->required()->rows(3)->maxLength(300)->placeholder('Contoh: masih ada tunggakan Rp350.000'),
            ])
            ->action(function (array $arguments, array $data) {
                $t = Tenant::query()->findOrFail($arguments['id'] ?? 0);
                Gate::authorize('update', $t);
                app(RetentionService::class)->perpanjang($t, CarbonImmutable::parse($data['sampai']), trim($data['alasan']), auth()->user());
                Notification::make()->success()->title('Masa simpan '.$t->nama.' diperpanjang sampai '.Format::tanggal($data['sampai']))->send();
            });
    }

    public function hapusPermanenAction(): Action
    {
        return Action::make('hapusPermanen')->label('Hapus permanen')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->disabled(fn () => ! $this->terpilih() || $this->terpilih()->isAktif())
            ->requiresConfirmation()->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalHeading(fn () => 'Hapus permanen data '.$this->terpilih()?->nama.'?')
            ->modalDescription('NIK, No. KK, kontak, alamat, foto, dan semua dokumen identitas dihapus permanen dan tidak bisa dikembalikan. Riwayat tinggal dan keuangan tetap ada dengan nama disamarkan.')
            ->modalSubmitActionLabel('Lanjut')
            ->action(function (Action $action) {
                $t = $this->terpilih();
                if (! $t) {
                    $action->cancel();
                }
                if ($t->isAktif()) {
                    Notification::make()->danger()->title('Penghuni masih tinggal')->body('Catat keluar terlebih dahulu sebelum menghapus data.')->send();
                    $action->cancel();
                }
                $this->replaceMountedAction('hapusPermanenKetik');
            });
    }

    public function hapusPermanenKetikAction(): Action
    {
        return Action::make('hapusPermanenKetik')->color('danger')->modalWidth('md')
            ->modalHeading('Konfirmasi terakhir')
            ->modalDescription(fn () => 'Ketik nama lengkap penghuni persis seperti ini: '.$this->terpilih()?->nama)
            ->schema([
                TextInput::make('nama')->label('Nama lengkap penghuni')->required()->autocomplete(false)
                    ->rule(fn () => function (string $attr, $value, $fail) {
                        if (trim((string) $value) !== $this->terpilih()?->nama) {
                            $fail('Nama tidak sama. Data tidak dihapus.');
                        }
                    }),
            ])
            ->modalSubmitActionLabel('Hapus permanen')
            ->action(function () {
                $t = $this->terpilih();
                abort_unless($t, 404);
                Gate::authorize('update', $t);
                try {
                    app(RetentionService::class)->hapusPermanen($t, auth()->user());
                } catch (KonflikException $e) {
                    Notification::make()->danger()->title('Tidak bisa dihapus')->body($e->getMessage())->send();

                    return;
                }
                $this->penghuni = null;
                Notification::make()->success()->title('Data pribadi penghuni dihapus permanen')->send();
            });
    }

    protected function getViewData(): array
    {
        return [
            'tahun' => ParameterService::ambil(ParameterService::MASA_SIMPAN),
            'peringatan' => ParameterService::ambil(ParameterService::PERINGATAN_HAPUS),
            'diperpanjang' => $this->diperpanjang(),
            'akanDihapus' => $this->akanDihapus(),
            'opsi' => $this->opsiPenghuni(),
            'pilih' => $this->terpilih(),
        ];
    }
}
