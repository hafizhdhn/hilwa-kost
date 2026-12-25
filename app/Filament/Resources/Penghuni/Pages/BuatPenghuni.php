<?php

namespace App\Filament\Resources\Penghuni\Pages;

use App\Exceptions\KonflikException;
use App\Filament\Resources\Penghuni\PenghuniResource;
use App\Filament\Resources\Penghuni\Schemas\DataDiri;
use App\Filament\Support\AksiSewa;
use App\Filament\Support\Unggah;
use App\Models\AccountLink;
use App\Models\DocumentType;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\Vehicle;
use App\Services\AkunPenghuniService;
use App\Services\BillingService;
use App\Services\HargaService;
use App\Services\ParameterService;
use App\Services\TenancyService;
use App\Support\Format;
use App\Support\JadwalPengingat;
use App\Support\JadwalTagihan;
use App\Support\NomorWa;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** P06 Tambah penghuni 4 langkah (FR-10 sampai FR-13, FR-16, FR-17, FR-19, FR-20). Draf tersimpan otomatis di sesi. */
class BuatPenghuni extends CreateRecord
{
    use CreateRecord\Concerns\HasWizard;

    protected static string $resource = PenghuniResource::class;

    protected static ?string $title = 'Tambah penghuni';

    private const DRAF = 'draf_penghuni';

    /** Kolom yang tidak ikut disimpan sebagai draf (berkas dan data sensitif). */
    private const BUKAN_DRAF = ['foto_baru', 'nik', 'no_kk', 'dokumen'];

    public function mount(): void
    {
        parent::mount();
        $awal = [];
        if ($kamar = request()->integer('kamar')) {
            $awal['unit_id'] = $kamar;
            $this->isiDariKamar($kamar, $awal);
        }
        if ($draf = session(self::DRAF)) {
            $awal = array_replace_recursive($draf, $awal);
            Notification::make()->title('Draf sebelumnya dipulihkan')->body('NIK, No. KK, dan berkas tidak disimpan di draf, isi ulang bila perlu.')->info()->send();
        }
        if ($awal) {
            $this->form->fill(array_replace_recursive($this->form->getRawState(), $awal));
        }
    }

    public function updated(string $nama): void
    {
        if (str_starts_with($nama, 'data.')) {
            session([self::DRAF => Arr::except($this->data ?? [], self::BUKAN_DRAF)]);
        }
    }

    private function isiDariKamar(?int $unitId, array &$data): void
    {
        $u = $unitId ? Unit::query()->with('property')->find($unitId) : null;
        if ($u) {
            $data['harga'] = $u->hargaPada();
            $data['ac'] = $u->status_ac === 'sewaan' ? 'sewa' : null;
        }
    }

