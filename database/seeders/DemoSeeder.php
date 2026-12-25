<?php

namespace Database\Seeders;

use App\Models\Bill;
use App\Models\Category;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Property;
use App\Models\Reason;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Services\AkunPenghuniService;
use App\Services\BillingService;
use App\Services\FileVault;
use App\Services\KendaraanService;
use App\Services\KodeGenerator;
use App\Services\PaymentService;
use App\Services\ReminderService;
use App\Services\TenancyService;
use App\Services\UploadProcessor;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Data demo FIKTIF untuk mencoba aplikasi. Semua nama, NIK (awalan 9999, tidak valid), nomor HP, dan dokumen adalah contoh
 * berlabel CONTOH, bukan data penghuni asli. Jangan jalankan di basis data produksi berisi data asli.
 */
class DemoSeeder extends Seeder
{
    private CarbonImmutable $hariIni;

    private int $nik = 0;

    public function run(): void
    {
        if (Tenant::query()->exists()) {
            $this->command?->warn('Data penghuni sudah ada, DemoSeeder dilewati.');

            return;
        }
        $this->hariIni = CarbonImmutable::today('Asia/Jakarta');
        $pengurus = User::query()->where('peran', User::PENGURUS)->first();
        Auth::setUser($pengurus);
        mt_srand(2026);

        $tenancy = app(TenancyService::class);
        $billing = app(BillingService::class);
        $bayar = app(PaymentService::class);
        $ktp = DocumentType::query()->where('nama', 'KTP')->value('id');
        $kk = DocumentType::query()->where('nama', 'Kartu Keluarga')->value('id');
        $ktm = DocumentType::query()->where('nama', 'KTM atau kartu pelajar')->value('id');

        // [kamar, nama, jk, pekerjaan, bulan lalu masuk, selisih hari jatuh tempo dari hari ini, tidak dibayar?, sebagian?]
        $kost = [
            ['A1', 'Siti Rahmawati', 'P', 'Mahasiswa UNJ', 8, 1, true, false],
            ['B2', 'Fajar Nugroho', 'L', 'Karyawan swasta', 5, 2, true, true],
            ['C3', 'Dimas Arya', 'L', 'Mahasiswa UIN Jakarta', 11, 5, true, false],
            ['B1', 'Nadia Putri', 'P', 'Perawat', 4, 6, true, false],
            ['A3', 'Rizky Pratama', 'L', 'Ojek daring', 7, -5, true, false],
            ['C2', 'Hana Wulandari', 'P', 'Guru honorer', 6, -3, true, false],
            ['A2', 'Eka Prasetyo', 'L', 'Mahasiswa UI', 9, 12, false, false],
            ['A4', 'Intan Permata', 'P', 'Kasir minimarket', 10, 15, false, false],
            ['B3', 'Yusuf Maulana', 'L', 'Teknisi', 3, 18, false, false],
            ['B5', 'Putri Ayu Lestari', 'P', 'Mahasiswa Trisakti', 13, 21, false, false],
            ['C4', 'Andi Saputra', 'L', 'Barista', 2, 24, false, false],
        ];
        foreach ($kost as [$kamar, $nama, $jk, $kerja, $bulanLalu, $selisih, $belum, $sebagian]) {
            $jt = $this->hariIni->addDays($selisih);
            $masuk = $jt->subMonthsNoOverflow($bulanLalu);
            $dok = [['document_type_id' => $ktp, 'berkas' => $this->gambarContoh('KTP', $nama)]];
            if (str_contains($kerja, 'Mahasiswa')) {
                $dok[] = ['document_type_id' => $ktm, 'berkas' => $this->gambarContoh('KTM', $nama)];
            }
            $hasil = $tenancy->tambahPenghuni($this->dataPenghuni($nama, $jk, $kerja, $kamar, $masuk) + ['deposit_jumlah' => 650_000], $dok, $pengurus);
            $billing->lengkapiTagihan($hasil['lease'], $this->hariIni);
            $this->lunasi($bayar, $hasil['lease']->id, $belum ? $jt : $this->hariIni->addYears(5), $pengurus);
            if ($sebagian) {
                $bill = Bill::query()->where('lease_id', $hasil['lease']->id)->whereIn('status', Bill::BELUM_LUNAS)->orderBy('jatuh_tempo')->first();
                $bayar->catat($bill, $bill->jumlah - 550_000, $this->hariIni->subDays(2), 'transfer', 'Dibayar sebagian dulu', [$this->gambarContoh('BUKTI TRANSFER', $nama)], $pengurus);
            }
        }

        // Contoh kendaraan, nomor token, dan akun penghuni.
        $siti = Tenant::query()->where('nama', 'Siti Rahmawati')->first();
        KendaraanService::tambah($siti, [
            ['jenis' => 'motor', 'merek_tipe' => 'Honda Beat', 'warna' => 'Hitam', 'nomor_polisi' => 'B 1234 XYZ'],
            ['jenis' => 'sepeda', 'merek_tipe' => 'Polygon', 'warna' => 'Merah'],
        ], $pengurus);
        Unit::query()->where('nomor', 'A1')->first()->update(['nomor_token_listrik' => '14012345678']);
        app(AkunPenghuniService::class)->buat($siti, $pengurus);

        // Penghuni bersama di kamar A2 (kapasitas 2): kamar menjadi penuh.
        $a2 = Unit::query()->where('nomor', 'A2')->first();
        $tenancy->tambahPenghuni($this->dataPenghuni('Yoga Firmansyah', 'L', 'Mahasiswa UI', 'A2', $this->hariIni->subMonths(3)), [['document_type_id' => $ktp, 'berkas' => $this->gambarContoh('KTP', 'Yoga Firmansyah')]], $pengurus);

        // Contoh pindah kamar: Galih masuk B4 lalu pindah ke C1.
        $galih = $tenancy->tambahPenghuni($this->dataPenghuni('Galih Ramadhan', 'L', 'Desainer lepas', 'B4', $this->hariIni->subMonths(9)->addDays(9)) + ['deposit_jumlah' => 550_000], [['document_type_id' => $ktp, 'berkas' => $this->gambarContoh('KTP', 'Galih Ramadhan')]], $pengurus);
        $tglPindah = $this->hariIni->subMonths(2)->addDays(9);
        $billing->lengkapiTagihan($galih['lease'], $tglPindah);
        $this->lunasi($bayar, $galih['lease']->id, $tglPindah, $pengurus);
        $tenancy->pindah($galih['tenant'], ['unit_id' => Unit::query()->where('nomor', 'C1')->value('id'), 'tanggal' => $tglPindah->toDateString(), 'reason_id' => $this->alasan('pindah', 'Permintaan penghuni'), 'keterangan' => 'Pindah ke lantai 3 yang lebih luas', 'penanganan' => 'pertahankan'], $pengurus);
        $leaseC1 = $galih['tenant']->fresh()->activeOccupancy->lease;
        $billing->lengkapiTagihan($leaseC1, $this->hariIni);
        $this->lunasi($bayar, $leaseC1->id, $this->hariIni->addYears(5), $pengurus);

        // Contoh keluar: Lestari (A5) dan Rendi (C5). A5, B4, C5 menjadi kamar kosong.
        foreach ([['A5', 'Lestari Handayani', 'P', 'Mahasiswa UNJ', 20, 3, 625_000, 0], ['C5', 'Rendi Kurniawan', 'L', 'Karyawan swasta', 8, 1, 550_000, 150_000]] as [$kamar, $nama, $jk, $kerja, $bulan, $keluarBulanLalu, $deposit, $potong]) {
            $h = $tenancy->tambahPenghuni($this->dataPenghuni($nama, $jk, $kerja, $kamar, $this->hariIni->subMonths($bulan)->addDays(4)) + ['deposit_jumlah' => $deposit], [['document_type_id' => $ktp, 'berkas' => $this->gambarContoh('KTP', $nama)], ['document_type_id' => $kk, 'berkas' => $this->gambarContoh('KK', $nama)]], $pengurus);
            $tglKeluar = $this->hariIni->subMonths($keluarBulanLalu)->addDays(3);
            $billing->lengkapiTagihan($h['lease'], $tglKeluar->subDays(36));
            $this->lunasi($bayar, $h['lease']->id, $this->hariIni->addYears(5), $pengurus);
            $tenancy->keluar($h['tenant'], ['tanggal' => $tglKeluar->toDateString(), 'reason_id' => $this->alasan('keluar', $potong ? 'Pindah kota/kerja' : 'Lulus'), 'keterangan' => 'Kamar sudah dicek, kunci dikembalikan', 'deposit' => [$h['lease']->deposits()->whereNull('lease_service_id')->value('id') => ['potongan' => $potong, 'alasan_potongan' => $potong ? 'Ganti kunci lemari yang hilang' : null]], 'metode' => 'tunai'], [], $pengurus);
        }

        // Kontrakan: K1 dicicil 25% (cicilan ke-3 jatuh tempo 28 hari lagi), K2 lunas sekaligus.
        $k1Jt = $this->hariIni->addDays(28)->subMonthsNoOverflow(6);
        $k1 = $tenancy->tambahPenghuni($this->dataPenghuni('Budi Santoso', 'L', 'Pedagang', 'K1', $k1Jt) + ['cara_bayar' => 'cicil', 'deposit_jumlah' => 4_500_000], [['document_type_id' => $ktp, 'berkas' => $this->gambarContoh('KTP', 'Budi Santoso')], ['document_type_id' => $kk, 'berkas' => $this->gambarContoh('KK', 'Budi Santoso')]], $pengurus);
        $this->lunasi($bayar, $k1['lease']->id, $this->hariIni, $pengurus);
        $tenancy->tambahPenghuni($this->dataPenghuni('Sri Wahyuni', 'P', 'Ibu rumah tangga', 'K1', $k1Jt), [['document_type_id' => $ktp, 'berkas' => $this->gambarContoh('KTP', 'Sri Wahyuni')]], $pengurus);

        $k2 = $tenancy->tambahPenghuni($this->dataPenghuni('Ahmad Fauzi', 'L', 'PNS', 'K2', $this->hariIni->subMonths(5)->addDays(11)) + ['deposit_jumlah' => 9_000_000], [['document_type_id' => $ktp, 'berkas' => $this->gambarContoh('KTP', 'Ahmad Fauzi')], ['document_type_id' => $kk, 'berkas' => $this->gambarContoh('KK', 'Ahmad Fauzi')]], $pengurus);
        $this->lunasi($bayar, $k2['lease']->id, $this->hariIni->addYears(5), $pengurus);

        // Dua penghuni belum punya KTP aktif (contoh Perlu tindakan): dokumennya diarsipkan.
        foreach (['Hana Wulandari', 'Eka Prasetyo'] as $nama) {
            Tenant::query()->where('nama', $nama)->first()?->documents()->update(['status' => 'diarsip']);
        }

        $this->pengeluaran($pengurus);
        $this->pemasukanLain($pengurus);

        app(ReminderService::class)->kirim($this->hariIni);
        $this->command?->info('Data demo fiktif selesai dibuat.');
    }

