<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Category;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Lease;
use App\Models\Occupancy;
use App\Models\Property;
use App\Models\Setting;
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
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{document_type_id: int, berkas: UploadedFile|string}>  $dokumen
     * @return array{tenant: Tenant, lease: Lease, bills: list<Bill>, gabung: bool}
     */
    public function tambahPenghuni(array $data, array $dokumen, ?User $oleh): array
    {
        $tanggalMasuk = CarbonImmutable::parse($data['tanggal_masuk'])->startOfDay();
        $unit = Unit::query()->with('property')->findOrFail($data['unit_id']);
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

            foreach ($berkas as $b) {
                $this->simpanDokumen($tenant, $b['type'], $b['b'], $oleh);
            }

            $lease = Lease::query()->where('unit_id', $unit->id)->where('status', 'aktif')->lockForUpdate()->first();
            $gabung = (bool) $lease;
            $bills = [];
            if (! $lease) {
                $harga = (int) ($data['harga'] ?? $unit->harga_default);
                if ($harga <= 0) {
                    throw ValidationException::withMessages(['harga' => 'Harga harus lebih dari 0.']);
                }
                $siklus = $unit->property->siklus();
                $deposit = (int) ($data['deposit_jumlah'] ?? 0);
                $lease = Lease::query()->create([
                    'unit_id' => $unit->id,
                    'penanggung_jawab_id' => $tenant->id,
                    'siklus' => $siklus,
                    'harga' => $harga,
                    'mulai' => $tanggalMasuk->toDateString(),
                    'tanggal_jatuh_tempo' => CarbonImmutable::parse($data['tanggal_jatuh_tempo'] ?? $tanggalMasuk)->toDateString(),
                    'cara_bayar' => $siklus === 'tahunan' && ($data['cara_bayar'] ?? 'lunas') === 'cicil_25' ? 'cicil_25' : 'lunas',
                    'deposit_jumlah' => $deposit,
                    'deposit_persen' => $deposit > 0 ? round($deposit / $harga * 100, 2) : null,
                    'status' => 'aktif',
                    'catatan' => $data['catatan_sewa'] ?? null,
                ]);
                $bills = $this->billing->buatTagihanAwal($lease, $data['tanggal_cicilan'] ?? null);
                if ($deposit > 0) {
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
                $lease->update(['penanggung_jawab_id' => $tenant->id]);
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
     * @param  array{unit_id: int, tanggal: string, alasan: string, keterangan?: string|null, harga_baru?: int|null, penanganan: string, pj_pengganti_id?: int|null}  $data
     */
    public function pindah(Tenant $tenant, array $data, ?User $oleh): Occupancy
    {
        $tanggal = CarbonImmutable::parse($data['tanggal'])->startOfDay();

        return DB::transaction(function () use ($tenant, $data, $tanggal, $oleh) {
            $occ = Occupancy::query()->where('tenant_id', $tenant->id)->whereNull('selesai')->lockForUpdate()->first();
            if (! $occ) {
                throw new KonflikException('Penghuni ini tidak sedang tinggal di kamar mana pun.');
            }
            $tujuan = Unit::query()->with('property')->lockForUpdate()->findOrFail($data['unit_id']);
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

            $occ->update(['selesai' => $tanggal->toDateString(), 'jenis_akhir' => 'pindah', 'alasan' => mb_substr($data['alasan'], 0, 50), 'keterangan' => $data['keterangan'] ?? null]);

            $depositPindah = 0;
            $patokanBaru = $tanggal;
            if ($lainnya->isEmpty()) {
                $berjalan = $leaseLama->bills()->where('status', '!=', 'dibatalkan')
                    ->whereDate('periode_mulai', '<=', $tanggal->toDateString())
                    ->whereDate('periode_selesai', '>=', $tanggal->toDateString())->get();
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
                $depositPindah = $leaseLama->deposit_jumlah;
                if ($depositPindah > 0) {
                    $leaseLama->update(['deposit_jumlah' => 0, 'catatan' => trim(($leaseLama->catatan ?? '').' Deposit '.\App\Support\Format::rupiah($depositPindah).' dipindah ke sewa kamar '.$tujuan->nomor.'.')]);
                }
            } elseif ($leaseLama->penanggung_jawab_id === $tenant->id) {
                $pengganti = (int) ($data['pj_pengganti_id'] ?? 0);
                if (! $lainnya->contains('tenant_id', $pengganti)) {
                    throw ValidationException::withMessages(['pj_pengganti_id' => 'Pilih penanggung jawab pengganti untuk kamar asal.']);
                }
                $leaseLama->update(['penanggung_jawab_id' => $pengganti]);
            }

            $leaseBaru = Lease::query()->where('unit_id', $tujuan->id)->where('status', 'aktif')->lockForUpdate()->first();
            if ($leaseBaru) {
                if ($depositPindah > 0) {
                    $leaseBaru->increment('deposit_jumlah', $depositPindah);
                }
            } else {
                $harga = (int) ($data['harga_baru'] ?? 0) ?: $tujuan->harga_default;
                $leaseBaru = Lease::query()->create([
                    'unit_id' => $tujuan->id,
                    'penanggung_jawab_id' => $tenant->id,
                    'siklus' => $tujuan->property->siklus(),
                    'harga' => $harga,
                    'mulai' => $tanggal->toDateString(),
                    'tanggal_jatuh_tempo' => $patokanBaru->toDateString(),
                    'cara_bayar' => 'lunas',
                    'deposit_jumlah' => $depositPindah,
                    'deposit_persen' => $depositPindah > 0 ? round($depositPindah / $harga * 100, 2) : null,
                    'status' => 'aktif',
                    'catatan' => 'Pindah dari kamar '.$occ->unit->nomor,
                ]);
                if ($patokanBaru->equalTo($tanggal)) {
                    $this->billing->buatTagihanAwal($leaseBaru);
                } else {
                    $this->billing->lengkapiTagihan($leaseBaru, CarbonImmutable::today('Asia/Jakarta'));
                }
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
            Audit::catat('penghuni', 'Penghuni pindah kamar', $tenant, ['dari' => $occ->unit->nomor, 'ke' => $tujuan->nomor, 'tanggal' => $tanggal->toDateString(), 'alasan' => $data['alasan'], 'penanganan' => $data['penanganan']], $oleh);

            return $baru;
        });
    }

    /**
     * @param  array{tanggal: string, alasan: string, keterangan?: string|null, deposit_dikembalikan?: int|null, deposit_potongan?: int|null, alasan_potongan?: string|null, metode?: string|null, pj_pengganti_id?: int|null}  $data
     * @param  list<UploadedFile|string>  $bukti
     * @return array{tagihan_dibatalkan: int, tunggakan: int, deposit_dikembalikan: int}
     */
    public function keluar(Tenant $tenant, array $data, array $bukti, ?User $oleh): array
    {
        $tanggal = CarbonImmutable::parse($data['tanggal'])->startOfDay();
        $buktiDiproses = array_map(fn ($b) => $this->upload->proses($b, 'bukti'), $bukti);

        return DB::transaction(function () use ($tenant, $data, $tanggal, $oleh, $buktiDiproses) {
            $occ = Occupancy::query()->where('tenant_id', $tenant->id)->whereNull('selesai')->lockForUpdate()->first();
            if (! $occ) {
                throw new KonflikException('Penghuni ini sudah tidak tinggal di kamar mana pun.');
            }
            if ($tanggal->lessThan($occ->mulai)) {
                throw ValidationException::withMessages(['tanggal' => 'Tanggal keluar tidak boleh sebelum tanggal masuk.']);
            }
            $lease = Lease::query()->with('unit')->lockForUpdate()->findOrFail($occ->lease_id);
            $lainnya = $lease->activeOccupancies()->where('tenant_id', '!=', $tenant->id)->get();

            $occ->update(['selesai' => $tanggal->toDateString(), 'jenis_akhir' => 'keluar', 'alasan' => mb_substr($data['alasan'], 0, 50), 'keterangan' => $data['keterangan'] ?? null]);
            $tahun = (int) Setting::ambil('masa_simpan_tahun', 2);
            $tenant->update(['simpan_sampai' => $tanggal->addYears($tahun)->toDateString()]);

            $dibatalkan = 0;
            $dikembalikan = 0;
            if ($lainnya->isNotEmpty()) {
                if ($lease->penanggung_jawab_id === $tenant->id) {
                    $pengganti = (int) ($data['pj_pengganti_id'] ?? 0);
                    if (! $lainnya->contains('tenant_id', $pengganti)) {
                        throw ValidationException::withMessages(['pj_pengganti_id' => 'Pilih penanggung jawab pengganti untuk kamar ini.']);
                    }
                    $lease->update(['penanggung_jawab_id' => $pengganti]);
                }
            } else {
                $dibatalkan = $this->tutupSewa($lease, $tanggal, 'Penghuni keluar');
                $deposit = (int) $lease->deposit_jumlah;
                $potongan = (int) ($data['deposit_potongan'] ?? 0);
                $dikembalikan = (int) ($data['deposit_dikembalikan'] ?? max(0, $deposit - $potongan));
                if ($potongan < 0 || $dikembalikan < 0 || $potongan + $dikembalikan > $deposit) {
                    throw ValidationException::withMessages(['deposit_dikembalikan' => 'Pengembalian dan potongan tidak boleh melebihi deposit '.\App\Support\Format::rupiah($deposit).'.']);
                }
                if ($potongan > 0 && trim((string) ($data['alasan_potongan'] ?? '')) === '') {
                    throw ValidationException::withMessages(['alasan_potongan' => 'Alasan potongan deposit wajib diisi.']);
                }
                if ($deposit > 0) {
                    $lease->update(['deposit_dikembalikan' => $dikembalikan, 'deposit_potongan' => $potongan, 'alasan_potongan' => $data['alasan_potongan'] ?? null]);
                }
                if ($dikembalikan > 0) {
                    $expense = Expense::query()->create([
                        'kode' => KodeGenerator::buat('PL', $tanggal),
                        'tanggal' => $tanggal->toDateString(),
                        'property_id' => $lease->unit->property_id,
                        'unit_id' => $lease->unit_id,
                        'lease_id' => $lease->id,
                        'category_id' => Category::sistem(Category::PENGEMBALIAN_DEPOSIT)->id,
                        'dibayar_ke' => $tenant->nama,
                        'metode' => $data['metode'] ?? 'tunai',
                        'jumlah' => $dikembalikan,
                        'keterangan' => 'Pengembalian deposit '.$lease->unit->namaLengkap().($potongan > 0 ? ', dipotong '.\App\Support\Format::rupiah($potongan).': '.$data['alasan_potongan'] : ''),
                        'dicatat_oleh' => $oleh?->id,
                    ]);
                    foreach ($buktiDiproses as $b) {
                        Attachment::query()->create([
                            'attachable_type' => (new Expense)->getMorphClass(),
                            'attachable_id' => $expense->id,
                            'path' => $this->vault->simpan($b['isi'], 'bukti'),
                            'nama_asli' => $b['nama'],
                            'mime' => $b['mime'],
                            'ukuran' => $b['ukuran'],
                            'uploaded_by' => $oleh?->id,
                        ]);
                    }
                }
            }

            $tunggakan = (int) $lease->bills()->whereIn('status', Bill::BELUM_LUNAS)->get()->sum(fn (Bill $b) => $b->sisa());
            Audit::catat('penghuni', 'Penghuni keluar', $tenant, ['kamar' => $lease->unit->nomor, 'tanggal' => $tanggal->toDateString(), 'alasan' => $data['alasan'], 'tagihan_dibatalkan' => $dibatalkan, 'deposit_dikembalikan' => $dikembalikan], $oleh);

            return ['tagihan_dibatalkan' => $dibatalkan, 'tunggakan' => $tunggakan, 'deposit_dikembalikan' => $dikembalikan];
        });
    }

    /** Menutup sewa dan membatalkan tagihan yang periodenya mulai setelah tanggal akhir (BR-19). */
    private function tutupSewa(Lease $lease, CarbonImmutable $tanggal, string $alasan): int
    {
        $lease->update(['selesai' => $tanggal->toDateString(), 'status' => 'selesai']);
        $batal = 0;
        foreach ($lease->bills()->whereDate('periode_mulai', '>', $tanggal->toDateString())->whereIn('status', Bill::BELUM_LUNAS)->get() as $b) {
            if ($b->terbayar === 0) {
                $b->update(['status' => 'dibatalkan', 'alasan_batal' => $alasan]);
                $batal++;
            }
        }

        return $batal;
    }

    public function gantiPenanggungJawab(Lease $lease, Tenant $tenant, ?User $oleh): void
    {
        if (! $lease->activeOccupancies()->where('tenant_id', $tenant->id)->exists()) {
            throw ValidationException::withMessages(['penanggung_jawab_id' => 'Penanggung jawab harus penghuni aktif kamar ini.']);
        }
        $lease->update(['penanggung_jawab_id' => $tenant->id]);
        Audit::catat('sewa', 'Penanggung jawab diganti', $lease, ['penghuni' => $tenant->kode], $oleh);
    }

    private function beritahu(string $judul, string $isi, string $url, string $jenis): void
    {
        $penerima = User::query()->aktif()->where('peran', User::PENGURUS)->get();
        Notification::send($penerima, new PemberitahuanSistem($judul, $isi, $url, $jenis));
    }
}
