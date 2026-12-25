<?php

use App\Exceptions\KonflikException;
use App\Http\Middleware\AlamatDepan;
use App\Http\Middleware\AlihkanPemilik;
use App\Http\Middleware\HeaderKeamanan;
use App\Http\Middleware\PastikanPeran;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxy HTTPS (Vercel atau Railway) berada di depan aplikasi.
        $middleware->trustProxies(at: '*');
        $middleware->prepend(AlamatDepan::class);
        $middleware->append(HeaderKeamanan::class);
        $middleware->alias(['peran' => PastikanPeran::class]);
        // Pemilik yang membuka /pengurus dialihkan ke Mode Pemilik sebelum pemeriksaan akses panel (yang akan 403).
        $middleware->prependToPriorityList(AuthenticatesRequests::class, AlihkanPemilik::class);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->isPemilik() ? '/pemilik' : '/pengurus');
        $middleware->validateCsrfTokens(except: ['api/cron/*']);
        $middleware->encryptCookies(except: []);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Format galat JSON seragam (PRD bagian API): {"pesan": "...", "kode": 409}.
        $exceptions->render(function (KonflikException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['pesan' => $e->getMessage(), 'kode' => 409], 409);
            }

            return back()->withInput()->withErrors(['konflik' => $e->getMessage()]);
        });

        $exceptions->respond(function ($response, Throwable $e, Request $request) {
            if (! ($request->expectsJson() || $request->is('api/*')) || $response->getStatusCode() < 400) {
                return $response;
            }
            $kode = $response->getStatusCode();
            $pesan = match (true) {
                $e instanceof AuthenticationException => 'Silakan masuk terlebih dahulu.',
                $kode === 403 => 'Kamu tidak punya akses untuk aksi ini.',
                $kode === 404 => 'Data tidak ditemukan.',
                $kode === 409 => $e->getMessage() ?: 'Data bentrok dengan perubahan lain.',
                $kode === 413 => 'Berkas terlalu besar. Maksimal 4 MB.',
                $kode === 415 => 'Jenis berkas tidak didukung. Pakai JPG, PNG, WEBP, atau PDF.',
                $kode === 419 => 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.',
                $kode === 422 => 'Data belum lengkap atau tidak valid.',
                $kode === 429 => 'Terlalu banyak permintaan. Coba lagi sebentar lagi.',
                $kode === 401 => 'Silakan masuk terlebih dahulu.',
                default => 'Terjadi kesalahan di server. Coba lagi beberapa saat.',
            };
            $isi = ['pesan' => $pesan, 'kode' => $kode];
            if ($kode === 422 && method_exists($e, 'errors')) {
                $isi['galat'] = $e->errors();
            }
            if ($e instanceof HttpExceptionInterface && $kode !== 500 && $e->getMessage() && ! in_array($kode, [401, 404, 419], true)) {
                $isi['pesan'] = $e->getMessage();
            }

            $header = array_intersect_key($response->headers->all(), array_flip(['retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset']));

            return response()->json($isi, $kode, $header);
        });
    })->create();