    /** @return array<string, mixed> */
    private function dataPenghuni(string $nama, string $jk, string $kerja, string $kamar, CarbonImmutable $masuk): array
    {
        $this->nik++;
        $depan = strtolower(explode(' ', $nama)[0]);

        return [
            'nama' => $nama,
            'nik' => '9999'.str_pad((string) (100000000000 + $this->nik * 7919), 12, '0', STR_PAD_LEFT),
            'no_kk' => '9999'.str_pad((string) (200000000000 + $this->nik * 104729), 12, '0', STR_PAD_LEFT),
            'tempat_lahir' => ['Jakarta', 'Bandung', 'Bogor', 'Bekasi', 'Tegal', 'Padang', 'Medan'][$this->nik % 7],
            'tanggal_lahir' => CarbonImmutable::create(1995 + $this->nik % 9, 1 + $this->nik % 12, 1 + $this->nik % 27)->toDateString(),
            'jenis_kelamin' => $jk,
            'no_hp' => '0812000'.str_pad((string) (10000 + $this->nik * 37), 5, '0', STR_PAD_LEFT),
            'alamat_asal' => 'Jl. Contoh No. '.$this->nik.', Kota Contoh (data fiktif)',
            'pekerjaan' => $kerja,
            'kontak_darurat' => ['nama' => 'Keluarga '.ucfirst($depan), 'hubungan' => 'Orang tua', 'no_hp' => '6281300'.str_pad((string) (20000 + $this->nik * 41), 5, '0', STR_PAD_LEFT)],
            'persetujuan_at' => $masuk->toDateString(),
            'unit_id' => Unit::query()->where('nomor', $kamar)->value('id'),
            'tanggal_masuk' => $masuk->toDateString(),
            'metode_deposit' => 'tunai',
            'catatan' => 'Data contoh (fiktif)',
        ];
    }