    public function getSteps(): array
    {
        return [
            Step::make('Data diri')->icon('heroicon-o-user')->columns(2)->schema([
                Hidden::make('pakai_data_lama_id'),
                Callout::make('NIK sudah terdaftar')
                    ->description(fn (Get $get) => ($lama = $this->cariLama($get('nik'))) ? 'NIK ini milik '.$lama->nama.' ('.$lama->kode.')'.($lama->isAktif() ? ', yang masih tinggal di '.$lama->activeOccupancy->unit->namaLengkap().'. Catat keluar dulu sebelum mendaftar ulang.' : '. Pakai data lama supaya riwayatnya tersambung.') : null)
                    ->warning()->columnSpanFull()
                    ->visible(fn (Get $get) => (bool) $this->cariLama($get('nik')) && (int) $get('pakai_data_lama_id') !== $this->cariLama($get('nik'))?->id)
                    ->actions([
                        Action::make('pakaiLama')->label('Pakai data lama')
                            ->visible(fn (Get $get) => ! $this->cariLama($get('nik'))?->isAktif())
                            ->action(function (Get $get, Set $set) {
                                $lama = $this->cariLama($get('nik'));
                                $set('pakai_data_lama_id', $lama->id);
                                foreach (['nama', 'tempat_lahir', 'jenis_kelamin', 'pekerjaan', 'alamat_asal'] as $k) {
                                    $set($k, $lama->{$k});
                                }
                                $set('tanggal_lahir', $lama->tanggal_lahir?->toDateString());
                                $set('no_hp', Format::hpLokal($lama->no_hp));
                                $set('no_kk', $lama->no_kk);
                                $set('kontak_darurat', $lama->kontak_darurat ?? []);
                            }),
                    ]),
                ...DataDiri::komponen(),
                DataDiri::kendaraan(),
            ]),
            Step::make('Dokumen')->icon('heroicon-o-identification')->schema(fn () => [
                Text::make('KTP wajib, dokumen lain opsional. Berkas dienkripsi dan hanya bisa dibuka Pengurus dan Pemilik lewat penampil aman.'),
                Grid::make(['md' => 2])->schema(
                    DocumentType::query()->where('aktif', true)->orderBy('urutan')->orderBy('id')->get()
                        ->map(fn (DocumentType $t) => Unggah::field('dokumen.'.$t->id, $t->nama.($t->wajib ? ' (wajib)' : ''))
                            ->required(fn (Get $get) => $t->wajib && ! $this->lamaPunyaDokumen((int) $get('pakai_data_lama_id'), $t->id))
                            ->helperText(fn (Get $get) => $this->lamaPunyaDokumen((int) $get('pakai_data_lama_id'), $t->id) ? 'Dokumen lama masih tersimpan. Unggah hanya bila ingin mengganti.' : 'Ambil foto atau pilih file. Maks. 4 MB.'))
                        ->all()
                ),
            ]),
            Step::make('Kamar dan sewa')->icon('heroicon-o-home-modern')->columns(['default' => 1, 'xl' => 3])->schema([
                Group::make([
                    Section::make('Kamar')->schema([
                        Select::make('unit_id')->label('Kamar')->required()->native(false)->searchable()->live()
                            ->options(fn () => PenghuniResource::opsiKamarTersedia())
                            ->helperText('Hanya kamar yang aktif dan tidak sedang perbaikan.')
                            ->afterStateUpdated(function ($state, Set $set) {
                                $awal = [];
                                $this->isiDariKamar($state ? (int) $state : null, $awal);
                                $set('harga', $awal['harga'] ?? null);
                                $set('ac', $awal['ac'] ?? null);
                                $set('cara_bayar', 'lunas');
                                $set('deposit_persen', '0');
                                $set('deposit_jumlah', 0);
                            }),
                        Callout::make('Bergabung ke sewa yang sudah ada')
                            ->description(fn (Get $get) => ($l = $this->sewaAktif($get('unit_id'))) ? 'Penanggung jawab: '.$l->penanggungJawab->nama.'. '.$this->keteranganHargaGabung($l).' Tidak dibuat tagihan baru.' : null)
                            ->info()->visible(fn (Get $get) => (bool) $this->sewaAktif($get('unit_id'))),
                        Checkbox::make('jadikan_penanggung_jawab')->label('Jadikan penanggung jawab sewa')
                            ->visible(fn (Get $get) => (bool) $this->sewaAktif($get('unit_id'))),
                        Checkbox::make('konfirmasi_kapasitas')
                            ->label(fn (Get $get) => ($u = $this->unit($get('unit_id'))) ? 'Kamar sudah berisi '.$u->activeOccupancies()->count().' dari '.$u->kapasitas.' orang. Tetap tambahkan.' : '')
                            ->visible(fn (Get $get) => ($u = $this->unit($get('unit_id'))) && $u->activeOccupancies()->count() >= $u->kapasitas)
                            ->accepted(fn (Get $get) => ($u = $this->unit($get('unit_id'))) && $u->activeOccupancies()->count() >= $u->kapasitas),
                    ]),
                    Section::make(fn (Get $get) => $this->sewaBaru($get) ? 'Sewa baru' : 'Tanggal masuk')->columns(['default' => 1, 'md' => 3])
                        ->description(fn (Get $get) => $this->sewaBaru($get) ? ($this->jenis($get('unit_id')) === Property::KONTRAKAN ? 'Siklus otomatis tahunan karena properti Kontrakan' : 'Siklus otomatis bulanan karena properti Kost') : null)
                        ->schema([
                            TextInput::make('harga')->label(fn (Get $get) => 'Harga '.($this->unit($get('unit_id'))?->property?->labelHarga() ?? ''))->numeric()->prefix('Rp')->minValue(1)->maxValue(HargaService::MAKS_HARGA)->required()->live(onBlur: true)
                                ->helperText(fn (Get $get) => ($u = $this->unit($get('unit_id'))) && (int) $get('harga') !== $u->hargaPada() ? 'Harga khusus sewa ini. Harga kamar '.Format::rupiah($u->hargaPada()).'.' : 'Dari Master Data')
                                ->afterStateUpdated(fn (Get $get, Set $set) => $this->isiDeposit($get, $set))
                                ->visible(fn (Get $get) => $this->sewaBaru($get)),
                            DatePicker::make('tanggal_masuk')->label('Tanggal masuk')->required()->native(false)->displayFormat('j M Y')->default(now('Asia/Jakarta'))->live()
                                ->afterStateUpdated(fn ($state, Set $set) => $set('tanggal_jatuh_tempo', $state)),
                            DatePicker::make('tanggal_jatuh_tempo')->label('Jatuh tempo pertama')->native(false)->displayFormat('j M Y')->default(now('Asia/Jakarta'))->live()
                                ->helperText('Patokan tiap periode. Tanggal 29 sampai 31 menyesuaikan akhir bulan.')
                                ->visible(fn (Get $get) => $this->sewaBaru($get))
                                ->afterOrEqual('tanggal_masuk'),
                            Radio::make('cara_bayar')->label('Cara bayar kontrakan')->options(fn () => ['lunas' => 'Lunas sekaligus', 'cicil' => 'Dicicil '.$this->jumlahCicilan().' kali, tiap '.$this->jarakCicilan().' bulan'])->default('lunas')->live()->columnSpanFull()
                                ->visible(fn (Get $get) => $this->kontrakanBaru($get)),
                            Fieldset::make('Jadwal cicilan')->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->columnSpanFull()
                                ->visible(fn (Get $get) => $get('cara_bayar') === 'cicil' && $this->kontrakanBaru($get))
                                ->schema(fn () => collect(range(0, $this->jumlahCicilan() - 1))->map(fn ($i) => DatePicker::make('tanggal_cicilan.'.$i)->label('Cicilan '.($i + 1))->native(false)->displayFormat('j M Y')
                                    ->placeholder(fn (Get $get) => ($d = $this->cicilanDefault($get('tanggal_jatuh_tempo'))[$i] ?? null) ? Format::tanggal($d) : null)
                                    ->helperText(fn (Get $get) => ($h = (int) $get('harga')) ? Format::rupiah(JadwalTagihan::nominalCicilan($h, $this->jumlahCicilan())[$i]) : null))->all()),
                        ]),
                    Section::make('Layanan tambahan')->description('Biaya diambil dari Master Data')
                        ->visible(fn (Get $get) => $this->sewaBaru($get) && (($this->kostBaru($get) && $this->unit($get('unit_id'))->status_ac !== 'bawaan') || $this->opsiLayanan($get)->isNotEmpty()))
                        ->schema([
                            Callout::make('Kamar ini sudah punya AC sewaan')->info()
                                ->description(fn () => 'Sewa AC '.$this->biayaAc()['bulanan'].' per bulan otomatis ditagih, tanpa biaya pemasangan. Kalau AC sudah dilepas, ubah dulu Status AC di halaman kamar.')
                                ->visible(fn (Get $get) => $this->unit($get('unit_id'))?->status_ac === 'sewaan'),
                            Radio::make('ac')->hiddenLabel()->live()->default('')
                                ->formatStateUsing(fn ($state) => (string) $state)
                                ->options(['' => 'Tanpa AC', 'sewa' => 'Sewa AC', 'sendiri' => 'Penghuni membawa AC sendiri'])
                                ->descriptions(fn () => ['sewa' => $this->biayaAc()['bulanan'].' per bulan. Bulan pertama ditambah deposit AC '.$this->biayaAc()['deposit'].' dan pemasangan '.$this->biayaAc()['pasang'].'. Deposit AC dikembalikan saat keluar.', 'sendiri' => 'Tidak dikenai biaya.'])
                                ->visible(fn (Get $get) => $this->kostBaru($get) && ! in_array($this->unit($get('unit_id'))?->status_ac, ['sewaan', 'bawaan'], true)),
                            CheckboxList::make('layanan')->label('Layanan lain')->live()
                                ->options(fn (Get $get) => $this->opsiLayanan($get)->pluck('nama', 'id')->all())
                                ->descriptions(fn (Get $get) => $this->opsiLayanan($get)->mapWithKeys(fn (Service $l) => [$l->id => Format::rupiah($l->biayaPada(CarbonImmutable::today('Asia/Jakarta'))['biaya_periode']).' '.$this->unit($get('unit_id'))->property->labelHarga()])->all())
                                ->visible(fn (Get $get) => $this->opsiLayanan($get)->isNotEmpty()),
                        ]),
                ])->columnSpan(['xl' => 2]),
                Group::make([
                    Section::make('Deposit sewa')->description('Uang jaminan di awal')->visible(fn (Get $get) => $this->sewaBaru($get))->schema([
                        ToggleButtons::make('deposit_persen')->hiddenLabel()->inline()->default('0')->live()
                            ->options(fn () => ['0' => 'Tanpa deposit'] + collect([$this->batasDeposit()[0], $this->batasDeposit()[1]])->filter()->unique()->mapWithKeys(fn ($p) => [(string) $p => $p.'%'])->all() + ['lain' => 'Lainnya'])
                            ->afterStateUpdated(fn (Get $get, Set $set) => $this->isiDeposit($get, $set)),
                        TextInput::make('deposit_jumlah')->label('Nominal deposit')->numeric()->prefix('Rp')->minValue(0)->maxValue(HargaService::MAKS_HARGA)->live(onBlur: true)
                            ->readOnly(fn (Get $get) => $get('deposit_persen') !== 'lain')
                            ->visible(fn (Get $get) => $get('deposit_persen') !== '0'),
                        Callout::make('Di luar batas deposit')->warning()
                            ->description(fn () => 'Biasanya '.$this->batasDeposit()[0].' sampai '.$this->batasDeposit()[1].'% dari harga sewa. Tetap bisa disimpan.')
                            ->visible(fn (Get $get) => (int) $get('deposit_jumlah') > 0 && (int) $get('harga') > 0 && ! JadwalTagihan::depositDalamBatas((int) $get('harga'), (int) $get('deposit_jumlah'), ...$this->batasDeposit())),
                        Select::make('metode_deposit')->label('Cara bayar deposit')->options(Payment::METODE)->default('tunai')->native(false)->selectablePlaceholder(false)
                            ->visible(fn (Get $get) => $get('deposit_persen') !== '0'),
                    ]),
                    Section::make('Perkiraan tagihan')->visible(fn (Get $get) => $this->sewaBaru($get) && (int) $get('harga') > 0)
                        ->schema([Html::make(fn (Get $get) => new HtmlString($this->perkiraan($get)))]),
                ]),
            ]),
            Step::make('Konfirmasi')->icon('heroicon-o-check-circle')->columns(['default' => 1, 'xl' => 3])->schema([
                Group::make([
                    Section::make('Ringkasan')->schema([Html::make(fn (Get $get) => new HtmlString($this->ringkasan($get)))]),
                    Section::make('Tagihan pertama yang akan dibuat')->visible(fn (Get $get) => $this->sewaBaru($get) && (int) $get('harga') > 0)
                        ->schema([Html::make(fn (Get $get) => new HtmlString($this->tagihanPertama($get)))]),
                ])->columnSpan(['xl' => 2]),
                Group::make([
                    Section::make('Jadwal pengingat')->visible(fn (Get $get) => $this->sewaBaru($get))->schema([Html::make(fn (Get $get) => new HtmlString($this->jadwalPengingat($get)))]),
                    Section::make('Akun penghuni')->schema([
                        Toggle::make('buat_akun')->label('Buatkan akun penghuni')->default(false)->live()
                            ->disabled(fn (Get $get) => ! NomorWa::valid($get('no_hp')))
                            ->helperText(fn (Get $get) => NomorWa::valid($get('no_hp'))
                                ? 'Masuk pakai nomor HP '.Format::hpLokal(NomorWa::normalisasi($get('no_hp'))).'. Undangan dikirim lewat WhatsApp setelah data disimpan. Penghuni membuat kata sandinya sendiri.'
                                : 'Isi nomor HP yang benar di langkah Data diri dulu.'),
                    ]),
                    Callout::make('Siap disimpan')->success()->description('Penghuni, kendaraan, sewa, deposit, dan tagihan pertama disimpan sekaligus.'),
                ]),
            ]),
        ];
    }

