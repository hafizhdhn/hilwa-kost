<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Bill;
use App\Models\Category;
use App\Models\Deposit;
use App\Models\DocumentType;
use App\Models\Income;
use App\Models\Lease;
use App\Models\Occupancy;
use App\Models\Property;
use App\Models\Reason;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantDocument;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\PemberitahuanSistem;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Penghuni masuk (FR-10, FR-11, FR-12, FR-17, FR-20), pindah kamar (FR-31, BR-18), dan keluar (FR-32, BR-19).
 * Setiap operasi berjalan dalam satu transaksi basis data (NFR-07).
 */
final class TenancyService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly FileVault $vault,
        private readonly UploadProcessor $upload,
        private readonly HargaService $harga,
        private readonly LayananService $layanan,
        private readonly DepositService $deposit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *                                      ac: null, 'sewa' (sewa AC), atau 'sendiri' (penghuni membawa AC); layanan: id layanan lain; kendaraan: daftar kendaraan
     * @param  list<array{document_type_id: int, berkas: UploadedFile|string}>  $dokumen
     * @return array{tenant: Tenant, lease: Lease, bills: list<Bill>, gabung: bool}
     */
    public function tambahPenghuni(array $data, array $dokumen, ?User $oleh): array
    {
        $tanggalMasuk = CarbonImmutable::parse($data['tanggal_masuk'])->startOfDay();
        $unit = Unit::query()->with('property', 'type.riwayatHarga')->findOrFail($data['unit_id']);
        if (! $unit->aktif || $unit->perbaikan) {
            throw ValidationException::withMessages(['unit_id' => 'Kamar ini sedang tidak tersedia.']);
        }
        if (empty($data['persetujuan_at'])) {
            throw ValidationException::withMessages(['persetujuan_at' => 'Tanggal persetujuan penyimpanan data wajib diisi.']);
        }

        $nik = preg_replace('/\D+/', '', (string) ($data['nik'] ?? '')) ?? '';
        if (! preg_match('/^\d{16}$/', $nik)) {
            throw ValidationException::withMessages(['nik' => 'NIK harus 16 digit angka.']);
        }
        $lama = Tenant::query()->where('nik_hash', Tenant::hashNik($nik))->first();
        if ($lama && (int) ($data['pakai_data_lama_id'] ?? 0) !== $lama->id) {
            throw ValidationException::withMessages(['nik' => 'NIK ini sudah terdaftar atas nama '.$lama->nama.'. Pilih Pakai data lama.']);
        }
        if ($lama && $lama->isAktif()) {
            throw ValidationException::withMessages(['nik' => 'Penghuni dengan NIK ini masih tinggal di kamar lain.']);
        }

        // Dokumen wajib (KTP) harus ada, kecuali penghuni lama yang KTP-nya masih tersimpan.
        $wajib = DocumentType::query()->where('wajib', true)->where('aktif', true)->pluck('nama', 'id');
        foreach ($wajib as $id => $nama) {
            $adaBaru = collect($dokumen)->contains(fn ($d) => (int) $d['document_type_id'] === (int) $id);
            $adaLama = $lama && $lama->activeDocuments()->where('document_type_id', $id)->exists();
            if (! $adaBaru && ! $adaLama) {
                throw ValidationException::withMessages(['dokumen' => $nama.' wajib diunggah.']);
            }
        }

        $jumlahAktif = $unit->activeOccupancies()->count();
        if ($jumlahAktif >= $unit->kapasitas && empty($data['konfirmasi_kapasitas'])) {
            throw ValidationException::withMessages(['konfirmasi_kapasitas' => 'Kamar sudah berisi '.$jumlahAktif.' dari '.$unit->kapasitas.' orang. Centang konfirmasi untuk tetap menambah.']);
        }

        $berkas = array_map(fn ($d) => ['type' => (int) $d['document_type_id'], 'b' => $this->upload->proses($d['berkas'], 'dokumen')], $dokumen);

        return DB::transaction(function () use ($data, $nik, $lama, $unit, $tanggalMasuk, $berkas, $oleh, $jumlahAktif) {
            $atribut = Arr::only($data, ['nama', 'no_kk', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'no_hp', 'alamat_asal', 'pekerjaan', 'kontak_darurat', 'catatan', 'persetujuan_at']);
            $atribut['nik'] = $nik;
            $atribut['simpan_sampai'] = null;
            if ($lama) {
                $tenant = $lama;
                $tenant->fill($atribut)->save();
            } else {
                $tenant = new Tenant($atribut);
                $tenant->kode = KodeGenerator::buat('PH', $tanggalMasuk);
                $tenant->save();
            }

            KendaraanService::tambah($tenant, $data['kendaraan'] ?? [], $oleh);
            foreach ($berkas as $b) {
                $this->simpanDokumen($tenant, $b['type'], $b['b'], $oleh);
            }

            $lease = Lease::query()->where('unit_id', $unit->id)->where('status', 'aktif')->lockForUpdate()->first();
            $gabung = (bool) $lease;
            $bills = [];
            if (! $lease) {
                // Harga yang sama dengan harga kamar tidak disimpan sebagai harga khusus, supaya ikut bila harga berubah (BR-44).
                $bawaan = $unit->hargaPada($tanggalMasuk);
                $harga = blank($data['harga'] ?? null) ? $bawaan : (int) $data['harga'];
                if ($harga <= 0) {
                    throw ValidationException::withMessages(['harga' => 'Harga harus lebih dari 0.']);
                }
                $siklus = $unit->property->siklus();
                $deposit = (int) ($data['deposit_jumlah'] ?? 0);
                $lease = Lease::query()->create([
                    'unit_id' => $unit->id,
                    'penanggung_jawab_id' => $tenant->id,
                    'siklus' => $siklus,
                    'harga_khusus' => $harga === $bawaan ? null : $harga,
                    'harga_khusus_mulai' => $harga === $bawaan ? null : $tanggalMasuk->toDateString(),
                    'mulai' => $tanggalMasuk->toDateString(),
                    'tanggal_jatuh_tempo' => CarbonImmutable::parse($data['tanggal_jatuh_tempo'] ?? $tanggalMasuk)->toDateString(),
                    'cara_bayar' => $siklus === 'tahunan' && ($data['cara_bayar'] ?? 'lunas') === 'cicil' ? 'cicil' : 'lunas',
                    'cicilan_jumlah' => ParameterService::ambil(ParameterService::CICILAN_JUMLAH),
                    'cicilan_jarak_bulan' => ParameterService::ambil(ParameterService::CICILAN_JARAK),
                    'status' => 'aktif',
                    'catatan' => $data['catatan_sewa'] ?? null,
                ]);
                $this->aturAc($lease, $unit, $data['ac'] ?? null, $tanggalMasuk, $oleh);
                foreach (Service::query()->aktif()->whereNull('kunci_sistem')->whereKey(array_map(intval(...), (array) ($data['layanan'] ?? [])))->orderBy('id')->get() as $l) {
                    $this->layanan->pasang($lease, $l, $tanggalMasuk, $oleh);
                }
                $bills = $this->billing->buatTagihanAwal($lease, $data['tanggal_cicilan'] ?? null);
                if ($deposit < 0) {
                    throw ValidationException::withMessages(['deposit_jumlah' => 'Deposit tidak boleh kurang dari 0.']);
                }
                if ($deposit > 0) {
                    Deposit::query()->create(['lease_id' => $lease->id, 'jumlah' => $deposit, 'persen' => min(999.99, round($deposit / $harga * 100, 2)), 'dicatat_oleh' => $oleh?->id]);
                    Income::query()->create([
                        'kode' => KodeGenerator::buat('PM', $tanggalMasuk),
                        'tanggal' => $tanggalMasuk->toDateString(),
                        'property_id' => $unit->property_id,
                        'unit_id' => $unit->id,
                        'tenant_id' => $tenant->id,
                        'lease_id' => $lease->id,
                        'category_id' => Category::sistem(Category::DEPOSIT)->id,
                        'sumber' => 'deposit',
                        'metode' => $data['metode_deposit'] ?? 'tunai',
                        'jumlah' => $deposit,
                        'keterangan' => 'Deposit awal sewa '.$unit->namaLengkap(),
                        'dicatat_oleh' => $oleh?->id,
                    ]);
                }
            } elseif (! empty($data['jadikan_penanggung_jawab'])) {
                $this->setPenanggungJawab($lease, $tenant->id);
            }

            Occupancy::query()->create([
                'tenant_id' => $tenant->id,
                'unit_id' => $unit->id,
                'lease_id' => $lease->id,
                'mulai' => $tanggalMasuk->toDateString(),
                'alasan' => 'Masuk',
                'keterangan' => $data['keterangan_masuk'] ?? null,
                'dibuat_oleh' => $oleh?->id,
            ]);

            if ($jumlahAktif >= $unit->kapasitas) {
                Audit::catat('kamar', 'Penghuni ditambah melebihi kapasitas', $unit, ['kamar' => $unit->nomor, 'penghuni' => $jumlahAktif + 1, 'kapasitas' => $unit->kapasitas], $oleh);
                $this->beritahu('Kamar '.$unit->nomor.' melebihi kapasitas', ($jumlahAktif + 1).' dari '.$unit->kapasitas.' orang.', '/pengurus/kamar/'.$unit->id, 'kapasitas');
            }
            Audit::catat('penghuni', $lama ? 'Penghuni lama kembali masuk' : 'Penghuni masuk', $tenant, ['kamar' => $unit->nomor, 'tanggal' => $tanggalMasuk->toDateString()], $oleh);

            return ['tenant' => $tenant, 'lease' => $lease, 'bills' => $bills, 'gabung' => $gabung];
        });
    }

    /** BR-45 dan BR-48: pilihan AC saat sewa baru dimulai. Kamar yang AC sewaannya sudah terpasang otomatis kena sewa AC. */
    private function aturAc(Lease $lease, Unit $unit, ?string $ac, CarbonImmutable $mulai, ?User $oleh): void
    {
        if ($unit->property->jenis !== Property::KOST) {
            return;
        }
        if (! in_array($ac, [null, '', 'sewa', 'sendiri'], true)) {
            throw ValidationException::withMessages(['ac' => 'Pilihan AC tidak dikenal.']);
        }
        if ($unit->status_ac === 'sewaan' || $ac === 'sewa') {
            if ($unit->status_ac === 'sewaan' && $ac === 'sendiri') {
                throw ValidationException::withMessages(['ac' => 'Kamar ini sudah punya AC sewaan. Ubah dulu status AC kamarnya bila penghuni membawa AC sendiri.']);
            }
            $this->layanan->pasang($lease, Service::sistem(Service::SEWA_AC), $mulai, $oleh);
        } elseif ($ac === 'sendiri') {
            if ($unit->status_ac === 'bawaan') {
                throw ValidationException::withMessages(['ac' => 'Kamar ini sudah punya AC bawaan kost.']);
            }
            $this->harga->terapkanStatusAc($unit, 'penghuni', $oleh);
        }
        $lease->unsetRelation('unit');
    }

    private function setPenanggungJawab(Lease $lease, int $tenantId): void
    {
        $lease->update(['penanggung_jawab_id' => $tenantId]);
        $this->billing->pindahkanTagihan($lease, $tenantId);
    }

    /** Alasan dari Master Data; "Lainnya" wajib diberi keterangan (FR-75). */
    private function alasan(array $data, string $jenis): Reason
    {
        $alasan = Reason::query()->where('jenis', $jenis)->find($data['reason_id'] ?? 0);
        if (! $alasan || ! $alasan->aktif) {
            throw ValidationException::withMessages(['reason_id' => 'Pilih alasan.']);
        }
        if ($alasan->sistem && trim((string) ($data['keterangan'] ?? '')) === '') {
            throw ValidationException::withMessages(['keterangan' => 'Isi keterangan untuk alasan Lainnya.']);
        }

        return $alasan;
    }

    /**
     * @param  array{isi: string, mime: string, ukuran: int, nama: string}  $berkas
     */
    public function simpanDokumen(Tenant $tenant, int $documentTypeId, array $berkas, ?User $oleh): TenantDocument
    {
        return DB::transaction(function () use ($tenant, $documentTypeId, $berkas, $oleh) {
            // BR-23: dokumen lama tidak pernah ditimpa; penggantian membuat versi baru.
            $versiTerakhir = (int) TenantDocument::query()->where('tenant_id', $tenant->id)->where('document_type_id', $documentTypeId)->max('versi');
            TenantDocument::query()->where('tenant_id', $tenant->id)->where('document_type_id', $documentTypeId)->where('status', 'aktif')->update(['status' => 'diganti']);
            $doc = TenantDocument::query()->create([
                'tenant_id' => $tenant->id,
                'document_type_id' => $documentTypeId,
                'versi' => $versiTerakhir + 1,
                'status' => 'aktif',
                'path' => $this->vault->simpan($berkas['isi'], 'dokumen'),
                'mime' => $berkas['mime'],
                'ukuran' => $berkas['ukuran'],
                'uploaded_by' => $oleh?->id,
            ]);
            Audit::catat('dokumen', $versiTerakhir ? 'Dokumen diganti (versi '.($versiTerakhir + 1).')' : 'Dokumen diunggah', $tenant, ['jenis' => DocumentType::find($documentTypeId)?->nama, 'versi' => $versiTerakhir + 1], $oleh);

            return $doc;
        });
    }

    /**
     * @param  array{unit_id: int, tanggal: string, reason_id: int, keterangan?: string|null, harga_baru?: int|null, penanganan: string, pj_pengganti_id?: int|null}  $data
     */
    public function pindah(Tenant $tenant, array $data, ?User $oleh): Occupancy
    {
        $tanggal = CarbonImmutable::parse($data['tanggal'])->startOfDay();
        $alasan = $this->alasan($data, Reason::PINDAH);

        return DB::transaction(function () use ($tenant, $data, $tanggal, $alasan, $oleh) {
            $occ = Occupancy::query()->where('tenant_id', $tenant->id)->whereNull('selesai')->lockForUpdate()->first();
            if (! $occ) {
                throw new KonflikException('Penghuni ini tidak sedang tinggal di kamar mana pun.');
            }
            $tujuan = Unit::query()->with('property', 'type.riwayatHarga')->lockForUpdate()->findOrFail($data['unit_id']);
            if ($tujuan->id === $occ->unit_id) {
                throw ValidationException::withMessages(['unit_id' => 'Kamar tujuan sama dengan kamar asal.']);
            }
            if (! $tujuan->aktif || $tujuan->perbaikan) {
                throw new KonflikException('Kamar tujuan sedang tidak tersedia.');
            }
            if ($tujuan->activeOccupancies()->count() >= $tujuan->kapasitas) {
                throw new KonflikException('Kamar tujuan sudah penuh.');
            }
            if ($tanggal->lessThan($occ->mulai)) {
                throw ValidationException::withMessages(['tanggal' => 'Tanggal pindah tidak boleh sebelum tanggal masuk.']);
            }
            if (! in_array($data['penanganan'] ?? '', ['pertahankan', 'batalkan'], true)) {
                throw ValidationException::withMessages(['penanganan' => 'Pilih penanganan tagihan berjalan.']);
            }

            $leaseLama = Lease::query()->lockForUpdate()->findOrFail($occ->lease_id);
            $lainnya = $leaseLama->activeOccupancies()->where('tenant_id', '!=', $tenant->id)->get();

            $occ->update(['selesai' => $tanggal->toDateString(), 'jenis_akhir' => 'pindah', 'alasan' => $alasan->nama, 'reason_id' => $alasan->id, 'keterangan' => $data['keterangan'] ?? null]);

            $patokanBaru = $tanggal;
            if ($lainnya->isEmpty()) {
                $berjalan = $leaseLama->bills()->where('status', '!=', 'dibatalkan')
                    ->whereDate('periode_mulai', '<=', $tanggal->toDateString())
                    ->whereDate('periode_selesai', '>=', $tanggal->toDateString())->get();
                $acDisewa = $leaseLama->leaseServices()->aktif()->whereHas('service', fn ($q) => $q->where('kunci_sistem', Service::SEWA_AC))->exists();
                $layananLain = $leaseLama->leaseServices()->aktif()->whereHas('service', fn ($q) => $q->whereNull('kunci_sistem'))->with('service', 'deposit')->get();
                $this->tutupSewa($leaseLama, $tanggal, 'Penghuni pindah kamar');
                if ($data['penanganan'] === 'batalkan') {
                    foreach ($berjalan as $b) {
                        if ($b->terbayar === 0) {
                            $b->update(['status' => 'dibatalkan', 'alasan_batal' => 'Pindah kamar, ditagih di kamar baru']);
                        }
                    }
                } elseif ($berjalan->isNotEmpty()) {
                    $patokanBaru = $berjalan->max('periode_selesai')->addDay();
                }
            } elseif ($leaseLama->penanggung_jawab_id === $tenant->id) {
                $pengganti = (int) ($data['pj_pengganti_id'] ?? 0);
                if (! $lainnya->contains('tenant_id', $pengganti)) {
                    throw ValidationException::withMessages(['pj_pengganti_id' => 'Pilih penanggung jawab pengganti untuk kamar asal.']);
                }
                $this->setPenanggungJawab($leaseLama, $pengganti);
            }

            $leaseBaru = Lease::query()->where('unit_id', $tujuan->id)->where('status', 'aktif')->lockForUpdate()->first();
            $sewaBaru = ! $leaseBaru;
            if ($sewaBaru) {
                $bawaan = $tujuan->hargaPada($tanggal);
                $harga = (int) ($data['harga_baru'] ?? 0) ?: $bawaan;
                if ($harga < 0) {
                    throw ValidationException::withMessages(['harga_baru' => 'Harga harus lebih dari 0.']);
                }
                $leaseBaru = Lease::query()->create([
                    'unit_id' => $tujuan->id,
                    'penanggung_jawab_id' => $tenant->id,
                    'siklus' => $tujuan->property->siklus(),
                    'harga_khusus' => $harga === $bawaan ? null : $harga,
                    'harga_khusus_mulai' => $harga === $bawaan ? null : $tanggal->toDateString(),
                    'mulai' => $tanggal->toDateString(),
                    'tanggal_jatuh_tempo' => $patokanBaru->toDateString(),
                    'cara_bayar' => 'lunas',
                    'cicilan_jumlah' => ParameterService::ambil(ParameterService::CICILAN_JUMLAH),
                    'cicilan_jarak_bulan' => ParameterService::ambil(ParameterService::CICILAN_JARAK),
                    'status' => 'aktif',
                    'catatan' => 'Pindah dari kamar '.$occ->unit->nomor,
                ]);
            }
            // Deposit sewa ikut penghuni ke kamar baru bila sewa lamanya selesai.
            if ($lainnya->isEmpty()) {
                $leaseLama->deposits()->whereNull('lease_service_id')->whereNull('dikembalikan')->get()->each->update(['lease_id' => $leaseBaru->id]);
            }
            if ($sewaBaru) {
                $acIkut = $lainnya->isEmpty() && $acDisewa && $this->layanan->pindahkanAc($leaseLama, $leaseBaru, $oleh);
                $tujuan->refresh();
                if (! $acIkut && $tujuan->status_ac === 'sewaan') {
                    $this->layanan->pasang($leaseBaru, Service::sistem(Service::SEWA_AC), $tanggal, $oleh);
                }
                if ($lainnya->isEmpty()) {
                    $this->layanan->pindahkanLain($layananLain, $leaseBaru, $oleh);
                }
                if ($lainnya->isEmpty() && $occ->unit->status_ac === 'penghuni' && $tujuan->property->jenis === Property::KOST && $tujuan->status_ac === 'tanpa') {
                    $this->harga->terapkanStatusAc($tujuan, 'penghuni', $oleh);
                }
                $leaseBaru->unsetRelation('unit');
                if ($patokanBaru->equalTo($tanggal)) {
                    $this->billing->buatTagihanAwal($leaseBaru);
                } else {
                    $this->billing->lengkapiTagihan($leaseBaru, CarbonImmutable::today('Asia/Jakarta'));
                }
            }
            if ($lainnya->isEmpty()) {
                $this->kembalikanStatusAc($occ->unit_id, $oleh);
            }

            $baru = Occupancy::query()->create([
                'tenant_id' => $tenant->id,
                'unit_id' => $tujuan->id,
                'lease_id' => $leaseBaru->id,
                'mulai' => $tanggal->toDateString(),
                'alasan' => 'Pindah dari '.$occ->unit->nomor,
                'keterangan' => $data['keterangan'] ?? null,
                'dibuat_oleh' => $oleh?->id,
            ]);
            Audit::catat('penghuni', 'Penghuni pindah kamar', $tenant, ['dari' => $occ->unit->nomor, 'ke' => $tujuan->nomor, 'tanggal' => $tanggal->toDateString(), 'alasan' => $alasan->nama, 'penanganan' => $data['penanganan']], $oleh);

            return $baru;
        });
    }

    /**
     * @param  array{tanggal: string, reason_id: int, keterangan?: string|null, deposit?: array<int, array{potongan?: int, dikembalikan?: int, alasan_potongan?: string|null, tanggal?: string, metode?: string, bukti?: list<UploadedFile|string>}>, metode?: string|null, tanggal_deposit?: string|null, pj_pengganti_id?: int|null}  $data
     *                                                                                                                                                                                                                                                                                                                                         deposit: hanya deposit yang dicentang sudah dikembalikan, dengan kunci id deposit
     * @param  list<UploadedFile|string>  $bukti
     * @return array{tagihan_dibatalkan: int, tunggakan: int, deposit_dikembalikan: int}
     */
    public function keluar(Tenant $tenant, array $data, array $bukti, ?User $oleh): array
    {
        $tanggal = CarbonImmutable::parse($data['tanggal'])->startOfDay();
        $alasan = $this->alasan($data, Reason::KELUAR);

        return DB::transaction(function () use ($tenant, $data, $tanggal, $alasan, $oleh, $bukti) {
            $occ = Occupancy::query()->where('tenant_id', $tenant->id)->whereNull('selesai')->lockForUpdate()->first();
            if (! $occ) {
                throw new KonflikException('Penghuni ini sudah tidak tinggal di kamar mana pun.');
            }
            if ($tanggal->lessThan($occ->mulai)) {
                throw ValidationException::withMessages(['tanggal' => 'Tanggal keluar tidak boleh sebelum tanggal masuk.']);
            }
            $lease = Lease::query()->with('unit')->lockForUpdate()->findOrFail($occ->lease_id);
            $lainnya = $lease->activeOccupancies()->where('tenant_id', '!=', $tenant->id)->get();

            $occ->update(['selesai' => $tanggal->toDateString(), 'jenis_akhir' => 'keluar', 'alasan' => $alasan->nama, 'reason_id' => $alasan->id, 'keterangan' => $data['keterangan'] ?? null]);
            $tahun = ParameterService::ambil(ParameterService::MASA_SIMPAN);
            $tenant->update(['simpan_sampai' => $tanggal->addYears($tahun)->toDateString()]);

            $dibatalkan = 0;
            $dikembalikan = 0;
            if ($lainnya->isNotEmpty()) {
                if ($lease->penanggung_jawab_id === $tenant->id) {
                    $pengganti = (int) ($data['pj_pengganti_id'] ?? 0);
                    if (! $lainnya->contains('tenant_id', $pengganti)) {
                        throw ValidationException::withMessages(['pj_pengganti_id' => 'Pilih penanggung jawab pengganti untuk kamar ini.']);
                    }
                    $this->setPenanggungJawab($lease, $pengganti);
                }
            } else {
                $dibatalkan = $this->tutupSewa($lease, $tanggal, 'Penghuni keluar');
                $lease->refresh();
                $this->kembalikanStatusAc($lease->unit_id, $oleh);
                foreach ($data['deposit'] ?? [] as $id => $d) {
                    $deposit = $lease->deposits()->find($id);
                    if (! $deposit) {
                        throw ValidationException::withMessages(['deposit' => 'Deposit tidak ditemukan di sewa ini.']);
                    }
                    $dikembalikan += $this->deposit->kembalikan($deposit, Arr::except($d, 'bukti') + [
                        'tanggal' => $data['tanggal_deposit'] ?? min($tanggal, CarbonImmutable::today('Asia/Jakarta'))->toDateString(),
                        'metode' => $data['metode'] ?? 'tunai',
                    ], $d['bukti'] ?? $bukti, $oleh)->dikembalikan;
                }
            }

            $tunggakan = (int) $lease->bills()->whereIn('status', Bill::BELUM_LUNAS)->get()->sum(fn (Bill $b) => $b->sisa());
            Audit::catat('penghuni', 'Penghuni keluar', $tenant, ['kamar' => $lease->unit->nomor, 'tanggal' => $tanggal->toDateString(), 'alasan' => $alasan->nama, 'tagihan_dibatalkan' => $dibatalkan, 'deposit_dikembalikan' => $dikembalikan], $oleh);

            return ['tagihan_dibatalkan' => $dibatalkan, 'tunggakan' => $tunggakan, 'deposit_dikembalikan' => $dikembalikan];
        });
    }

    /** Menutup sewa dan membatalkan tagihan yang periodenya mulai setelah tanggal akhir (BR-19). */
    private function tutupSewa(Lease $lease, CarbonImmutable $tanggal, string $alasan): int
    {
        $lease->update(['selesai' => $tanggal->toDateString(), 'status' => 'selesai']);
        $this->layanan->tutup($lease, $tanggal);
        $batal = 0;
        foreach ($lease->bills()->whereDate('periode_mulai', '>', $tanggal->toDateString())->whereIn('status', Bill::BELUM_LUNAS)->get() as $b) {
            if ($b->terbayar === 0) {
                $b->update(['status' => 'dibatalkan', 'alasan_batal' => $alasan]);
                $batal++;
            }
        }

        return $batal;
    }

    /** BR-48: AC yang dibawa penghuni ikut pergi bersamanya, jadi kamar kembali Tanpa AC. AC sewaan tetap terpasang. */
    private function kembalikanStatusAc(int $unitId, ?User $oleh): void
    {
        $unit = Unit::query()->whereKey($unitId)->lockForUpdate()->firstOrFail();
        if ($unit->status_ac === 'penghuni') {
            $this->harga->terapkanStatusAc($unit, 'tanpa', $oleh);
        }
    }

    public function gantiPenanggungJawab(Lease $lease, Tenant $tenant, ?User $oleh): void
    {
        if (! $lease->activeOccupancies()->where('tenant_id', $tenant->id)->exists()) {
            throw ValidationException::withMessages(['penanggung_jawab_id' => 'Penanggung jawab harus penghuni aktif kamar ini.']);
        }
        DB::transaction(fn () => $this->setPenanggungJawab($lease, $tenant->id));
        Audit::catat('sewa', 'Penanggung jawab diganti', $lease, ['penghuni' => $tenant->kode], $oleh);
    }

    private function beritahu(string $judul, string $isi, string $url, string $jenis): void
    {
        $penerima = User::query()->aktif()->where('peran', User::PENGURUS)->get();
        Notification::send($penerima, new PemberitahuanSistem($judul, $isi, $url, $jenis));
    }
}
