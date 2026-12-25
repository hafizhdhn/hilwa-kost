<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Parameter Kost (FR-68, BR-43): satu tempat untuk aturan yang bisa berubah, lengkap dengan batasnya.
 * Perubahan berlaku ke depan; yang sudah dibuat atau terkirim tidak berubah.
 */
final class ParameterService
{
    public const TAGIHAN_KOST = 'tagihan_kost_hari';

    public const TAGIHAN_KONTRAKAN = 'tagihan_kontrakan_hari';

    public const CICILAN_JUMLAH = 'cicilan_jumlah';

    public const CICILAN_JARAK = 'cicilan_jarak_bulan';

    public const DEPOSIT_MIN = 'deposit_min_persen';

    public const DEPOSIT_MAKS = 'deposit_maks_persen';

    public const PENGINGAT_KOST = 'pengingat_kost';

    public const PENGINGAT_KONTRAKAN = 'pengingat_kontrakan';

    public const INTERVAL_TELAT = 'interval_telat_hari';

    public const POPUP = 'popup_hari';

    public const UNDANGAN = 'undangan_jam';

    public const RESET = 'reset_menit';

    public const AKUN_NONAKTIF = 'akun_nonaktif_hari';

    public const MASA_SIMPAN = 'masa_simpan_tahun';

    public const PERINGATAN_HAPUS = 'peringatan_hapus_hari';

    /** Pilihan "satu bulan sebelumnya" pada pengingat kontrakan. */
    public const SEBULAN = '1b';

    /** H-1 bulan paling jauh 31 hari sebelum jatuh tempo. */
    private const HARI_SEBULAN = 31;

