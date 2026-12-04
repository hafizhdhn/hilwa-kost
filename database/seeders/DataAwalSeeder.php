<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\DocumentType;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * FR-55: 15 kamar kost dan 2 unit kontrakan, kategori default, jenis dokumen default, akun Pengurus dan Pemilik.
 * Aman dijalankan ulang (tanpa duplikat).
 */
class DataAwalSeeder extends Seeder
{
    public function run(): void
    {
        $kost = Property::query()->firstOrCreate(['nama' => 'Hilwa Kost', 'jenis' => 'kost'], ['catatan' => 'Kost bulanan, 3 lantai']);
        $kontrakan = Property::query()->firstOrCreate(['nama' => 'Hilwa Kontrakan', 'jenis' => 'kontrakan'], ['catatan' => 'Kontrakan tahunan']);

        foreach (['A' => 1, 'B' => 2, 'C' => 3] as $blok => $lantai) {
            foreach (range(1, 5) as $n) {
                Unit::query()->firstOrCreate(
                    ['property_id' => $kost->id, 'nomor' => $blok.$n],
                    [
                        'lantai' => $lantai,
                        'kapasitas' => in_array($n, [1, 2], true) ? 2 : 1,
                        // Kamar nomor 1 dan 2 lebih luas (kapasitas 2 orang).
                        'harga_default' => in_array($n, [1, 2], true) ? 1_250_000 : 1_100_000,
                        'fasilitas' => in_array($n, [1, 2], true) ? 'Kasur, lemari, meja, AC, kamar mandi dalam' : 'Kasur, lemari, meja, kipas angin, kamar mandi dalam',
                    ]
                );
            }
        }
        foreach (['K1', 'K2'] as $nomor) {
            Unit::query()->firstOrCreate(
                ['property_id' => $kontrakan->id, 'nomor' => $nomor],
                ['lantai' => 1, 'kapasitas' => 4, 'harga_default' => 18_000_000, 'fasilitas' => '2 kamar tidur, dapur, kamar mandi, ruang tamu']
            );
        }

        $kategori = [
            ['pemasukan', 'Sewa kamar', Category::SEWA_KAMAR],
            ['pemasukan', 'Sewa kontrakan', Category::SEWA_KONTRAKAN],
            ['pemasukan', 'Deposit (titipan)', Category::DEPOSIT],
            ['pemasukan', 'Biaya listrik tambahan', null],
            ['pemasukan', 'Lainnya', null],
            ['pengeluaran', 'Pengembalian deposit', Category::PENGEMBALIAN_DEPOSIT],
            ['pengeluaran', 'Listrik', null],
            ['pengeluaran', 'Air', null],
            ['pengeluaran', 'Internet', null],
            ['pengeluaran', 'Kebersihan', null],
            ['pengeluaran', 'Perbaikan', null],
            ['pengeluaran', 'Keamanan', null],
            ['pengeluaran', 'Lainnya', null],
        ];
        foreach ($kategori as [$jenis, $nama, $kunci]) {
            Category::query()->firstOrCreate(['jenis' => $jenis, 'nama' => $nama], ['kunci_sistem' => $kunci, 'sistem' => $kunci !== null, 'aktif' => true]);
        }

        $dokumen = ['KTP' => true, 'Kartu Keluarga' => false, 'KTM atau kartu pelajar' => false, 'SIM' => false, 'Paspor' => false, 'Surat nikah' => false, 'Surat keterangan kerja' => false, 'Lainnya' => false];
        $i = 0;
        foreach ($dokumen as $nama => $wajib) {
            DocumentType::query()->firstOrCreate(['nama' => $nama], ['wajib' => $wajib, 'aktif' => true, 'urutan' => $i++]);
        }

        foreach (Setting::BAWAAN as $kunci => $nilai) {
            if (! Setting::query()->whereKey($kunci)->exists()) {
                Setting::query()->create(['kunci' => $kunci, 'nilai' => ['v' => $nilai]]);
            }
        }

        $this->akun(User::PENGURUS, env('SEED_PENGURUS_EMAIL', 'pengurus@hilwakost.test'), env('SEED_PENGURUS_NAMA', 'Abang'), env('SEED_PENGURUS_PASSWORD'));
        $this->akun(User::PEMILIK, env('SEED_PEMILIK_EMAIL', 'pemilik@hilwakost.test'), env('SEED_PEMILIK_NAMA', 'Mamah'), env('SEED_PEMILIK_PASSWORD'));
    }

    private function akun(string $peran, string $email, string $nama, ?string $password): void
    {
        if (User::query()->where('email', $email)->exists()) {
            return;
        }
        $sandi = $password ?: Str::password(16);
        User::query()->create(['nama' => $nama, 'email' => $email, 'password' => $sandi, 'peran' => $peran, 'aktif' => true]);
        if (! $password && $this->command) {
            $this->command->warn("Akun {$peran} {$email} dibuat dengan kata sandi acak: {$sandi}");
        }
    }
}