    private function alasan(string $jenis, string $nama): int
    {
        return (int) Reason::query()->where('jenis', $jenis)->where('nama', $nama)->value('id');
    }

    /** Lunasi semua tagihan sewa yang jatuh tempo sebelum $sebelum. */
    private function lunasi(PaymentService $bayar, int $leaseId, CarbonImmutable $sebelum, User $oleh): void
    {
        $bills = Bill::query()->where('lease_id', $leaseId)->whereIn('status', Bill::BELUM_LUNAS)
            ->whereDate('jatuh_tempo', '<', $sebelum->toDateString())->whereDate('jatuh_tempo', '<=', $this->hariIni->addDays(40)->toDateString())
            ->orderBy('jatuh_tempo')->orderBy('cicilan_ke')->get();
        foreach ($bills as $b) {
            $b->refresh();
            if (! in_array($b->status, Bill::BELUM_LUNAS, true)) {
                continue;
            }
            $tgl = min($b->jatuh_tempo->subDays(mt_rand(0, 3)), $this->hariIni);
            $metode = ['transfer', 'transfer', 'tunai', 'qris'][mt_rand(0, 3)];
            $berkas = mt_rand(0, 9) < 8 ? [$this->gambarContoh('BUKTI '.strtoupper($metode), $b->kode)] : [];
            $bayar->catat($b, $b->sisa(), $tgl, $metode, null, $berkas, $oleh);
        }
    }

