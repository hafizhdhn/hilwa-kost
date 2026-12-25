<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\DocumentType;
use App\Models\Facility;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\UnitType;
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
        // Data yang sudah pernah diatur Pengurus (nama diganti atau dihapus) tidak dibuat ulang saat server menyala.
        if (Property::query()->doesntExist()) {
            $this->kamar();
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
        $kategoriKosong = Category::query()->doesntExist();
        foreach ($kategori as [$jenis, $nama, $kunci]) {
            if (! $kategoriKosong && ($kunci === null || Category::query()->where('kunci_sistem', $kunci)->exists())) {
                continue;
            }
            Category::query()->firstOrCreate(['jenis' => $jenis, 'nama' => $nama], ['kunci_sistem' => $kunci, 'sistem' => $kunci !== null, 'aktif' => true]);
        }

        $dokumen = ['KTP' => true, 'Kartu Keluarga' => false, 'KTM atau kartu pelajar' => false, 'SIM' => false, 'Paspor' => false, 'Surat nikah' => false, 'Surat keterangan kerja' => false, 'Lainnya' => false];
        $i = 0;
        foreach (DocumentType::query()->exists() ? [] : $dokumen as $nama => $wajib) {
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

    private function kamar(): void
    {
        $kost = Property::query()->create(['nama' => 'Hilwa Kost', 'jenis' => 'kost', 'catatan' => 'Kost bulanan, 3 lantai']);
        $kontrakan = Property::query()->create(['nama' => 'Hilwa Kontrakan', 'jenis' => 'kontrakan', 'catatan' => 'Kontrakan tahunan']);
        $tipe = UnitType::query()->whereNotNull('kunci_sistem')->pluck('id', 'kunci_sistem');
        $fasilitas = fn (string ...$nama) => array_map(fn ($n) => Facility::query()->firstOrCreate(['nama' => $n], ['aktif' => true])->id, $nama);
        $isiKamar = $fasilitas('Kasur', 'Lemari', 'Kipas angin', 'Kamar mandi dalam');
        $isiUnit = $fasilitas('2 kamar tidur', 'Ruang tamu', 'Dapur', 'Kamar mandi dalam');

        foreach (['A' => 1, 'B' => 2, 'C' => 3] as $blok => $lantai) {
            foreach (range(1, 5) as $n) {
                // Kamar nomor 1 dan 2 lebih luas. Status AC awal Tanpa AC, diatur Pengurus di halaman kamar.
                $luas = $n <= 2;
                Unit::query()->create(['property_id' => $kost->id, 'unit_type_id' => $tipe['non_ac'], 'nomor' => $blok.$n, 'lantai' => $lantai, 'kapasitas' => $luas ? 2 : 1])
                    ->facilities()->sync($isiKamar);
            }
        }
        foreach (['K1', 'K2'] as $nomor) {
            Unit::query()->create(['property_id' => $kontrakan->id, 'unit_type_id' => $tipe['kontrakan'], 'nomor' => $nomor, 'lantai' => 1, 'kapasitas' => 4])
                ->facilities()->sync($isiUnit);
        }
    }

    private function akun(string $peran, string $email, string $nama, ?string $password): void
    {
        // Cukup satu akun awal per peran. Akun yang emailnya sudah diganti tidak dibuat ulang dengan kata sandi awal.
        if (User::query()->where('peran', $peran)->orWhere('email', $email)->exists()) {
            return;
        }
        $sandi = $password ?: Str::password(16);
        User::query()->create(['nama' => $nama, 'email' => $email, 'password' => $sandi, 'peran' => $peran, 'aktif' => true]);
        if (! $password && $this->command) {
            $this->command->warn("Akun {$peran} {$email} dibuat dengan kata sandi acak: {$sandi}");
        }
    }
}