    private function sewaBaru(Get $get): bool
    {
        return $get('unit_id') && ! $this->sewaAktif($get('unit_id'));
    }

    private function kostBaru(Get $get): bool
    {
        return $this->sewaBaru($get) && $this->jenis($get('unit_id')) === Property::KOST;
    }

    private function kontrakanBaru(Get $get): bool
    {
        return $this->sewaBaru($get) && $this->jenis($get('unit_id')) === Property::KONTRAKAN;
    }

    private function jumlahCicilan(): int
    {
        return ParameterService::ambil(ParameterService::CICILAN_JUMLAH);
    }

    private function jarakCicilan(): int
    {
        return ParameterService::ambil(ParameterService::CICILAN_JARAK);
    }

    /** @return array{0: int, 1: int} */
    private function batasDeposit(): array
    {
        return [ParameterService::ambil(ParameterService::DEPOSIT_MIN), ParameterService::ambil(ParameterService::DEPOSIT_MAKS)];
    }

    /** @return array{bulanan: string, deposit: string, pasang: string} */
    private function biayaAc(): array
    {
        $b = Service::sistem(Service::SEWA_AC)->biayaPada(CarbonImmutable::today('Asia/Jakarta'));

        return ['bulanan' => Format::rupiah($b['biaya_periode']), 'deposit' => Format::rupiah($b['deposit']), 'pasang' => Format::rupiah($b['biaya_awal'])];
    }