    private function pengeluaran(User $oleh): void
    {
        $kost = Property::query()->where('jenis', 'kost')->value('id');
        $kontrakan = Property::query()->where('jenis', 'kontrakan')->value('id');
        $kat = Category::query()->where('jenis', 'pengeluaran')->pluck('id', 'nama');
        $vault = app(FileVault::class);
        $upload = app(UploadProcessor::class);

        for ($m = 12; $m >= 0; $m--) {
            $bulan = $this->hariIni->subMonthsNoOverflow($m)->startOfMonth();
            $daftar = [
                [$kost, 'Listrik', 'PLN (token dan tagihan)', 1_150_000 + mt_rand(0, 8) * 25_000, 2],
                [$kost, 'Air', 'PAM Jaya', 280_000 + mt_rand(0, 4) * 10_000, 3],
                [$kost, 'Kebersihan', 'Petugas kebersihan', 200_000, 1],
                [$kost, 'Internet', 'Penyedia internet', 350_000, 10],
                [null, 'Keamanan', 'Iuran keamanan RT', 100_000, 15],
                [$kontrakan, 'Air', 'PAM Jaya', 120_000 + mt_rand(0, 3) * 10_000, 9],
            ];
            if ($m % 3 === 1) {
                $daftar[] = [$kost, 'Perbaikan', 'Tukang servis AC', 350_000 + mt_rand(0, 6) * 50_000, 20];
            }
            foreach ($daftar as $i => [$prop, $kategori, $ke, $jumlah, $hari]) {
                $tgl = $bulan->addDays($hari - 1);
                if ($tgl->greaterThan($this->hariIni)) {
                    continue;
                }
                $e = Expense::query()->create([
                    'kode' => KodeGenerator::buat('PL', $tgl),
                    'tanggal' => $tgl->toDateString(),
                    'property_id' => $prop,
                    'category_id' => $kat[$kategori],
                    'dibayar_ke' => $ke,
                    'metode' => $i % 2 ? 'tunai' : 'transfer',
                    'jumlah' => $jumlah,
                    'keterangan' => $kategori.' '.Format::bulanTahun($tgl),
                    'dicatat_oleh' => $oleh->id,
                ]);
                // Tiga transaksi bulan ini sengaja tanpa bukti (contoh label Bukti belum ada).
                if (! ($m === 0 && $i < 3)) {
                    $b = $upload->proses($this->gambarContoh('STRUK '.strtoupper($kategori), $e->kode));
                    $e->attachments()->create(['path' => $vault->simpan($b['isi'], 'bukti'), 'nama_asli' => 'struk.jpg', 'mime' => $b['mime'], 'ukuran' => $b['ukuran'], 'uploaded_by' => $oleh->id]);
                }
            }
        }
    }

