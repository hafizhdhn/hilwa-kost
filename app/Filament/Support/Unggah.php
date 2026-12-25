<?php

namespace App\Filament\Support;

use App\Models\Attachment;
use App\Services\FileVault;
use App\Services\UploadProcessor;
use Filament\Forms\Components\FileUpload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Komponen unggah bersama (IA Bagian 8): ambil foto atau pilih file, pratinjau, maks. 4 MB, JPG/PNG/WEBP/PDF.
 * Berkas tidak disimpan oleh Filament (storeFiles false); diproses UploadProcessor lalu dienkripsi FileVault.
 */
final class Unggah
{
    public static function field(string $nama, string $label, bool $banyak = false, bool $hanyaGambar = false): FileUpload
    {
        $f = FileUpload::make($nama)
            ->label($label)
            ->storeFiles(false)
            ->maxSize((int) config('hilwa.maks_berkas_kb'))
            ->acceptedFileTypes($hanyaGambar ? ['image/jpeg', 'image/png', 'image/webp'] : config('hilwa.mime_diizinkan'))
            ->imageResizeTargetWidth((string) config('hilwa.sisi_foto_px'))
            ->imageResizeTargetHeight((string) config('hilwa.sisi_foto_px'))
            ->imageResizeMode('contain')
            ->imageResizeUpscale(false)
            ->helperText('Ambil foto atau pilih file. JPG, PNG, WEBP'.($hanyaGambar ? '' : ', atau PDF').', maksimal 4 MB.');

        return $banyak ? $f->multiple()->maxFiles(10)->panelLayout('grid') : $f;
    }

    /**
     * @return list<array{isi: string, mime: string, ukuran: int, nama: string}>
     */
    public static function proses(mixed $state, string $kolom = 'berkas'): array
    {
        $proc = app(UploadProcessor::class);
        $hasil = [];
        foreach (array_filter(Arr::wrap($state)) as $f) {
            if ($f instanceof TemporaryUploadedFile) {
                $hasil[] = $proc->proses($f, $kolom, $f->getClientOriginalName());
            }
        }

        return $hasil;
    }

    /** Menyimpan berkas hasil proses sebagai lampiran (bukti) milik model. */
    public static function lampirkan(Model $induk, array $berkas, string $folder = 'bukti'): void
    {
        $vault = app(FileVault::class);
        foreach ($berkas as $b) {
            Attachment::query()->create([
                'attachable_type' => $induk->getMorphClass(),
                'attachable_id' => $induk->getKey(),
                'path' => $vault->simpan($b['isi'], $folder),
                'nama_asli' => $b['nama'],
                'mime' => $b['mime'],
                'ukuran' => $b['ukuran'],
                'uploaded_by' => auth()->id(),
            ]);
        }
    }

    /** Menyimpan satu gambar ke brankas dan mengembalikan path-nya (untuk foto kamar atau penghuni). */
    public static function simpanSatu(mixed $state, string $folder): ?string
    {
        $berkas = self::proses($state, 'foto')[0] ?? null;

        return $berkas ? app(FileVault::class)->simpan($berkas['isi'], $folder) : null;
    }
}