    private function isiDeposit(Get $get, Set $set): void
    {
        $p = $get('deposit_persen');
        if ($p !== 'lain') {
            $set('deposit_jumlah', $p === '0' ? 0 : JadwalTagihan::deposit((int) $get('harga'), (int) $p));
        }
    }

    /** Kamar AC bawaan berubah harga saat dihuni berdua, jadi tulis harga barunya sebelum disimpan (BR-44). */
    private function keteranganHargaGabung(Lease $l): string
    {
        $satuan = $l->unit->property->labelHarga();
        $hari = CarbonImmutable::today('Asia/Jakarta');
        $sekarang = $l->hargaPada($hari);
        $nanti = $l->hargaPada($hari, $l->jumlahOrang() + 1);

        return $sekarang === $nanti
            ? 'Harga tetap '.Format::rupiah($sekarang).' '.$satuan.'.'
            : 'Harga berubah dari '.Format::rupiah($sekarang).' menjadi '.Format::rupiah($nanti).' '.$satuan.' mulai tagihan berikutnya.';
    }

    private function pakaiSewaAc(Get $get): bool
    {
        $u = $this->unit($get('unit_id'));

        return $u && $u->property->jenis === Property::KOST && ($u->status_ac === 'sewaan' || ($u->status_ac !== 'bawaan' && $get('ac') === 'sewa'));
    }

