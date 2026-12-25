<?php

namespace App\Filament\Pages\Laporan;

use App\Exports\ExportKustom;
use App\Http\Controllers\LaporanController;
use App\Models\ExportTemplate;
use App\Support\Halaman;
use App\Support\Periode;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** P20 Export Kustom (FR-44 kolom dan urutan, FR-45 template, FR-46 ZIP bukti). */
class ExportKustomPage extends Page
{
    use FilterLaporan;
    use WithPagination;

    protected string $view = 'filament.laporan.kustom';

    protected static ?string $slug = 'laporan/kustom';

    protected static ?string $title = 'Export Kustom';

    protected static bool $shouldRegisterNavigation = false;

    /** Urutan semua kolom; yang dicentang ada di $dipilih. */
    public array $urutan = [];

    public array $dipilih = [];

    public string $kelompok = 'tanpa';

    public array $sumber = ['pemasukan', 'pengeluaran'];

    public bool $sheetRingkasan = true;

    public bool $sheetTunggakan = false;

    public bool $hyperlink = true;

    public string $namaTemplate = '';

    /** Dari Riwayat Export: buka langsung modal ZIP bukti. */
    #[Url]
    public ?string $zip = null;

    public function mount(): void
    {
        $this->urutan = array_keys(ExportKustom::KOLOM);
        $this->dipilih = ExportKustom::KOLOM_BAWAAN;
        $kolom = request()->query('kolom');
        if (is_array($kolom)) {
            $this->terapkan(['kolom' => $kolom, 'kelompok' => request()->query('kelompok'), 'sumber' => request()->query('sumber'),
                'sheet_ringkasan' => request()->boolean('sheet_ringkasan', true), 'hyperlink' => request()->boolean('hyperlink', true),
                'sheet_tunggakan' => request()->boolean('sheet_tunggakan')]);
        }
        if ($this->zip) {
            $this->zip = null;
            $this->defaultAction = 'zipBukti';
        }
    }

    public function getSubheading(): ?string
    {
        return 'Pilih kolom, urutan, dan pengelompokan sendiri.';
    }

    public function getBreadcrumbs(): array
    {
        return [Laporan::getUrl() => 'Laporan', 'Export Kustom'];
    }

    /** @return array<string, mixed> */
    public function atur(): array
    {
        return ExportKustom::normalisasi([
            'kolom' => array_values(array_filter($this->urutan, fn ($k) => in_array($k, $this->dipilih, true))),
            'kelompok' => $this->kelompok,
            'sumber' => $this->sumber,
            'sheet_ringkasan' => $this->sheetRingkasan,
            'sheet_tunggakan' => $this->sheetTunggakan,
            'hyperlink' => $this->hyperlink,
            'filter' => $this->filter(),
        ]);
    }

    /** Parameter unduhan, sama persis dengan yang dibaca LaporanController::aturKustom. */
    public function kueriUnduh(): array
    {
        $a = $this->atur();

        return $this->kueri() + [
            'kolom' => $a['kolom'], 'kelompok' => $a['kelompok'], 'sumber' => $a['sumber'],
            'sheet_ringkasan' => (int) $a['sheet_ringkasan'], 'sheet_tunggakan' => (int) $a['sheet_tunggakan'], 'hyperlink' => (int) $a['hyperlink'],
        ];
    }

    public function urutkan(array $kunci): void
    {
        $sah = array_keys(ExportKustom::KOLOM);
        $baru = array_values(array_unique(array_intersect($kunci, $sah)));
        $this->urutan = array_merge($baru, array_values(array_diff($sah, $baru)));
    }

    public function geser(string $kunci, int $arah): void
    {
        $i = array_search($kunci, $this->urutan, true);
        if ($i === false) {
            return;
        }
        $langkah = $arah < 0 ? -1 : 1;
        $j = $i + $langkah;
        // Kolom yang dicentang melompati kolom yang tidak dicentang, supaya urutan di file langsung berubah.
        if (in_array($kunci, $this->dipilih, true)) {
            while (isset($this->urutan[$j]) && ! in_array($this->urutan[$j], $this->dipilih, true)) {
                $j += $langkah;
            }
        }
        if (isset($this->urutan[$j])) {
            $item = array_splice($this->urutan, $i, 1);
            array_splice($this->urutan, $j, 0, $item);
        }
    }

    public function updatedDipilih(): void
    {
        // Jumlah selalu ikut supaya subtotal dan total bisa dihitung.
        if (! in_array('jumlah', $this->dipilih, true)) {
            $this->dipilih[] = 'jumlah';
        }
    }

    public function updatedSumber(): void
    {
        $this->sumber = array_values(array_intersect(array_keys(ExportKustom::SUMBER), $this->sumber)) ?: ['pemasukan', 'pengeluaran'];
    }

    /** Mengisi halaman dari template atau riwayat. Periode aksi cepat dihitung ulang dari hari ini (FR-45). */
    private function terapkan(array $atur): void
    {
        $a = ExportKustom::normalisasi($atur);
        $this->dipilih = $a['kolom'];
        $this->urutan = array_merge($a['kolom'], array_values(array_diff(array_keys(ExportKustom::KOLOM), $a['kolom'])));
        $this->kelompok = $a['kelompok'];
        $this->sumber = $a['sumber'];
        $this->sheetRingkasan = $a['sheet_ringkasan'];
        $this->sheetTunggakan = $a['sheet_tunggakan'];
        $this->hyperlink = $a['hyperlink'];
    }

