<?php

namespace App\Filament\Resources\Penghuni\Pages;

use App\Filament\Resources\Penghuni\PenghuniResource;
use App\Filament\Resources\Penghuni\Schemas\DataDiri;
use App\Filament\Support\AksiAkun;
use App\Filament\Support\AksiSewa;
use App\Filament\Support\Jalankan;
use App\Filament\Support\TautanAkun;
use App\Filament\Support\Unggah;
use App\Models\Bill;
use App\Models\DocumentAccessLog;
use App\Models\DocumentType;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\ReminderLog;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantDocument;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit;
use App\Services\KendaraanService;
use App\Services\TenancyService;
use App\Support\Halaman;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Crypt;
use Livewire\WithPagination;

/** P07 Detail penghuni: profil, dokumen, riwayat hunian, tagihan dan pembayaran (FR-12 sampai FR-16). */
class LihatPenghuni extends ViewRecord
{
    use TautanAkun;
    use WithPagination;

    protected static string $resource = PenghuniResource::class;

    protected string $view = 'filament.halaman.lihat-penghuni';

    /** NIK dan No. KK hanya terlihat utuh setelah tombol Tampilkan (tercatat di log akses). */
    public bool $nikTerlihat = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        // Undangan yang baru dibuat dari Tambah penghuni: tampil sekali, lalu hilang dari sesi.
        if ($sandi = session()->pull('tautan_akun')) {
            $isi = Crypt::decrypt($sandi);
            if (User::query()->whereKey($isi['akun'])->where('tenant_id', $this->record->id)->exists()) {
                $this->defaultAction = 'tautanAkun';
                $this->defaultActionArguments = $isi;
            }
        }
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->nama;
    }

    public function getSubheading(): ?string
    {
        return $this->record->kode;
    }

    protected function getHeaderActions(): array
    {
        /** @var Tenant $t */
        $t = $this->record;
        $tagihan = $this->tagihanTertua();

        return [
            Action::make('bayar')->label('Catat pembayaran')->icon(Heroicon::OutlinedBanknotes)
                ->url($tagihan ? '/pengurus/tagihan?bayar='.$tagihan->kode : null)->visible((bool) $tagihan),
            EditAction::make()->label('Ubah')->outlined()->color('gray'),
            ActionGroup::make([
                PenghuniResource::aksiPindah()->record($t),
                $this->aksiGantiPj(),
                Action::make('ekspor')->label('Ekspor data (ZIP)')->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(route('penghuni.ekspor', $t))->authorize('update'),
                PenghuniResource::aksiKeluar()->record($t),
            ])->label('Lainnya')->icon(Heroicon::OutlinedEllipsisVertical)->button()->outlined()->color('gray'),
        ];
    }

    private function tagihanTertua(): ?Bill
    {
        $lease = $this->record->activeOccupancy?->lease;

        return $lease?->bills()->whereIn('status', Bill::BELUM_LUNAS)->reorder()->orderBy('jatuh_tempo')->first();
    }

    private function aksiGantiPj(): Action
    {
        return Action::make('gantiPj')->label('Ganti penanggung jawab')->icon(Heroicon::OutlinedCheckBadge)
            ->authorize('update')
            ->visible(fn () => count(PenghuniResource::opsiTeman($this->record)) > 0)
            ->modalHeading('Ganti penanggung jawab sewa')
            ->modalDescription('Penanggung jawab menerima tagihan dan pengingat untuk kamar ini.')
            ->schema(fn () => [
                Select::make('penanggung_jawab_id')->label('Penanggung jawab baru')->required()->native(false)
                    ->options(fn () => [$this->record->id => $this->record->nama] + PenghuniResource::opsiTeman($this->record))
                    ->default($this->record->activeOccupancy?->lease?->penanggung_jawab_id),
            ])
            ->action(function (array $data) {
                $lease = $this->record->activeOccupancy?->lease;
                abort_unless($lease, 404);
                Jalankan::aman(fn () => app(TenancyService::class)->gantiPenanggungJawab($lease, Tenant::findOrFail($data['penanggung_jawab_id']), auth()->user()));
                Notification::make()->title('Penanggung jawab diganti')->success()->send();
            });
    }

    /** FR-14: NIK tampil utuh hanya atas permintaan, dan setiap permintaan dicatat. */
    public function tampilkanNikAction(): Action
    {
        return Action::make('tampilkanNik')->label('Tampilkan')->link()->icon(Heroicon::OutlinedEye)->size('sm')
            ->authorize('viewDokumen')
            ->requiresConfirmation()
            ->modalHeading('Tampilkan NIK dan No. KK?')
            ->modalDescription('Tindakan ini dicatat di log akses dokumen penghuni.')
            ->modalSubmitActionLabel('Tampilkan')
            ->action(function () {
                DocumentAccessLog::query()->create([
                    'tenant_id' => $this->record->id,
                    'user_id' => auth()->id(),
                    'aksi' => 'tampil_nik',
                    'ip' => request()->ip(),
                    'perangkat' => mb_substr((string) request()->userAgent(), 0, 250),
                ]);
                Audit::catat('dokumen', 'Tampilkan NIK', $this->record, [], auth()->user());
                $this->nikTerlihat = true;
            });
    }

    public function sembunyikanNik(): void
    {
        $this->nikTerlihat = false;
    }

    /** Unggah dokumen baru: versi lama tetap tersimpan (BR-23). */
    public function unggahDokumenAction(): Action
    {
        return $this->aksiDokumen(Action::make('unggahDokumen')->label('Unggah dokumen')->modalHeading('Unggah dokumen'));
    }

    /** Ganti dokumen satu jenis; argumen jenis berisi id jenis dokumen. */
    public function gantiDokumenAction(): Action
    {
        return $this->aksiDokumen(Action::make('gantiDokumen')->label('Ganti')->link()->size('sm')->modalHeading('Ganti dokumen'));
    }

    private function aksiDokumen(Action $aksi): Action
    {
        return $aksi->icon(Heroicon::OutlinedArrowUpTray)
            ->authorize('update')
            ->modalDescription('Versi lama tetap tersimpan di riwayat dokumen.')
            ->modalSubmitActionLabel('Simpan')
            ->schema(fn (array $arguments) => [
                Select::make('document_type_id')->label('Jenis dokumen')->required()->native(false)
                    ->options(DocumentType::query()->where('aktif', true)->orderBy('urutan')->pluck('nama', 'id')->all())
                    ->default($arguments['jenis'] ?? null),
                Unggah::field('berkas', 'Berkas')->required(),
            ])
            ->action(function (array $data) {
                $berkas = Unggah::proses($data['berkas'] ?? null)[0] ?? null;
                if (! $berkas) {
                    Notification::make()->title('Pilih berkas terlebih dahulu')->danger()->send();

                    return;
                }
                app(TenancyService::class)->simpanDokumen($this->record, (int) $data['document_type_id'], $berkas, auth()->user());
                Notification::make()->title('Dokumen tersimpan')->success()->send();
            });
    }

    public function arsipkanDokumenAction(): Action
    {
        return Action::make('arsipkanDokumen')->label('Arsipkan')->color('danger')->link()->size('sm')
            ->authorize('update')
            ->requiresConfirmation()
            ->modalHeading('Arsipkan dokumen?')
            ->modalDescription('Dokumen tidak lagi tampil sebagai dokumen aktif, tetapi tetap tersimpan dan bisa dilihat di riwayat.')
            ->modalSubmitActionLabel('Arsipkan')
            ->action(function (array $arguments) {
                $doc = TenantDocument::query()->where('tenant_id', $this->record->id)->where('status', 'aktif')->findOrFail($arguments['id'] ?? 0);
                $doc->update(['status' => 'diarsip']);
                Audit::catat('dokumen', 'Dokumen diarsipkan', $this->record, ['jenis' => $doc->type?->nama, 'versi' => $doc->versi], auth()->user());
                Notification::make()->title('Dokumen diarsipkan')->success()->send();
            });
    }

    /** FR-66: semua kendaraan diubah di satu jendela, bisa tambah, ubah, dan hapus. */
    public function kendaraanAction(): Action
    {
        return Action::make('kendaraan')->label(fn () => $this->record->vehicles()->exists() ? 'Ubah kendaraan' : 'Tambah kendaraan')->outlined()->color('gray')->size('sm')
            ->authorize('update')
            ->modalHeading('Data Kendaraan')
            ->modalDescription(fn () => implode(', ', array_filter([$this->record->nama, $this->record->activeOccupancy?->unit->namaLengkap()])))
            ->modalWidth('2xl')->modalSubmitActionLabel('Simpan')
            ->fillForm(fn () => ['kendaraan' => $this->record->vehicles()->get(['id', 'jenis', 'merek_tipe', 'warna', 'nomor_polisi', 'catatan'])->toArray()
                ?: [['id' => null, 'jenis' => 'motor', 'merek_tipe' => null, 'warna' => null, 'nomor_polisi' => null, 'catatan' => null]]])
            ->schema(fn () => [DataDiri::kendaraan($this->record->id)->hiddenLabel()])
            ->action(function (array $data) {
                Jalankan::aman(fn () => KendaraanService::simpanSemua($this->record, array_values($data['kendaraan'] ?? []), auth()->user()));
                Notification::make()->title('Data kendaraan disimpan')->success()->send();
            });
    }

    public function tokenAction(): Action
    {
        return AksiSewa::token('token', $this->unitAktif());
    }

    public function ubahHargaAction(): Action
    {
        return AksiSewa::ubahHarga('ubahHarga', $this->sewaAktif());
    }

    public function tambahAcAction(): Action
    {
        return AksiSewa::tambahAc('tambahAc', $this->sewaAktif())->size('sm');
    }

    public function tambahLayananAction(): Action
    {
        return AksiSewa::tambahLayanan('tambahLayanan', $this->sewaAktif())->size('sm');
    }

    public function buatAkunAction(): Action
    {
        return AksiAkun::buat('buatAkun', fn () => $this->record)->size('sm');
    }

    public function kirimUlangAction(): Action
    {
        return AksiAkun::kirimUlang('kirimUlang', fn () => $this->akunPenghuni())->size('sm')->outlined();
    }

    public function aturUlangAction(): Action
    {
        return AksiAkun::aturUlang('aturUlang', fn () => $this->akunPenghuni())->size('sm')->outlined();
    }

    public function nonaktifkanAkunAction(): Action
    {
        return AksiAkun::nonaktifkan('nonaktifkanAkun', fn () => $this->akunPenghuni())->size('sm')->outlined();
    }

    public function aktifkanAkunAction(): Action
    {
        return AksiAkun::aktifkan('aktifkanAkun', fn () => $this->akunPenghuni())->size('sm')->outlined();
    }

    private function akunPenghuni(): ?User
    {
        return User::query()->where('tenant_id', $this->record->id)->first();
    }

    private function sewaAktif(): Lease
    {
        $lease = $this->record->activeOccupancy?->lease;
        abort_unless($lease, 404);

        return $lease;
    }

    private function unitAktif(): Unit
    {
        $unit = $this->record->activeOccupancy?->unit;
        abort_unless($unit, 404);

        return $unit;
    }

    protected function getViewData(): array
    {
        /** @var Tenant $t */
        $t = $this->record->load(['activeOccupancy.unit.property', 'activeOccupancy.lease.penanggungJawab', 'activeOccupancy.lease.deposits.leaseService.service', 'vehicles', 'user']);
        $occ = $t->activeOccupancy;
        $leaseIds = $t->occupancies()->reorder()->pluck('lease_id')->filter()->unique()->values();
        $bills = Bill::query()->whereIn('lease_id', $leaseIds);
        $dokumen = $t->documents()->with(['type', 'uploader'])->orderBy('document_type_id')->orderByDesc('versi')->orderByDesc('id');

        return [
            't' => $t,
            'occ' => $occ,
            'lease' => $occ?->lease,
            'akun' => $t->user,
            'pj' => $occ && $occ->lease->penanggung_jawab_id === $t->id,
            'sewaAc' => $occ?->lease->leaseServices()->aktif()->whereHas('service', fn ($q) => $q->where('kunci_sistem', Service::SEWA_AC))->with('service')->first(),
            'layananLain' => $occ ? $occ->lease->leaseServices()->aktif()->whereHas('service', fn ($q) => $q->whereNull('kunci_sistem'))->with('service')->get() : collect(),
            'bisaTambahLayanan' => AksiSewa::opsiLayanan($occ?->lease) !== [],
            'bisaTambahAc' => AksiSewa::bisaTambahAc($occ?->lease),
            'jenis' => DocumentType::query()->where('aktif', true)->orderBy('urutan')->get(),
            'dokumenAktif' => (clone $dokumen)->where('status', 'aktif')->get()->keyBy('document_type_id'),
            'dokumenLama' => Halaman::bagi((clone $dokumen)->whereNotIn('status', ['aktif', 'dihapus']), 'dokumen'),
            'logAkses' => Halaman::bagi($t->accessLogs()->with(['user', 'document.type'])->orderByDesc('id'), 'akses'),
            'riwayat' => Halaman::bagi($t->occupancies()->with('unit.property'), 'hunian'),
            'tagihan' => Halaman::bagi((clone $bills)->with(['lease.unit.property'])->where('status', '!=', 'dibatalkan')->orderByDesc('jatuh_tempo')->orderByDesc('cicilan_ke')->orderByDesc('id'), 'tagihan'),
            'pembayaran' => Halaman::bagi(Payment::query()->with(['bill', 'attachments'])->whereIn('bill_id', (clone $bills)->select('id'))
                ->orderByDesc('tanggal')->orderByDesc('id'), 'pembayaran'),
            'pengingat' => Halaman::bagi(ReminderLog::query()->with(['bill', 'user'])->whereIn('bill_id', (clone $bills)->where('status', '!=', 'dibatalkan')->select('id'))->latest('id'), 'pengingat'),
        ];
    }
}