    /** @return Collection<int, Service> Layanan selain AC untuk jenis properti kamar yang dipilih. */
    private function opsiLayanan(Get $get): Collection
    {
        return $this->sewaBaru($get)
            ? Service::query()->aktif()->whereNull('kunci_sistem')->where('jenis_properti', $this->jenis($get('unit_id')))->with('riwayatHarga')->orderBy('nama')->get()
            : new Collection;
    }

    /** @return Collection<int, Service> */
    private function layananDipilih(Get $get): Collection
    {
        return $this->opsiLayanan($get)->whereIn('id', array_map(intval(...), (array) $get('layanan')))->values();
    }

    private function perkiraan(Get $get): string
    {
        $u = $this->unit($get('unit_id'));
        $harga = (int) $get('harga');
        if ($u->property->jenis === Property::KONTRAKAN) {
            $n = $this->jumlahCicilan();
            $cicil = $get('cara_bayar') === 'cicil';
            $baris = $cicil ? array_map(fn ($i, $v) => ['nama' => 'Cicilan '.($i + 1), 'jumlah' => $v], range(0, $n - 1), JadwalTagihan::nominalCicilan($harga, $n)) : [['nama' => 'Sewa kontrakan', 'jumlah' => $harga]];
            $html = AksiSewa::rincian('Setahun', $baris, $harga);
        } else {
            $p = app(BillingService::class)->pratinjau($u, CarbonImmutable::parse($get('tanggal_masuk') ?: 'today', 'Asia/Jakarta'), 1, $harga, $this->pakaiSewaAc($get), $this->layananDipilih($get));
            $html = AksiSewa::rincian('Bulan pertama', $p['pertama'], $p['total_pertama']).'<div class="mt-3">'.AksiSewa::rincian('Bulan berikutnya', $p['berikutnya'], $p['total_berikutnya'], false).'</div>';
        }

        return $html.((int) $get('deposit_jumlah') > 0 ? '<p class="mt-3 text-sm text-gray-500">Deposit sewa '.e(Format::rupiah((int) $get('deposit_jumlah'))).' dicatat terpisah dari tagihan.</p>' : '');
    }