    /**
     * @var array<string, array{kelompok: string, label: string, penjelasan: string, bawaan: mixed, satuan: string, jenis?: string, min: int, maks: int, berlaku: string}>
     */
    public const DAFTAR = [
        self::TAGIHAN_KOST => ['kelompok' => 'Sewa dan tagihan', 'label' => 'Tagihan kost dibuat', 'penjelasan' => 'Berapa hari sebelum jatuh tempo tagihan bulanan dibuat otomatis.', 'bawaan' => 14, 'satuan' => 'hari', 'akhiran' => 'hari sebelum jatuh tempo', 'min' => 7, 'maks' => 60, 'berlaku' => 'Dipakai saat tagihan berikutnya dibuat.'],
        self::TAGIHAN_KONTRAKAN => ['kelompok' => 'Sewa dan tagihan', 'label' => 'Tagihan kontrakan dibuat', 'penjelasan' => 'Berapa hari sebelum jatuh tempo tagihan tahunan dibuat otomatis.', 'bawaan' => 70, 'satuan' => 'hari', 'akhiran' => 'hari sebelum jatuh tempo', 'min' => 35, 'maks' => 120, 'berlaku' => 'Dipakai saat tagihan berikutnya dibuat.'],
        self::CICILAN_JUMLAH => ['kelompok' => 'Sewa dan tagihan', 'label' => 'Cicilan kontrakan', 'penjelasan' => 'Harga setahun dibagi rata sebanyak ini.', 'bawaan' => 4, 'satuan' => 'kali', 'akhiran' => 'kali', 'min' => 2, 'maks' => 12, 'berlaku' => 'Dipakai sewa kontrakan baru. Sewa yang sudah berjalan tidak berubah.'],
        self::CICILAN_JARAK => ['kelompok' => 'Sewa dan tagihan', 'label' => 'Jarak antar cicilan', 'penjelasan' => 'Jumlah cicilan dikali jarak paling banyak 12 bulan.', 'bawaan' => 3, 'satuan' => 'bulan', 'akhiran' => 'bulan', 'min' => 1, 'maks' => 6, 'berlaku' => 'Dipakai sewa kontrakan baru. Sewa yang sudah berjalan tidak berubah.'],
        self::DEPOSIT_MIN => ['kelompok' => 'Deposit sewa', 'label' => 'Paling sedikit', 'penjelasan' => 'Batas bawah deposit sewa. Di luar batas tetap bisa disimpan dengan peringatan.', 'bawaan' => 25, 'satuan' => 'persen', 'akhiran' => '% dari harga sewa', 'min' => 0, 'maks' => 100, 'berlaku' => 'Dipakai saat mengisi deposit berikutnya.'],
        self::DEPOSIT_MAKS => ['kelompok' => 'Deposit sewa', 'label' => 'Paling banyak', 'penjelasan' => 'Batas atas deposit sewa. Di luar batas tetap bisa disimpan dengan peringatan.', 'bawaan' => 50, 'satuan' => 'persen', 'akhiran' => '% dari harga sewa', 'min' => 0, 'maks' => 100, 'berlaku' => 'Dipakai saat mengisi deposit berikutnya.'],
        self::PENGINGAT_KOST => ['kelompok' => 'Pengingat jatuh tempo', 'label' => 'Kost', 'penjelasan' => 'Hari pengiriman sebelum jatuh tempo.', 'bawaan' => [5, 1], 'satuan' => 'hari', 'jenis' => 'pengingat', 'pilihan_maks' => 3, 'min' => 1, 'maks' => 14, 'berlaku' => 'Dipakai mulai pengiriman berikutnya.'],
        self::PENGINGAT_KONTRAKAN => ['kelompok' => 'Pengingat jatuh tempo', 'label' => 'Kontrakan', 'penjelasan' => 'Hari pengiriman sebelum jatuh tempo, termasuk tiap cicilan.', 'bawaan' => [self::SEBULAN, 5, 1], 'satuan' => 'hari', 'jenis' => 'pengingat', 'pilihan_maks' => 4, 'sebulan' => true, 'min' => 1, 'maks' => 30, 'berlaku' => 'Dipakai mulai pengiriman berikutnya.'],
        self::INTERVAL_TELAT => ['kelompok' => 'Pengingat jatuh tempo', 'label' => 'Ulangi jika telat', 'penjelasan' => 'Pengingat diulang sampai tagihan lunas.', 'bawaan' => 3, 'satuan' => 'hari', 'awalan' => 'Tiap ', 'akhiran' => 'hari sampai lunas', 'min' => 1, 'maks' => 14, 'berlaku' => 'Dipakai mulai pengiriman berikutnya.'],
        self::POPUP => ['kelompok' => 'Akun penghuni', 'label' => 'Popup jatuh tempo', 'penjelasan' => 'Popup dan notifikasi HP di akun penghuni.', 'bawaan' => 5, 'satuan' => 'hari', 'awalan' => 'Mulai ', 'akhiran' => 'hari sebelumnya', 'min' => 1, 'maks' => 14, 'berlaku' => 'Langsung berlaku.'],
        self::UNDANGAN => ['kelompok' => 'Akun penghuni', 'label' => 'Undangan akun berlaku', 'penjelasan' => 'Lama tautan undangan bisa dipakai.', 'bawaan' => 24, 'satuan' => 'jam', 'akhiran' => 'jam', 'min' => 1, 'maks' => 72, 'berlaku' => 'Dipakai undangan berikutnya. Undangan yang sudah dikirim tidak berubah.'],
        self::RESET => ['kelompok' => 'Akun penghuni', 'label' => 'Tautan atur ulang kata sandi', 'penjelasan' => 'Lama tautan atur ulang bisa dipakai.', 'bawaan' => 60, 'satuan' => 'menit', 'akhiran' => 'menit', 'min' => 15, 'maks' => 120, 'berlaku' => 'Dipakai tautan berikutnya. Tautan yang sudah dikirim tidak berubah.'],
        self::AKUN_NONAKTIF => ['kelompok' => 'Akun penghuni', 'label' => 'Akun nonaktif otomatis', 'penjelasan' => 'Dihitung dari tanggal keluar.', 'bawaan' => 1, 'satuan' => 'hari', 'akhiran' => 'hari setelah keluar', 'min' => 0, 'maks' => 30, 'berlaku' => 'Langsung berlaku.'],
        self::MASA_SIMPAN => ['kelompok' => 'Dokumen penghuni', 'label' => 'Masa simpan setelah keluar', 'penjelasan' => 'Setelah itu dokumen, NIK, dan kendaraan dihapus permanen.', 'bawaan' => 2, 'satuan' => 'tahun', 'akhiran' => 'tahun', 'min' => 1, 'maks' => 5, 'berlaku' => 'Dipakai penghuni yang keluar berikutnya. Tanggal hapus yang sudah ditetapkan tidak berubah.'],
        self::PERINGATAN_HAPUS => ['kelompok' => 'Dokumen penghuni', 'label' => 'Peringatan sebelum dihapus', 'penjelasan' => 'Pengurus diberi tahu sebelum data dihapus.', 'bawaan' => 30, 'satuan' => 'hari', 'akhiran' => 'hari sebelumnya', 'min' => 7, 'maks' => 90, 'berlaku' => 'Langsung berlaku.'],
    ];

