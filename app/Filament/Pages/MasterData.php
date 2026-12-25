<?php

namespace App\Filament\Pages;

use App\Filament\Support\AksiSewa;
use App\Filament\Support\Jalankan;
use App\Models\Facility;
use App\Models\Property;
use App\Models\Reason;
use App\Models\Service;
use App\Models\Unit;
use App\Models\UnitType;
use App\Services\HargaService;
use App\Services\MasterDataService;
use App\Support\Format;
use App\Support\Halaman;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** P32 Master Data: harga kamar, layanan tambahan, fasilitas, dan alasan (FR-69 sampai FR-71, FR-75). */
class MasterData extends Page
{
    use WithPagination;

    protected string $view = 'filament.sistem.master-data';

    protected static ?string $slug = 'master-data';

    protected static ?string $title = 'Master Data';

    protected static ?string $navigationLabel = 'Master Data';

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?int $navigationSort = 3;

    public const TAB = ['harga' => 'Harga Kamar', 'layanan' => 'Layanan Tambahan', 'fasilitas' => 'Fasilitas', 'alasan' => 'Alasan Pindah & Keluar'];

    private const KELAS = ['tipe' => UnitType::class, 'layanan' => Service::class, 'fasilitas' => Facility::class, 'alasan' => Reason::class];

    #[Url]
    public string $tab = 'harga';

    #[Url]
    public ?int $tipe = null;

    #[Url]
    public ?int $layanan = null;

