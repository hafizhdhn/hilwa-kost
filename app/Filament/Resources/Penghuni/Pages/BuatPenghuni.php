<?php

namespace App\Filament\Resources\Penghuni\Pages;

use App\Filament\Resources\Penghuni\PenghuniResource;
use App\Filament\Resources\Penghuni\Schemas\DataDiri;
use App\Filament\Support\Unggah;
use App\Models\DocumentType;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Services\TenancyService;
use App\Support\Format;
use App\Support\JadwalPengingat;
use App\Support\JadwalTagihan;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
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
            $data['harga'] = $u->harga_default;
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
            Step::make('Kamar dan sewa')->icon('heroicon-o-home-modern')->columns(2)->schema([
                Select::make('unit_id')->label('Kamar')->required()->native(false)->searchable()->live()->columnSpanFull()
                    ->options(fn () => PenghuniResource::opsiKamarTersedia())
                    ->afterStateUpdated(function ($state, Set $set) {
                        $u = Unit::query()->with('property')->find($state);
                        $set('harga', $u?->harga_default);
                        $set('deposit_persen', '0');
                        $set('deposit_jumlah', 0);
                    }),
                Callout::make(fn (Get $get) => ($l = $this->sewaAktif($get('unit_id'))) ? 'Bergabung ke sewa yang sudah ada' : '')
                    ->description(fn (Get $get) => ($l = $this->sewaAktif($get('unit_id'))) ? 'Penanggung jawab: '.$l->penanggungJawab->nama.'. Harga '.Format::rupiah($l->harga).' '.$l->unit->property->labelHarga().'. Tidak dibuat tagihan baru.' : null)
                    ->info()->columnSpanFull()->visible(fn (Get $get) => (bool) $this->sewaAktif($get('unit_id'))),
                Checkbox::make('jadikan_penanggung_jawab')->label('Jadikan penanggung jawab sewa')->columnSpanFull()
                    ->visible(fn (Get $get) => (bool) $this->sewaAktif($get('unit_id'))),
                Checkbox::make('konfirmasi_kapasitas')->columnSpanFull()
                    ->label(fn (Get $get) => ($u = $this->unit($get('unit_id'))) ? 'Kamar sudah berisi '.$u->activeOccupancies()->count().' dari '.$u->kapasitas.' orang. Tetap tambahkan.' : '')
                    ->visible(fn (Get $get) => ($u = $this->unit($get('unit_id'))) && $u->activeOccupancies()->count() >= $u->kapasitas)
                    ->accepted(fn (Get $get) => ($u = $this->unit($get('unit_id'))) && $u->activeOccupancies()->count() >= $u->kapasitas),
                DatePicker::make('tanggal_masuk')->label('Tanggal masuk')->required()->native(false)->displayFormat('j M Y')->default(now('Asia/Jakarta'))->live()
                    ->afterStateUpdated(fn ($state, Set $set) => $set('tanggal_jatuh_tempo', $state)),
                DatePicker::make('tanggal_jatuh_tempo')->label('Tanggal jatuh tempo pertama')->native(false)->displayFormat('j M Y')->default(now('Asia/Jakarta'))->live()
                    ->helperText('Tanggal ini menjadi patokan jatuh tempo tiap periode. Tanggal 29 sampai 31 menyesuaikan akhir bulan.')
                    ->visible(fn (Get $get) => $get('unit_id') && ! $this->sewaAktif($get('unit_id')))
                    ->afterOrEqual('tanggal_masuk'),
                TextInput::make('harga')->label(fn (Get $get) => 'Harga '.($this->unit($get('unit_id'))?->property?->labelHarga() ?? ''))->numeric()->prefix('Rp')->minValue(1)->required()->live(onBlur: true)
                    ->visible(fn (Get $get) => $get('unit_id') && ! $this->sewaAktif($get('unit_id'))),
                Radio::make('deposit_persen')->label('Deposit (BR-14: 25 sampai 50% satu periode)')->inline()->default('0')->live()
                    ->options(['0' => 'Tanpa deposit', '25' => '25%', '50' => '50%', 'lain' => 'Jumlah lain'])
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => in_array($state, ['25', '50'], true) ? $set('deposit_jumlah', JadwalTagihan::deposit((int) $get('harga'), (int) $state)) : ($state === '0' ? $set('deposit_jumlah', 0) : null))
                    ->visible(fn (Get $get) => $get('unit_id') && ! $this->sewaAktif($get('unit_id'))),
                TextInput::make('deposit_jumlah')->label('Jumlah deposit')->numeric()->prefix('Rp')->minValue(0)
                    ->readOnly(fn (Get $get) => $get('deposit_persen') !== 'lain')
                    ->rule(fn (Get $get) => function ($attr, $value, $fail) use ($get) {
                        if ((int) $value > 0 && ! JadwalTagihan::depositDalamBatas((int) $get('harga'), (int) $value)) {
                            $fail('Deposit harus 25 sampai 50% dari harga satu periode.');
                        }
                    })
                    ->visible(fn (Get $get) => $get('unit_id') && ! $this->sewaAktif($get('unit_id')) && $get('deposit_persen') !== '0'),
                Select::make('metode_deposit')->label('Metode bayar deposit')->options(Payment::METODE)->default('tunai')->native(false)
                    ->visible(fn (Get $get) => $get('unit_id') && ! $this->sewaAktif($get('unit_id')) && $get('deposit_persen') !== '0'),
                Radio::make('cara_bayar')->label('Cara bayar kontrakan')->options(Lease::CARA_BAYAR)->default('lunas')->live()->columnSpanFull()
                    ->visible(fn (Get $get) => $this->jenis($get('unit_id')) === Property::KONTRAKAN && ! $this->sewaAktif($get('unit_id'))),
                Section::make('Jadwal cicilan 25%')->columns(4)->columnSpanFull()
                    ->description('Default tiap 3 bulan dari jatuh tempo. Bisa diubah.')
                    ->visible(fn (Get $get) => $get('cara_bayar') === 'cicil_25' && $this->jenis($get('unit_id')) === Property::KONTRAKAN && ! $this->sewaAktif($get('unit_id')))
                    ->schema(collect([0, 1, 2, 3])->map(fn ($i) => DatePicker::make('tanggal_cicilan.'.$i)->label('Cicilan '.($i + 1))->native(false)->displayFormat('j M Y')
                        ->required(fn (Get $get) => $get('../../cara_bayar') === 'cicil_25')
                        ->default(fn (Get $get) => $this->cicilanDefault($get('../../tanggal_jatuh_tempo'))[$i] ?? null)
                        ->placeholder(fn (Get $get) => isset($this->cicilanDefault($get('../../tanggal_jatuh_tempo'))[$i]) ? Format::tanggal($this->cicilanDefault($get('../../tanggal_jatuh_tempo'))[$i]) : null)
                        ->helperText(fn (Get $get) => ($h = (int) $get('../../harga')) ? Format::rupiah(JadwalTagihan::nominalCicilan($h)[$i]) : null))->all()),
            ]),
            Step::make('Konfirmasi')->icon('heroicon-o-check-circle')->schema([
                \Filament\Schemas\Components\Html::make(fn (Get $get) => new HtmlString($this->ringkasan($get))),
            ]),
        ];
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

        return array_map(fn ($d) => $d->toDateString(), JadwalTagihan::jatuhTempoCicilan(CarbonImmutable::parse($jatuhTempo)));
    }

    private function ringkasan(Get $get): string
    {
        $u = $this->unit($get('unit_id'));
        if (! $u || ! $get('nama')) {
            return '<p class="text-gray-500">Lengkapi langkah sebelumnya untuk melihat ringkasan.</p>';
        }
        $sewa = $this->sewaAktif($u->id);
        $baris = [
            'Nama' => e($get('nama')),
            'Kamar' => e($u->namaLengkap().' ('.$u->property->nama.')'),
            'Tanggal masuk' => Format::tanggal($get('tanggal_masuk')),
        ];
        $pengingat = '';
        if ($sewa) {
            $baris['Sewa'] = 'Bergabung ke sewa '.e($sewa->penanggungJawab->nama).', tanpa tagihan baru';
        } else {
            $harga = (int) $get('harga');
            $jt = CarbonImmutable::parse($get('tanggal_jatuh_tempo') ?: $get('tanggal_masuk'));
            $baris['Harga'] = Format::rupiah($harga).' '.$u->property->labelHarga();
            $baris['Deposit'] = (int) $get('deposit_jumlah') > 0 ? Format::rupiah((int) $get('deposit_jumlah')).' (tercatat sebagai pemasukan Deposit)' : 'Tanpa deposit';
            if ($u->property->jenis === Property::KONTRAKAN && $get('cara_bayar') === 'cicil_25') {
                $nom = JadwalTagihan::nominalCicilan($harga);
                $tgl = array_values(array_filter((array) $get('tanggal_cicilan'))) ?: $this->cicilanDefault($jt->toDateString());
                $baris['Tagihan pertama'] = '4 cicilan: '.implode(', ', array_map(fn ($i) => Format::rupiah($nom[$i]).' pada '.Format::tanggal($tgl[$i] ?? null), [0, 1, 2, 3]));
            } else {
                $baris['Tagihan pertama'] = Format::rupiah($harga).', jatuh tempo '.Format::tanggal($jt);
            }
            $pengingat = implode(', ', array_map(fn ($d) => Format::tanggal($d), JadwalPengingat::sebelumJatuhTempo($u->property->jenis, $jt)));
            $baris['Jadwal pengingat'] = $pengingat.', lalu tiap 3 hari bila telat';
        }
        $html = '<dl class="grid gap-x-8 gap-y-3 text-sm md:grid-cols-[12rem_1fr]">';
        foreach ($baris as $k => $v) {
            $html .= '<dt class="text-gray-500">'.$k.'</dt><dd class="font-semibold text-gray-900">'.$v.'</dd>';
        }

        return $html.'</dl><p class="mt-4 text-sm text-gray-500">Semua data disimpan dalam satu transaksi saat menekan Simpan.</p>';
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
        if (($data['deposit_persen'] ?? '0') === '0') {
            $data['deposit_jumlah'] = 0;
        }
        $data['tanggal_cicilan'] = ($data['cara_bayar'] ?? 'lunas') === 'cicil_25' ? array_values(array_filter((array) ($data['tanggal_cicilan'] ?? []))) : null;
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

        return $hasil['tenant'];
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