    public function pakaiTemplate(int $id): void
    {
        $t = ExportTemplate::query()->where('user_id', auth()->id())->findOrFail($id);
        $atur = (array) $t->pengaturan;
        $this->terapkan($atur);
        $f = ExportKustom::normalisasi($atur)['filter'];
        $this->property_id = isset($f['property_id']) ? (string) $f['property_id'] : null;
        $this->jenis = $f['jenis'] ?? null;
        $this->category_id = isset($f['category_id']) ? (string) $f['category_id'] : null;
        $this->unit_id = isset($f['unit_id']) ? (string) $f['unit_id'] : null;
        $periode = (array) ($atur['periode'] ?? []);
        if (isset(Periode::AKSI_CEPAT[$periode['cepat'] ?? ''])) {
            $this->pilihCepat($periode['cepat']);
        } elseif (! empty($periode['dari']) && ! empty($periode['sampai'])) {
            $this->cepat = '';
            $this->dari = $periode['dari'];
            $this->sampai = $periode['sampai'];
            $this->periode();
        }
        Notification::make()->success()->title('Template '.$t->nama.' dipakai')->send();
    }

    public function simpanTemplate(): void
    {
        $nama = trim($this->namaTemplate);
        $this->validate(['namaTemplate' => ['required', 'string', 'max:80']], [], ['namaTemplate' => 'nama template']);
        $p = $this->periode();
        ExportTemplate::query()->updateOrCreate(
            ['user_id' => auth()->id(), 'nama' => $nama],
            ['pengaturan' => $this->atur() + ['periode' => $this->cepat !== '' ? ['cepat' => $this->cepat] : ['dari' => $p->dari->toDateString(), 'sampai' => $p->sampai->toDateString()]]],
        );
        $this->namaTemplate = '';
        Notification::make()->success()->title('Template '.$nama.' tersimpan')->send();
    }

    public function ubahNamaTemplateAction(): Action
    {
        return Action::make('ubahNamaTemplate')->label('Ganti nama')->modalHeading('Ganti nama template')->modalWidth('md')->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (array $arguments) => ['nama' => ExportTemplate::query()->where('user_id', auth()->id())->find($arguments['id'] ?? 0)?->nama])
            ->schema([TextInput::make('nama')->label('Nama template')->required()->maxLength(80)])
            ->action(function (array $arguments, array $data) {
                ExportTemplate::query()->where('user_id', auth()->id())->findOrFail($arguments['id'] ?? 0)->update(['nama' => trim($data['nama'])]);
                Notification::make()->success()->title('Nama template diganti')->send();
            });
    }

    public function hapusTemplateAction(): Action
    {
        return Action::make('hapusTemplate')->label('Hapus')->color('danger')->requiresConfirmation()
            ->modalHeading('Hapus template?')->modalDescription('Template dihapus. File yang sudah diunduh tidak terpengaruh.')->modalSubmitActionLabel('Hapus')
            ->action(function (array $arguments) {
                ExportTemplate::query()->where('user_id', auth()->id())->whereKey($arguments['id'] ?? 0)->delete();
                Notification::make()->success()->title('Template dihapus')->send();
            });
    }

    /** FR-46: ZIP bukti ber-password. Password tampil sekali di sini, tautan berlaku 5 menit. */
    public function zipBuktiAction(): Action
    {
        return Action::make('zipBukti')->label('Unduh ZIP bukti')->icon(Heroicon::OutlinedArchiveBox)->color('gray')->outlined()
            ->modalHeading('Unduh ZIP bukti')->modalWidth('lg')
            ->modalDescription(fn () => 'Semua foto bukti periode '.$this->periode()->label().', '.mb_strtolower($this->labelFilter()).'. File ZIP dikunci password AES-256.')
            ->modalSubmitActionLabel('Buat ZIP')
            ->action(function (Action $action) {
                $z = LaporanController::siapkanZip($this->periode(), $this->filter());
                $this->replaceMountedAction('zipSiap', ['url' => $z['url'], 'sandi' => $z['sandi']]);
            });
    }

    public function zipSiapAction(): Action
    {
        return Action::make('zipSiap')->modalHeading('ZIP siap diunduh')->modalWidth('lg')
            ->schema(fn (array $arguments) => [
                Html::make(new HtmlString(view('filament.laporan.zip-siap', ['sandi' => $arguments['sandi'] ?? '', 'url' => $arguments['url'] ?? ''])->render())),
            ])
            ->modalSubmitAction(false)->modalCancelActionLabel('Tutup');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('simpan')->label('Simpan sebagai template')->color('gray')->outlined()
                ->modalHeading('Simpan sebagai template')->modalWidth('md')->modalSubmitActionLabel('Simpan')
                ->modalDescription('Template menyimpan filter, kolom, urutan, dan pengelompokan. Periode aksi cepat dihitung ulang saat dipakai.')
                ->schema([TextInput::make('nama')->label('Nama template')->required()->maxLength(80)->placeholder('Contoh: Bulanan untuk Mamah')])
                ->action(function (array $data) {
                    $this->namaTemplate = $data['nama'];
                    $this->simpanTemplate();
                }),
            Action::make('unduh')->label('Unduh Excel')->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn () => route('laporan.kustom', $this->kueriUnduh())),
        ];
    }

    protected function getViewData(): array
    {
        $a = $this->atur();

        return [
            'o' => $this->opsiFilter(),
            'a' => $a,
            'pratinjau' => app(ExportKustom::class)->pratinjau($this->periode(), $a),
            'template' => Halaman::bagi(ExportTemplate::query()->where('user_id', auth()->id())->latest('updated_at')->orderByDesc('id'), 'template'),
        ];
    }
}