    private function jatuhTempoPertama(Get $get): CarbonImmutable
    {
        return CarbonImmutable::parse($get('tanggal_jatuh_tempo') ?: ($get('tanggal_masuk') ?: 'today'), 'Asia/Jakarta');
    }

    private function tagihanPertama(Get $get): string
    {
        $u = $this->unit($get('unit_id'));
        $jt = $this->jatuhTempoPertama($get);
        $harga = (int) $get('harga');
        if ($u->property->jenis === Property::KONTRAKAN && $get('cara_bayar') === 'cicil') {
            $n = $this->jumlahCicilan();
            $isi = array_values((array) $get('tanggal_cicilan'));
            $bawaan = $this->cicilanDefault($jt->toDateString());
            $baris = array_map(fn ($i, $v) => ['Cicilan '.($i + 1).'/'.$n, Format::tanggal(($isi[$i] ?? null) ?: $bawaan[$i]), $v], range(0, $n - 1), JadwalTagihan::nominalCicilan($harga, $n));
        } else {
            $total = $u->property->jenis === Property::KONTRAKAN ? $harga : app(BillingService::class)->pratinjau($u, $jt, 1, $harga, $this->pakaiSewaAc($get), $this->layananDipilih($get))['total_pertama'];
            $baris = [[$u->property->jenis === Property::KONTRAKAN ? 'Sewa setahun' : Format::bulanTahun($jt), Format::tanggal($jt), $total]];
        }
        $html = '<table class="w-full text-left text-sm"><thead class="text-gray-500"><tr><th class="py-2 font-medium">Periode</th><th class="py-2 font-medium">Jatuh tempo</th><th class="py-2 text-right font-medium">Jumlah</th></tr></thead><tbody class="divide-y divide-gray-100">';
        foreach ($baris as [$a, $b, $c]) {
            $html .= '<tr><td class="py-3">'.e($a).'</td><td class="py-3">'.e($b).'</td><td class="py-3 text-right font-semibold tabular-nums">'.e(Format::rupiah($c)).'</td></tr>';
        }

        return $html.'</tbody></table>';
    }

    private function jadwalPengingat(Get $get): string
    {
        $jt = $this->jatuhTempoPertama($get);
        $telat = ParameterService::ambil(ParameterService::INTERVAL_TELAT);
        $pilihan = JadwalPengingat::pilihan($this->jenis($get('unit_id')));
        $sebelum = array_filter(JadwalPengingat::sebelumJatuhTempo($pilihan, $jt), fn (CarbonImmutable $d) => $d->greaterThanOrEqualTo(CarbonImmutable::today('Asia/Jakarta')));
        $baris = array_map(fn (CarbonImmutable $d) => [Format::tanggal($d), 'Sebelum jatuh tempo, ke Pemilik dan Pengurus'], $sebelum);
        $baris[] = [Format::tanggal($jt->addDays($telat)), 'Jika belum bayar, lalu tiap '.$telat.' hari'];
        $html = '<ul class="divide-y divide-gray-100 text-sm">';
        foreach ($baris as [$a, $b]) {
            $html .= '<li class="py-3"><span class="block font-semibold text-gray-950">'.e($a).'</span><span class="text-gray-500">'.e($b).'</span></li>';
        }

        return $html.'</ul>';
    }