    private function pemasukanLain(User $oleh): void
    {
        $kost = Property::query()->where('jenis', 'kost')->value('id');
        $kat = Category::query()->where('jenis', 'pemasukan')->where('nama', 'Biaya listrik tambahan')->value('id');
        foreach ([1, 2, 4] as $m) {
            $tgl = $this->hariIni->subMonthsNoOverflow($m)->startOfMonth()->addDays(14);
            Income::query()->create([
                'kode' => KodeGenerator::buat('PM', $tgl), 'tanggal' => $tgl->toDateString(), 'property_id' => $kost,
                'unit_id' => Unit::query()->where('nomor', 'A1')->value('id'), 'category_id' => $kat, 'sumber' => 'manual',
                'metode' => 'tunai', 'jumlah' => 75_000, 'keterangan' => 'Tambahan listrik pemakaian rice cooker dan setrika', 'dicatat_oleh' => $oleh->id,
            ]);
        }
    }

    /** Gambar contoh berlabel CONTOH (bukan dokumen asli). */
    private function gambarContoh(string $judul, string $nama): string
    {
        $w = 960;
        $h = 600;
        $img = imagecreatetruecolor($w, $h);
        $krem = imagecolorallocate($img, 246, 243, 238);
        $teal = imagecolorallocate($img, 12, 58, 58);
        $emas = imagecolorallocate($img, 138, 106, 58);
        $abu = imagecolorallocate($img, 120, 120, 120);
        imagefilledrectangle($img, 0, 0, $w, $h, $krem);
        imagefilledrectangle($img, 0, 0, $w, 90, $teal);
        imagerectangle($img, 20, 110, $w - 20, $h - 20, $emas);
        $font = 5;
        imagestring($img, $font, 40, 35, 'CONTOH '.$judul.'  (DATA FIKTIF, BUKAN DOKUMEN ASLI)', $krem);
        imagestring($img, $font, 60, 160, 'Nama : '.$nama, $teal);
        imagestring($img, $font, 60, 200, 'Dibuat untuk demo aplikasi Hilwa Kost', $abu);
        for ($i = 0; $i < 6; $i++) {
            imagefilledrectangle($img, 60, 260 + $i * 45, 60 + mt_rand(300, 780), 280 + $i * 45, imagecolorallocate($img, 210, 200, 185));
        }
        $path = tempnam(sys_get_temp_dir(), 'contoh-').'.jpg';
        imagejpeg($img, $path, 80);
        imagedestroy($img);

        return $path;
    }
}