    public string $cari = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isPengurus();
    }

    public function mount(): void
    {
        if (! isset(self::TAB[$this->tab])) {
            $this->tab = 'harga';
        }
    }

    public function getSubheading(): ?string
    {
        return 'Daftar pilihan dan harga yang dipakai saat mengisi data. Setiap perubahan harga tercatat.';
    }

    public function pindahTab(string $tab): void
    {
        abort_unless(isset(self::TAB[$tab]), 404);
        $this->tab = $tab;
        $this->cari = '';
        $this->resetPage('daftar');
    }

    public function pilih(string $jenis, int $id): void
    {
        abort_unless(in_array($jenis, ['tipe', 'layanan'], true), 404);
        $this->{$jenis} = $id;
        $this->resetPage('kamar');
    }

    public function updatedCari(): void
    {
        $this->resetPage('daftar');
    }

    private function tipeTerpilih(): UnitType
    {
        return UnitType::query()->with('riwayatHarga.pengubah')->find($this->tipe) ?? UnitType::query()->with('riwayatHarga.pengubah')->orderBy('id')->firstOrFail();
    }

    private function layananTerpilih(): Service
    {
        return Service::query()->with('riwayatHarga.pengubah')->find($this->layanan) ?? Service::query()->with('riwayatHarga.pengubah')->orderBy('id')->firstOrFail();
    }

    public static function satuan(string $jenisProperti): string
    {
        return $jenisProperti === Property::KONTRAKAN ? 'per tahun' : 'per bulan';
    }

    private static function uang(string $nama, string $label, int $min = 0): TextInput
    {
        return TextInput::make($nama)->label($label)->required()->integer()->prefix('Rp')->minValue($min)->maxValue(HargaService::MAKS_HARGA);
    }

    private static function berlaku(): DatePicker
    {
        $hari = CarbonImmutable::today('Asia/Jakarta');

        return DatePicker::make('berlaku')->label('Berlaku mulai')->required()->native(false)->displayFormat('j M Y')->closeOnDateSelection()->live()
            ->default($hari->toDateString())->minDate($hari->toDateString())->maxDate($hari->addYear()->toDateString());
    }

    private static function tanggal(mixed $nilai): CarbonImmutable
    {
        return CarbonImmutable::parse($nilai, 'Asia/Jakarta')->startOfDay();
    }

    private function aksi(string $nama, string $label): Action
    {
        return Action::make($nama)->label($label)->authorize(fn () => auth()->user()?->isPengurus());
    }

    private static function sukses(string $judul): void
    {
        Notification::make()->title($judul)->success()->send();
    }

    // Harga kamar

    public function ubahHargaAction(): Action
    {
        return $this->aksi('ubahHarga', 'Ubah harga')->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading('Ubah Harga')->modalDescription(fn () => $this->tipeTerpilih()->nama)
            ->modalWidth('lg')->modalSubmitActionLabel('Simpan harga')
            ->schema(function () {
                $t = $this->tipeTerpilih();
                $hari = CarbonImmutable::today('Asia/Jakarta');
                $berdua = $t->jenis_properti === Property::KOST && $t->kapasitas > 1;
                $sekarang = [$t->hargaPada($hari), $t->hargaPada($hari, 2)];

                return [
                    Html::make(AksiSewa::daftar($sekarang[0] === $sekarang[1]
                        ? ['Harga sekarang' => Format::rupiah($sekarang[0]).' '.self::satuan($t->jenis_properti)]
                        : ['Harga sendiri sekarang' => Format::rupiah($sekarang[0]).' '.self::satuan($t->jenis_properti), 'Harga berdua sekarang' => Format::rupiah($sekarang[1]).' '.self::satuan($t->jenis_properti)])),
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        self::uang('harga', $berdua ? 'Harga baru, 1 orang' : 'Harga baru', 1)->default($sekarang[0]),
                        ...($berdua ? [self::uang('berdua', 'Harga baru, 2 orang', 1)->default($sekarang[1])] : []),
                        self::berlaku(),
                    ]),
                    Callout::make(fn () => app(HargaService::class)->sewaYangIkut($t)->count().' sewa aktif ikut harga baru')->info()
                        ->description(fn (Get $get) => $this->dampakHarga($t, $get('berlaku'))),
                ];
            })
            ->action(function (array $data) {
                Jalankan::aman(fn () => app(HargaService::class)->ubahHargaTipe($this->tipeTerpilih(), (int) $data['harga'], isset($data['berdua']) ? (int) $data['berdua'] : null, self::tanggal($data['berlaku']), auth()->user()));
                self::sukses('Harga disimpan');
            });
    }

    private function dampakHarga(UnitType $t, mixed $berlaku): string
    {
        $kosong = $t->units()->where('aktif', true)->whereNull('harga_khusus')->whereDoesntHave('activeLease')->orderBy('nomor')->pluck('nomor');
        $mulai = $berlaku && self::tanggal($berlaku)->isFuture() ? 'Berlaku untuk tagihan dengan periode mulai '.Format::tanggal($berlaku).'.' : 'Berlaku mulai tagihan berikutnya.';

        return $mulai.' Tagihan yang sudah dibuat tidak berubah.'.($kosong->isEmpty() ? '' : ' Kamar kosong '.$kosong->take(6)->implode(', ').($kosong->count() > 6 ? ' dan '.($kosong->count() - 6).' lainnya' : '').' langsung ikut.')
            .' Sewa dengan harga khusus tidak ikut.';
    }

    public function riwayatHargaAction(): Action
    {
        return $this->aksi('riwayatHarga', 'Riwayat harga')->icon(Heroicon::OutlinedClock)->outlined()->color('gray')
            ->modalHeading('Riwayat Harga')->modalDescription(fn () => $this->tipeTerpilih()->nama)->modalWidth('2xl')
            ->modalContent(fn () => view('filament.sistem.riwayat-harga', ['induk' => $t = $this->tipeTerpilih(), 'satuan' => self::satuan($t->jenis_properti)]))
            ->modalSubmitAction(false)->modalCancelActionLabel('Tutup');
    }

    public function tambahTipeAction(): Action
    {
        return $this->aksi('tambahTipe', 'Tambah tipe')->icon(Heroicon::OutlinedPlus)->outlined()
            ->modalHeading('Tambah Tipe Kamar')->modalDescription('Dipakai sebagai harga awal saat menambah kamar.')
            ->modalWidth('lg')->modalSubmitActionLabel('Simpan tipe')
            ->schema([
                TextInput::make('nama')->label('Nama tipe')->required()->maxLength(60),
                self::jenisProperti(),
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('kapasitas')->label('Kapasitas')->required()->integer()->minValue(1)->maxValue(10)->default(1)->suffix('orang')->live(onBlur: true),
                    self::uang('harga_default', 'Harga', 1),
                    TextInput::make('harga_berdua')->label('Harga jika berdua')->integer()->prefix('Rp')->minValue(1)->maxValue(HargaService::MAKS_HARGA)
                        ->helperText('Kosongkan kalau harganya sama.')
                        ->visible(fn (Get $get) => $get('jenis_properti') === Property::KOST && (int) $get('kapasitas') > 1),
                ]),
            ])
            ->action(function (array $data) {
                $t = Jalankan::aman(function () use ($data) {
                    $data['nama'] = app(MasterDataService::class)->namaBaru(UnitType::class, $data['nama']);

                    return app(HargaService::class)->buatTipe($data, auth()->user());
                });
                $this->tipe = $t->id;
                self::sukses('Tipe kamar ditambahkan');
            });
    }

    private static function jenisProperti(): Radio
    {
        return Radio::make('jenis_properti')->label('Berlaku untuk')->required()->inline()->inlineLabel(false)->live()
            ->options([Property::KOST => 'Kost, sewa bulanan', Property::KONTRAKAN => 'Kontrakan, sewa tahunan'])->default(Property::KOST);
    }

    // Layanan tambahan

    /** @return list<Component> */
    private static function kolomBiaya(array $awal = []): array
    {
        return [
            Grid::make(['default' => 1, 'sm' => 3])->schema([
                self::uang('biaya_periode', 'Biaya tiap bulan')->default($awal['biaya_periode'] ?? null)->live(onBlur: true),
                self::uang('deposit', 'Deposit')->default($awal['deposit'] ?? 0)->live(onBlur: true),
                self::uang('biaya_awal', 'Pemasangan')->default($awal['biaya_awal'] ?? 0)->live(onBlur: true),
            ]),
            Html::make(fn (Get $get) => AksiSewa::daftar([
                'Tambahan bulan pertama' => Format::rupiah((int) $get('biaya_periode') + (int) $get('deposit') + (int) $get('biaya_awal')),
                'Tambahan bulan berikutnya' => Format::rupiah((int) $get('biaya_periode')),
            ])),
        ];
    }

    public function ubahBiayaAction(): Action
    {
        return $this->aksi('ubahBiaya', 'Ubah biaya')->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(fn () => 'Ubah Biaya '.$this->layananTerpilih()->nama)
            ->modalDescription(fn () => app(HargaService::class)->sewaPemakaiLayanan($this->layananTerpilih())->count().' sewa aktif memakai layanan ini')
            ->modalWidth('xl')->modalSubmitActionLabel('Simpan biaya')
            ->schema(fn () => [
                ...self::kolomBiaya($this->layananTerpilih()->biayaPada(CarbonImmutable::today('Asia/Jakarta'))),
                self::berlaku(),
                Callout::make('Penyewa yang sekarang ikut biaya bulanan baru mulai tagihan berikutnya')->info()->description('Tagihan yang sudah dibuat, deposit, dan pemasangan yang sudah dibayar tidak berubah.'),
            ])
            ->action(function (array $data) {
                Jalankan::aman(fn () => app(HargaService::class)->ubahBiayaLayanan($this->layananTerpilih(), array_map(intval(...), Arr::only($data, ['biaya_periode', 'biaya_awal', 'deposit'])), self::tanggal($data['berlaku']), auth()->user()));
                self::sukses('Biaya disimpan');
            });
    }

    public function riwayatBiayaAction(): Action
    {
        return $this->aksi('riwayatBiaya', 'Riwayat biaya')->icon(Heroicon::OutlinedClock)->outlined()->color('gray')
            ->modalHeading('Riwayat Biaya')->modalDescription(fn () => $this->layananTerpilih()->nama)->modalWidth('2xl')
            ->modalContent(fn () => view('filament.sistem.riwayat-harga', ['induk' => $this->layananTerpilih(), 'satuan' => 'per bulan']))
            ->modalSubmitAction(false)->modalCancelActionLabel('Tutup');
    }

    public function tambahLayananAction(): Action
    {
        return $this->aksi('tambahLayanan', 'Tambah layanan')->icon(Heroicon::OutlinedPlus)->outlined()
            ->modalHeading('Tambah Layanan')->modalDescription('Muncul sebagai pilihan saat mengisi sewa.')
            ->modalWidth('xl')->modalSubmitActionLabel('Simpan layanan')
            ->schema(fn () => [TextInput::make('nama')->label('Nama layanan')->required()->maxLength(60), ...self::kolomBiaya()])
            ->action(function (array $data) {
                $l = Jalankan::aman(function () use ($data) {
                    $data['nama'] = app(MasterDataService::class)->namaBaru(Service::class, $data['nama']);

                    return app(HargaService::class)->buatLayanan($data + ['jenis_properti' => Property::KOST], auth()->user());
                });
                $this->layanan = $l->id;
                self::sukses('Layanan ditambahkan');
            });
    }

    // Item bernama: tambah, ganti nama, nonaktifkan, hapus

    private static function item(array $a): UnitType|Service|Facility|Reason
    {
        $kelas = self::KELAS[$a['kelas'] ?? ''] ?? abort(404);

        return $kelas::query()->findOrFail($a['id'] ?? 0);
    }

    public function tambahItemAction(): Action
    {
        return $this->aksi('tambahItem', 'Tambah')->icon(Heroicon::OutlinedPlus)->outlined()->size('sm')
            ->modalHeading(fn (array $arguments) => $arguments['kelas'] === 'fasilitas' ? 'Tambah Fasilitas' : 'Tambah Alasan')
            ->modalDescription(fn (array $arguments) => ['fasilitas' => 'Muncul sebagai pilihan di data kamar.', Reason::PINDAH => 'Pilihan saat memindahkan penghuni.', Reason::KELUAR => 'Pilihan saat penghuni keluar.'][$arguments['jenis'] ?? 'fasilitas'])
            ->modalWidth('md')->modalSubmitActionLabel('Simpan')
            ->schema([TextInput::make('nama')->label('Nama')->required()->maxLength(60)])
            ->action(function (array $data, array $arguments) {
                abort_unless(in_array($arguments['kelas'], ['fasilitas', 'alasan'], true), 404);
                Jalankan::aman(fn () => app(MasterDataService::class)->tambah(self::KELAS[$arguments['kelas']], $data + ['jenis' => $arguments['jenis'] ?? null]));
                self::sukses($data['nama'].' ditambahkan');
            });
    }

    public function gantiNamaAction(): Action
    {
        return $this->aksi('gantiNama', 'Ganti nama')->iconButton()->icon(Heroicon::OutlinedPencilSquare)->color('gray')->tooltip('Ganti nama')
            ->modalHeading('Ganti Nama')->modalDescription('Data yang sudah memakai pilihan ini ikut menampilkan nama baru.')
            ->modalWidth('md')->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (array $arguments) => ['nama' => self::item($arguments)->nama])
            ->schema([TextInput::make('nama')->label('Nama')->required()->maxLength(60)])
            ->action(function (array $data, array $arguments) {
                Jalankan::aman(fn () => app(MasterDataService::class)->gantiNama(self::item($arguments), $data['nama']));
                self::sukses('Nama disimpan');
            });
    }

    public function aktifkanAction(): Action
    {
        return $this->aksi('aktifkan', 'Aktifkan')->link()->size('sm')
            ->action(function (array $arguments) {
                $item = self::item($arguments);
                Jalankan::aman(fn () => app(MasterDataService::class)->aturAktif($item, true));
                self::sukses($item->nama.' aktif lagi');
            });
    }

    /** Item yang sudah dipakai hanya bisa dinonaktifkan, yang belum dipakai dihapus. */
    public function hapusAction(): Action
    {
        $dipakai = fn (array $a) => self::item($a)->sudahDipakai();

        return $this->aksi('hapus', 'Hapus')->iconButton()->icon(Heroicon::OutlinedTrash)->color('gray')->tooltip('Hapus atau nonaktifkan')
            ->requiresConfirmation()->color('danger')
            ->modalHeading(fn (array $arguments) => ($dipakai($arguments) ? 'Nonaktifkan ' : 'Hapus ').self::item($arguments)->nama.'?')
            ->modalDescription(fn (array $arguments) => $dipakai($arguments) ? 'Sudah pernah dipakai, jadi hanya bisa dinonaktifkan. Data lama tetap menampilkannya, dan pilihan ini bisa diaktifkan lagi.' : 'Belum pernah dipakai, jadi bisa dihapus permanen.')
            ->modalSubmitActionLabel(fn (array $arguments) => $dipakai($arguments) ? 'Nonaktifkan' : 'Hapus')
            ->action(function (array $arguments) use ($dipakai) {
                $item = self::item($arguments);
                $nonaktif = $dipakai($arguments);
                Jalankan::aman(fn () => $nonaktif ? app(MasterDataService::class)->aturAktif($item, false) : app(MasterDataService::class)->hapus($item));
                self::sukses($item->nama.($nonaktif ? ' dinonaktifkan' : ' dihapus'));
            });
    }

    protected function getViewData(): array
    {
        $hari = CarbonImmutable::today('Asia/Jakarta');
        $cocok = fn ($q) => $q->when(trim($this->cari) !== '', fn ($w) => $w->where('nama', 'ilike', '%'.addcslashes(trim($this->cari), '%_\\').'%'));

        return match ($this->tab) {
            'layanan' => $this->dataLayanan($hari, $cocok),
            'fasilitas' => ['fasilitas' => Halaman::bagi($cocok(Facility::query())->withCount('units')->orderByDesc('aktif')->orderBy('nama')->orderBy('id'), 'daftar')],
            'alasan' => ['alasan' => collect([Reason::PINDAH, Reason::KELUAR])->mapWithKeys(fn ($j) => [$j => Halaman::bagi(Reason::query()->where('jenis', $j)->orderBy('sistem')->orderByDesc('aktif')->orderBy('id'), 'alasan-'.$j)])],
            default => $this->dataHarga($hari, $cocok),
        };
    }

    private function dataHarga(CarbonImmutable $hari, \Closure $cocok): array
    {
        $t = $this->tipeTerpilih();
        $kamar = Unit::query()->with('activeOccupancies.tenant', 'activeLease', 'property', 'type.riwayatHarga')->where('unit_type_id', $t->id)->where('aktif', true);

        return [
            'hari' => $hari, 't' => $t,
            'daftar' => Halaman::bagi($cocok(UnitType::query())->with('riwayatHarga')->withCount(['units' => fn ($q) => $q->where('aktif', true)])->orderByDesc('aktif')->orderBy('id'), 'daftar'),
            'jumlahKamar' => Unit::query()->aktif()->count(),
            'kamar' => Halaman::bagi($kamar->orderBy('nomor')->orderBy('id'), 'kamar'),
            'properti' => Property::query()->where('jenis', $t->jenis_properti)->orderBy('id')->pluck('nama')->implode(', '),
        ];
    }

    private function dataLayanan(CarbonImmutable $hari, \Closure $cocok): array
    {
        $l = $this->layananTerpilih();
        $biaya = $l->biayaPada($hari);
        $kamar = UnitType::sistem(UnitType::NON_AC)->hargaPada($hari);

        return [
            'hari' => $hari, 'l' => $l, 'biaya' => $biaya,
            'daftar' => Halaman::bagi($cocok(Service::query())->with('riwayatHarga')->orderByDesc('aktif')->orderBy('id'), 'daftar'),
            'jumlahAktif' => Service::query()->aktif()->count(),
            'terakhir' => $l->riwayatHarga->first(),
            'pertama' => array_values(array_filter([
                ['nama' => 'Sewa kamar', 'jumlah' => $kamar], ['nama' => $l->namaKomponen('layanan'), 'jumlah' => $biaya['biaya_periode']],
                ['nama' => $l->namaKomponen('deposit'), 'jumlah' => $biaya['deposit']], ['nama' => $l->namaKomponen('biaya_awal'), 'jumlah' => $biaya['biaya_awal']],
            ], fn ($b) => $b['jumlah'] > 0)),
            'berikutnya' => [['nama' => 'Sewa kamar', 'jumlah' => $kamar], ['nama' => $l->namaKomponen('layanan'), 'jumlah' => $biaya['biaya_periode']]],
        ];
    }
}
