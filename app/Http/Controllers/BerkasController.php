<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\DocumentAccessLog;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantDocument;
use App\Models\User;
use App\Services\Audit;
use App\Services\FileVault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Typography\FontFactory;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penampil berkas aman (FR-15, SEC-07): hanya lewat tautan bertanda tangan 5 menit, wajib sesi,
 * pratinjau gambar diberi watermark nama pengguna dan waktu, tidak disimpan di cache, dan setiap akses dicatat.
 */
class BerkasController extends Controller
{
    public function __construct(private readonly FileVault $vault) {}

    /** Membuat tautan bertanda tangan (dipakai di Filament dan Mode Pemilik). */
    public static function tautanDokumen(TenantDocument $dokumen, string $aksi = 'lihat'): string
    {
        return URL::temporarySignedRoute('berkas.dokumen', now()->addMinutes((int) config('hilwa.masa_tautan_menit', 5)), ['dokumen' => $dokumen->id, 'aksi' => $aksi]);
    }

    public static function tautanLampiran(Attachment $lampiran, string $aksi = 'lihat'): string
    {
        return URL::temporarySignedRoute('berkas.lampiran', now()->addMinutes((int) config('hilwa.masa_tautan_menit', 5)), ['lampiran' => $lampiran->id, 'aksi' => $aksi]);
    }

    /** Foto kamar di brankas (bukan data pribadi), lewat tautan bertanda tangan. */
    public static function tautanFotoKamar(string $path): string
    {
        return URL::temporarySignedRoute('berkas.foto-kamar', now()->addMinutes(60), ['path' => $path]);
    }

    public function fotoKamar(Request $request): Response
    {
        $path = (string) $request->query('path');
        abort_unless(str_starts_with($path, 'kamar/') && ! str_contains($path, '..'), 404);
        $isi = $this->vault->ambil($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($isi) ?: 'image/jpeg';

        return response($isi, 200, ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=3600']);
    }

    public function dokumen(Request $request, TenantDocument $dokumen, string $aksi): Response
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('viewDokumen', $dokumen->tenant);
        // Pemilik hanya melihat pratinjau ber-watermark, tidak mengunduh berkas asli.
        abort_if($aksi === 'unduh' && $user->isPemilik(), 403, 'Pemilik hanya bisa melihat dokumen.');
        abort_if(! $dokumen->path || $dokumen->status === 'dihapus', 404);

        $isi = $this->vault->ambil($dokumen->path);
        DocumentAccessLog::query()->create([
            'tenant_document_id' => $dokumen->id,
            'tenant_id' => $dokumen->tenant_id,
            'user_id' => $user->id,
            'aksi' => $aksi,
            'ip' => $request->ip(),
            'perangkat' => mb_substr((string) $request->userAgent(), 0, 250),
        ]);

        $dokumen->loadMissing('type', 'tenant');
        Audit::catat('dokumen', $aksi === 'unduh' ? 'Unduh dokumen' : 'Lihat dokumen', $dokumen, ['jenis' => $dokumen->type->nama], $user);
        $nama = str($dokumen->type->nama.' '.$dokumen->tenant->kode.' v'.$dokumen->versi)->slug();

        return $this->kirim($isi, $dokumen->mime, (string) $nama, $aksi, $user);
    }

    public function lampiran(Request $request, Attachment $lampiran, string $aksi): Response
    {
        /** @var User $user */
        $user = $request->user();
        $induk = $lampiran->attachable;
        abort_if(! $induk, 404);
        Gate::authorize('view', $induk);

        return $this->kirim($this->vault->ambil($lampiran->path), $lampiran->mime, pathinfo($lampiran->nama_asli, PATHINFO_FILENAME) ?: 'bukti', $aksi, $user, watermark: false);
    }

    /**
     * Tautan bukti di Excel (FR-43, FR-44): tautan tetap yang membuka bukti lewat tautan bertanda tangan 5 menit.
     * Butuh sesi masuk, jadi berkas Excel yang tersebar tidak membuka bukti bagi orang lain.
     */
    public function buktiTransaksi(Request $request, string $jenis, int $id): Response|RedirectResponse
    {
        $model = ($jenis === 'pemasukan' ? Income::query()->with('payment.attachments') : Expense::query())
            ->with('attachments')->findOrFail($id);
        Gate::authorize('view', $model);
        $lampiran = $model->attachments->concat($model instanceof Income ? ($model->payment?->attachments ?? collect()) : collect())->values();
        abort_if($lampiran->isEmpty(), 404, 'Transaksi ini belum punya bukti.');
        if ($lampiran->count() === 1) {
            return redirect()->away(self::tautanLampiran($lampiran->first()));
        }

        return response()->view('berkas.daftar-bukti', ['kode' => $model->kode, 'lampiran' => $lampiran])->header('Cache-Control', 'no-store, private');
    }

    public function fotoPenghuni(Request $request, Tenant $tenant): Response
    {
        Gate::authorize('view', $tenant);
        abort_if(! $tenant->foto_path, 404);

        $isi = $this->vault->ambil($tenant->foto_path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($isi) ?: 'image/jpeg';
        abort_unless(str_starts_with($mime, 'image/'), 404);

        return $this->kirim($isi, $mime, 'foto-'.$tenant->kode, 'lihat', $request->user(), watermark: false);
    }

    /** P25: logo usaha (bukan data pribadi), hanya untuk pengguna yang masuk. */
    public function logo(): Response
    {
        $path = Setting::ambil('logo_usaha');
        abort_if(! $path, 404);

        return response($this->vault->ambil($path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function kirim(string $isi, string $mime, string $nama, string $aksi, User $user, bool $watermark = true): Response
    {
        $ekstensi = match ($mime) {
            'application/pdf' => 'pdf', 'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg'
        };

        if ($watermark && $aksi === 'lihat' && str_starts_with($mime, 'image/')) {
            $isi = $this->beriWatermark($isi, $user);
            $mime = 'image/jpeg';
            $ekstensi = 'jpg';
        }

        return response($isi, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($isi),
            'Content-Disposition' => ($aksi === 'unduh' ? 'attachment' : 'inline').'; filename="'.$nama.'.'.$ekstensi.'"',
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; object-src 'self'; frame-ancestors 'self'",
        ]);
    }

    private function beriWatermark(string $isi, User $user): string
    {
        $gambar = (new ImageManager(new Driver))->read($isi);
        $teks = 'HILWA KOST   '.mb_strtoupper($user->nama).'   '.now('Asia/Jakarta')->format('d/m/Y H:i').' WIB';
        $font = resource_path('fonts/DejaVuSans-Bold.ttf');
        $ukuran = max(14, (int) round(min($gambar->width(), $gambar->height()) / 26));
        $langkahY = $ukuran * 6;

        for ($y = -$gambar->height(); $y < $gambar->height() * 2; $y += $langkahY) {
            $gambar->text($teks, (int) ($gambar->width() / 2), $y, function (FontFactory $f) use ($font, $ukuran) {
                $f->filename($font);
                $f->size($ukuran);
                $f->color('rgba(6, 41, 42, 0.28)');
                $f->align('center');
                $f->valign('middle');
                $f->angle(-28);
            });
        }

        return (string) $gambar->encodeByMediaType('image/jpeg', quality: 82);
    }
}