    private function cariLama(?string $nik): ?Tenant
    {
        $nik = preg_replace('/\D+/', '', (string) $nik);

        return strlen($nik) === 16 ? Tenant::query()->where('nik_hash', Tenant::hashNik($nik))->first() : null;
    }

    private function lamaPunyaDokumen(int $lamaId, int $typeId): bool
    {
        return $lamaId > 0 && Tenant::find($lamaId)?->activeDocuments()->where('document_type_id', $typeId)->exists();
    }

    private function unit(mixed $id): ?Unit
    {
        return $id ? Unit::query()->with('property')->find($id) : null;
    }

    private function jenis(mixed $id): ?string
    {
        return $this->unit($id)?->property?->jenis;
    }

    private function sewaAktif(mixed $unitId): ?Lease
    {
        return $unitId ? Lease::query()->with('penanggungJawab', 'unit.property')->where('unit_id', $unitId)->where('status', 'aktif')->first() : null;
    }

    /** @return list<string> */
    private function cicilanDefault(?string $jatuhTempo): array
    {
        if (! $jatuhTempo) {
            return [];
        }

        return array_map(fn ($d) => $d->toDateString(), JadwalTagihan::jatuhTempoCicilan(CarbonImmutable::parse($jatuhTempo), $this->jumlahCicilan(), $this->jarakCicilan()));
    }

    private function ringkasan(Get $get): string
    {
        $u = $this->unit($get('unit_id'));
        if (! $u || ! $get('nama')) {
            return '<p class="text-gray-500">Lengkapi langkah sebelumnya untuk melihat ringkasan.</p>';
        }
        $sewa = $this->sewaAktif($u->id);
        $deposit = (int) $get('deposit_jumlah');
        $kendaraan = collect((array) $get('kendaraan'))->filter(fn ($k) => filled($k['jenis'] ?? null))
            ->map(fn ($k) => trim((Vehicle::JENIS[$k['jenis']] ?? '').' '.implode(', ', array_filter([$k['merek_tipe'] ?? null, $k['warna'] ?? null, Vehicle::rapikanNopol($k['nomor_polisi'] ?? null)]))));
        $dokumen = collect((array) $get('dokumen'))->filter(fn ($f) => ! empty(array_filter((array) $f)));
        $baris = array_filter([
            'Properti' => $u->property->nama,
            $u->property->jenis === Property::KONTRAKAN ? 'Unit' : 'Kamar' => $u->nomor,
            'Masuk' => Format::tanggal($get('tanggal_masuk')),
            'Harga' => $sewa ? 'Bergabung ke sewa '.$sewa->penanggungJawab->nama : Format::rupiah((int) $get('harga')).' '.$u->property->labelHarga(),
            'Cara bayar' => ! $sewa && $u->property->jenis === Property::KONTRAKAN ? ($get('cara_bayar') === 'cicil' ? 'Dicicil '.$this->jumlahCicilan().' kali' : 'Lunas sekaligus') : null,
            'Layanan' => ! $sewa && $this->pakaiSewaAc($get) ? 'Sewa AC' : (! $sewa && $u->status_ac === 'tanpa' && $get('ac') === 'sendiri' ? 'Membawa AC sendiri' : null),
            'Layanan lain' => $this->layananDipilih($get)->pluck('nama')->implode(', '),
            'Deposit sewa' => $sewa ? null : ($deposit > 0 ? Format::rupiah($deposit) : 'Tanpa deposit'),
            'Dokumen' => $dokumen->isEmpty() ? 'Memakai dokumen lama' : DocumentType::query()->whereKey($dokumen->keys()->all())->orderBy('urutan')->pluck('nama')->implode(', '),
            'Persetujuan data' => Format::tanggal($get('persetujuan_at')),
            'Kendaraan' => $kendaraan->isEmpty() ? 'Tidak ada' : $kendaraan->implode('; '),
        ]);
        $html = '<div class="flex items-center gap-4 border-b border-gray-100 pb-4"><span class="grid size-12 shrink-0 place-items-center rounded-full bg-primary-100 font-bold text-primary-700">'.e(Format::inisial($get('nama'))).'</span>'
            .'<span><span class="block font-semibold text-gray-950">'.e($get('nama')).'</span><span class="text-sm text-gray-500">NIK '.e(Format::samarkanNik($get('nik'))).', '.e($get('no_hp')).'</span></span></div>'
            .'<dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-4 text-sm md:grid-cols-4">';
        foreach ($baris as $k => $v) {
            $html .= '<div'.($k === 'Kendaraan' ? ' class="col-span-full"' : '').'><dt class="text-gray-500">'.e($k).'</dt><dd class="mt-1 font-semibold text-gray-950">'.e($v).'</dd></div>';
        }

        return $html.'</dl>';
    }

