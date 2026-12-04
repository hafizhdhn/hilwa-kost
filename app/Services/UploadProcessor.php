<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * SEC-11 dan BR-32: tipe dicek dari isi berkas, gambar di-encode ulang untuk membuang metadata (EXIF, GPS)
 * dan muatan tersembunyi, sisi terpanjang maks. 2.000 px, ukuran maks. 4 MB.
 */
final class UploadProcessor
{
    /**
     * @return array{isi: string, mime: string, ukuran: int, nama: string}
     */
    public function proses(UploadedFile|string $berkas, string $kolom = 'berkas', ?string $namaAsli = null): array
    {
        $path = $berkas instanceof UploadedFile ? $berkas->getRealPath() : $berkas;
        $namaAsli ??= $berkas instanceof UploadedFile ? $berkas->getClientOriginalName() : basename($path);
        $isi = (string) file_get_contents($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($isi) ?: 'application/octet-stream';

        if (! in_array($mime, config('hilwa.mime_diizinkan'), true)) {
            throw ValidationException::withMessages([$kolom => 'Tipe berkas ditolak. Pakai JPG, PNG, WEBP, atau PDF.']);
        }
        if (strlen($isi) > config('hilwa.maks_berkas_kb') * 1024 * 2) {
            throw ValidationException::withMessages([$kolom => 'Berkas terlalu besar. Maksimal 4 MB.']);
        }

        if ($mime === 'application/pdf') {
            if (! str_starts_with($isi, '%PDF-')) {
                throw ValidationException::withMessages([$kolom => 'Berkas PDF tidak valid.']);
            }
        } else {
            [$isi, $mime] = $this->encodeUlang($isi, $mime);
        }

        if (strlen($isi) > config('hilwa.maks_berkas_kb') * 1024) {
            throw ValidationException::withMessages([$kolom => 'Berkas terlalu besar. Maksimal 4 MB.']);
        }

        return ['isi' => $isi, 'mime' => $mime, 'ukuran' => strlen($isi), 'nama' => mb_substr($namaAsli, 0, 150)];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function encodeUlang(string $isi, string $mime): array
    {
        try {
            $manager = new ImageManager(new Driver);
            $gambar = $manager->read($isi);
            $sisi = (int) config('hilwa.sisi_foto_px');
            $gambar->scaleDown(width: $sisi, height: $sisi);

            return match ($mime) {
                'image/png' => [(string) $gambar->encodeByMediaType('image/png'), 'image/png'],
                'image/webp' => [(string) $gambar->encodeByMediaType('image/webp', quality: 82), 'image/webp'],
                default => [(string) $gambar->encodeByMediaType('image/jpeg', quality: 82), 'image/jpeg'],
            };
        } catch (\Throwable) {
            throw ValidationException::withMessages(['berkas' => 'Gambar tidak bisa dibaca. Coba foto ulang.']);
        }
    }
}
