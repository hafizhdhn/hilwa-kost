<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Brankas berkas (SEC-07): isi dienkripsi AES-256 di aplikasi sebelum disimpan, nama acak UUID, tanpa URL publik.
 * Driver r2 menyimpan ke bucket Cloudflare R2 privat; driver database menyimpan ke tabel berkas_blobs (cadangan demo).
 */
final class FileVault
{
    public function __construct(private readonly Encrypter $encrypter) {}

    public function simpan(string $isi, string $folder): string
    {
        $path = trim($folder, '/').'/'.Str::uuid()->toString().'.enc';
        $terenkripsi = $this->encrypter->encrypt($isi, false);

        if ($this->driver() === 'r2') {
            Storage::disk(config('hilwa.file_vault_disk'))->put($path, $terenkripsi);
        } else {
            DB::table('berkas_blobs')->insert([
                'path' => $path,
                'isi' => DB::connection()->getDriverName() === 'pgsql' ? $this->bytea($terenkripsi) : $terenkripsi,
                'created_at' => now(),
            ]);
        }

        return $path;
    }

    public function ambil(string $path): string
    {
        if ($this->driver() === 'r2') {
            $terenkripsi = Storage::disk(config('hilwa.file_vault_disk'))->get($path);
        } else {
            $isi = DB::table('berkas_blobs')->where('path', $path)->value('isi');
            $terenkripsi = is_resource($isi) ? stream_get_contents($isi) : $isi;
        }
        if ($terenkripsi === null || $terenkripsi === false) {
            abort(404);
        }

        return $this->encrypter->decrypt($terenkripsi, false);
    }

    public function hapus(string $path): void
    {
        if ($this->driver() === 'r2') {
            Storage::disk(config('hilwa.file_vault_disk'))->delete($path);
        } else {
            DB::table('berkas_blobs')->where('path', $path)->delete();
        }
    }

    public function driver(): string
    {
        return config('hilwa.file_vault_driver') === 'r2' ? 'r2' : 'database';
    }

    private function bytea(string $isi): string
    {
        // Payload terenkripsi berbentuk base64 ASCII sehingga aman disimpan langsung.
        return $isi;
    }
}