    protected function handleRecordCreation(array $data): Model
    {
        $dokumen = [];
        foreach ((array) ($data['dokumen'] ?? []) as $typeId => $berkas) {
            $f = is_array($berkas) ? reset($berkas) : $berkas;
            if ($f) {
                $dokumen[] = ['document_type_id' => (int) $typeId, 'berkas' => $f];
            }
        }
        $persen = (string) ($data['deposit_persen'] ?? '0');
        if ($persen !== 'lain') {
            $data['deposit_jumlah'] = $persen === '0' ? 0 : JadwalTagihan::deposit((int) ($data['harga'] ?? 0), (int) $persen);
        }
        $data['ac'] = ($data['ac'] ?? null) ?: null;
        $data['tanggal_cicilan'] = null;
        if (($data['cara_bayar'] ?? 'lunas') === 'cicil') {
            // Kolom yang dibiarkan kosong memakai jadwal bawaan.
            $bawaan = $this->cicilanDefault($data['tanggal_jatuh_tempo'] ?? $data['tanggal_masuk']);
            $isi = array_values((array) ($this->data['tanggal_cicilan'] ?? []));
            $data['tanggal_cicilan'] = array_map(fn ($i, $d) => ($isi[$i] ?? null) ?: $d, array_keys($bawaan), $bawaan);
        }
        $buatAkun = ! empty($data['buat_akun']);
        unset($data['buat_akun']);
        $foto = $data['foto_baru'] ?? null;
        unset($data['foto_baru'], $data['dokumen']);

        try {
            $hasil = app(TenancyService::class)->tambahPenghuni($data, $dokumen, auth()->user());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all());
        }
        if ($path = Unggah::simpanSatu($foto, 'foto')) {
            $hasil['tenant']->update(['foto_path' => $path]);
        }
        session()->forget(self::DRAF);
        if ($buatAkun) {
            $this->buatkanAkun($hasil['tenant']);
        }

        return $hasil['tenant'];
    }

    /** Akun dibuat setelah data penghuni aman tersimpan. Kalau gagal, datanya tetap ada dan akun bisa dibuat dari halaman penghuni. */
    private function buatkanAkun(Tenant $tenant): void
    {
        try {
            $akun = $tenant->user;
            $layanan = app(AkunPenghuniService::class);
            if ($akun) {
                $tautan = $akun->aktif ? null : $layanan->aktifkan($akun, auth()->user());
            } else {
                ['user' => $akun, 'tautan' => $tautan] = $layanan->buat($tenant, auth()->user());
            }
            if ($tautan) {
                session()->flash('tautan_akun', Crypt::encrypt(['akun' => $akun->id, 'tautan' => $tautan, 'jenis' => AccountLink::UNDANGAN, 'judul' => 'Akun Sudah Dibuat']));
            }
        } catch (KonflikException|ValidationException $e) {
            Notification::make()->title('Data tersimpan, tetapi akun belum dibuat')
                ->body($e instanceof ValidationException ? collect($e->errors())->flatten()->implode(' ') : $e->getMessage())->warning()->persistent()->send();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Penghuni tersimpan';
    }

    protected function getRedirectUrl(): string
    {
        return PenghuniResource::getUrl('view', ['record' => $this->record]);
    }
}