    public static function ambil(string $kunci): mixed
    {
        $nilai = Setting::ambil($kunci, self::DAFTAR[$kunci]['bawaan']);

        return (self::DAFTAR[$kunci]['jenis'] ?? 'angka') === 'pengingat' ? array_values((array) $nilai) : (int) $nilai;
    }

    /**
     * Daftar untuk halaman P31, dikelompokkan.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function semua(): array
    {
        $tersimpan = Setting::query()->with('pengubah')->whereIn('kunci', array_keys(self::DAFTAR))->get()->keyBy('kunci');
        $hasil = [];
        foreach (self::DAFTAR as $kunci => $d) {
            $s = $tersimpan->get($kunci);
            $hasil[$d['kelompok']][] = [
                'kunci' => $kunci, 'label' => $d['label'], 'penjelasan' => $d['penjelasan'],
                'nilai' => self::ambil($kunci), 'nilai_teks' => self::teks($kunci, self::ambil($kunci)),
                'batas_teks' => self::batasTeks($kunci), 'berlaku' => $d['berlaku'],
                'pengubah' => $s?->pengubah?->nama, 'diubah_at' => $s?->pengubah ? $s->updated_at : null,
            ];
        }

        return $hasil;
    }

    public static function teks(string $kunci, mixed $nilai): string
    {
        $d = self::DAFTAR[$kunci];
        if (($d['jenis'] ?? 'angka') === 'pengingat') {
            $t = array_map(fn ($p) => self::labelPilihan($p), (array) $nilai);
            $akhir = array_pop($t);

            return $t ? implode(', ', $t).(count($t) > 1 ? ', dan ' : ' dan ').$akhir : (string) $akhir;
        }

        $rata = $kunci === self::CICILAN_JUMLAH && 100 % (int) $nilai === 0 ? ', masing-masing '.intdiv(100, (int) $nilai).'%' : '';

        return ($d['awalan'] ?? '').$nilai.(str_starts_with($d['akhiran'], '%') ? '' : ' ').$d['akhiran'].$rata;
    }

    public static function labelPilihan(int|string $pilihan): string
    {
        return $pilihan === self::SEBULAN ? 'H-1 bulan' : 'H-'.$pilihan;
    }

    public static function batasTeks(string $kunci): string
    {
        $d = self::DAFTAR[$kunci];
        if (($d['jenis'] ?? 'angka') === 'pengingat') {
            return 'Pilih 1 sampai '.$d['pilihan_maks'].' waktu, '.(isset($d['sebulan']) ? 'H-1 bulan' : 'H-'.$d['maks']).' sampai H-1.';
        }

        return $d['satuan'] === 'persen'
            ? 'Isi '.$d['min'].' sampai '.$d['maks'].'%.'
            : 'Isi '.$d['min'].' sampai '.$d['maks'].' '.$d['satuan'].'.';
    }

    public function ubah(string $kunci, mixed $nilai, ?string $alasan, ?User $oleh): void
    {
        if (! isset(self::DAFTAR[$kunci])) {
            throw ValidationException::withMessages(['nilai' => 'Parameter tidak dikenal.']);
        }
        $baru = $this->periksa($kunci, $nilai);

        DB::transaction(function () use ($kunci, $baru, $alasan, $oleh) {
            // Baris dikunci supaya dua perubahan bersamaan tidak saling menimpa pemeriksaan batas.
            Setting::query()->whereIn('kunci', array_keys(self::DAFTAR))->lockForUpdate()->get();
            $lama = self::ambil($kunci);
            if ($lama === $baru) {
                return;
            }
            Setting::query()->updateOrCreate(['kunci' => $kunci], ['nilai' => ['v' => $baru], 'updated_by' => $oleh?->id]);
            Setting::lupakan();
            Audit::catat('parameter', 'Parameter diubah: '.self::DAFTAR[$kunci]['kelompok'].', '.self::DAFTAR[$kunci]['label'], null, array_filter([
                'kunci' => $kunci,
                'nilai_lama' => self::teks($kunci, $lama),
                'nilai_baru' => self::teks($kunci, $baru),
                'alasan' => trim((string) $alasan) ?: null,
            ]), $oleh);
        });
    }

    /** Batas tiap nilai dan aturan silang antar parameter (Dokumen Kebutuhan Sistem 7.1). */
    private function periksa(string $kunci, mixed $nilai): mixed
    {
        $d = self::DAFTAR[$kunci];
        $gagal = fn (string $pesan) => throw ValidationException::withMessages(['nilai' => $pesan]);

        if (($d['jenis'] ?? 'angka') === 'pengingat') {
            $nilai = array_values(array_unique(array_map(fn ($p) => $p === self::SEBULAN ? $p : (is_numeric($p) ? (int) $p : 0), (array) $nilai), SORT_REGULAR));
            usort($nilai, fn ($a, $b) => self::hariPilihan($b) <=> self::hariPilihan($a));
            $sah = count($nilai) >= 1 && count($nilai) <= $d['pilihan_maks'];
            foreach ($nilai as $p) {
                $sah = $sah && ($p === self::SEBULAN ? isset($d['sebulan']) : $p >= $d['min'] && $p <= $d['maks']);
            }
            if (! $sah) {
                $gagal(self::batasTeks($kunci));
            }
            $tagihan = $kunci === self::PENGINGAT_KOST ? self::TAGIHAN_KOST : self::TAGIHAN_KONTRAKAN;
            if (self::hariPilihan($nilai[0]) > self::ambil($tagihan)) {
                $gagal('Pengingat paling awal tidak boleh sebelum tagihan dibuat ('.self::ambil($tagihan).' hari sebelum jatuh tempo).');
            }

            return $nilai;
        }

        if (! is_int($nilai) && ! (is_string($nilai) && preg_match('/^\d{1,4}$/', trim($nilai)))) {
            $gagal(self::batasTeks($kunci));
        }
        $nilai = (int) $nilai;
        if ($nilai < $d['min'] || $nilai > $d['maks']) {
            $gagal(self::batasTeks($kunci));
        }

        match ($kunci) {
            self::TAGIHAN_KOST => $nilai < ($awal = self::hariPilihan(self::ambil(self::PENGINGAT_KOST)[0])) && $gagal('Tidak boleh kurang dari pengingat kost paling awal, yaitu '.$awal.' hari.'),
            self::TAGIHAN_KONTRAKAN => $nilai < ($awal = self::hariPilihan(self::ambil(self::PENGINGAT_KONTRAKAN)[0])) && $gagal('Tidak boleh kurang dari pengingat kontrakan paling awal, yaitu '.$awal.' hari.'),
            self::CICILAN_JUMLAH => $nilai * self::ambil(self::CICILAN_JARAK) > 12 && $gagal('Jumlah cicilan dikali jaraknya paling banyak 12 bulan. Kecilkan jarak antar cicilan dulu.'),
            self::CICILAN_JARAK => $nilai * self::ambil(self::CICILAN_JUMLAH) > 12 && $gagal('Jumlah cicilan dikali jaraknya paling banyak 12 bulan. Kurangi jumlah cicilan dulu.'),
            self::DEPOSIT_MIN => $nilai > self::ambil(self::DEPOSIT_MAKS) && $gagal('Tidak boleh lebih dari batas paling banyak, yaitu '.self::ambil(self::DEPOSIT_MAKS).'%.'),
            self::DEPOSIT_MAKS => $nilai < self::ambil(self::DEPOSIT_MIN) && $gagal('Tidak boleh kurang dari batas paling sedikit, yaitu '.self::ambil(self::DEPOSIT_MIN).'%.'),
            default => null,
        };

        return $nilai;
    }

    public static function hariPilihan(int|string $pilihan): int
    {
        return $pilihan === self::SEBULAN ? self::HARI_SEBULAN : (int) $pilihan;
    }
}
