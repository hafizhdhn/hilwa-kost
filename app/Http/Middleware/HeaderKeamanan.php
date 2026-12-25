<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan (SEC-11): CSP, HSTS, anti-clickjacking, anti-sniffing, kebijakan referrer dan izin perangkat.
 * Filament dan Livewire menyisipkan skrip inline dan memakai Alpine (butuh 'unsafe-eval'), sehingga keduanya diizinkan;
 * sumber eksternal tetap ditolak, frame-ancestors 'none', dan semua keluaran Blade di-escape.
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $vite = app()->environment('local') && is_file(public_path('hot')) ? ' '.trim((string) file_get_contents(public_path('hot'))).' ws:' : '';

        // Unggahan sementara Livewire ke R2 memakai URL bertanda tangan langsung dari browser.
        $unggah = self::asalUnggah();

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'".$vite,
            "style-src 'self' 'unsafe-inline'".$vite,
            "img-src 'self' data: blob:".$unggah,
            "font-src 'self' data:",
            "connect-src 'self'".$vite.$unggah,
            "media-src 'self' blob:",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
            "frame-src 'self' blob:",
            "frame-ancestors 'none'",
            "form-action 'self' https://wa.me https://api.whatsapp.com",
            "base-uri 'self'",
            "object-src 'none'",
        ]);

        $h = $response->headers;
        $h->set('Content-Security-Policy', $csp);
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        $h->set('X-Permitted-Cross-Domain-Policies', 'none');
        // SEC-17 dan SEC-18: halaman Penghuni dan tautan undangan tidak boleh tersimpan di perangkat atau bocor lewat referrer.
        if ($request->is('penghuni', 'penghuni/*', 'undangan/*')) {
            $h->set('Cache-Control', 'no-store, private');
        }
        if ($request->is('undangan/*')) {
            $h->set('Referrer-Policy', 'no-referrer');
        }
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        $h->remove('X-Powered-By');

        return $response;
    }

    /** Asal (skema dan host) disk unggahan sementara bila memakai S3/R2, diawali spasi; kosong bila disk lokal. */
    private static function asalUnggah(): string
    {
        $disk = config('livewire.temporary_file_upload.disk');
        if (! $disk || config("filesystems.disks.{$disk}.driver") !== 's3') {
            return '';
        }
        $url = parse_url((string) config("filesystems.disks.{$disk}.endpoint"));
        if (empty($url['host'])) {
            return '';
        }

        return ' '.($url['scheme'] ?? 'https').'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
    }
}
