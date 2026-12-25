<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend di belakang proxy depan (mis. Vercel meneruskan ke Railway).
 * Bila HILWA_KUNCI_DEPAN diisi, hanya permintaan yang membawa header X-Hilwa-Depan dengan kunci itu yang dilayani;
 * host, skema, dan port permintaan itu diseragamkan ke APP_URL agar cookie, tautan, dan URL bertanda tangan konsisten.
 * Akses langsung ke alamat backend dialihkan ke APP_URL. Pemeriksaan kesehatan /up selalu dijawab.
 * Tanpa HILWA_KUNCI_DEPAN, middleware ini tidak melakukan apa pun.
 */
class AlamatDepan
{
    public function handle(Request $request, Closure $next): Response
    {
        $kunci = (string) config('hilwa.kunci_depan');
        if ($kunci === '' || $request->is('up')) {
            return $next($request);
        }

        $depan = parse_url((string) config('app.url'));
        $host = $depan['host'] ?? null;
        $skema = $depan['scheme'] ?? 'https';

        if ($host === null || ! hash_equals($kunci, (string) $request->headers->get('X-Hilwa-Depan'))) {
            return redirect()->away(rtrim((string) config('app.url'), '/').$request->getRequestUri(), 302);
        }

        $request->headers->remove('X-Hilwa-Depan');
        $request->headers->set('X-Forwarded-Host', $host);
        $request->headers->set('X-Forwarded-Proto', $skema);
        $request->headers->set('X-Forwarded-Port', (string) ($depan['port'] ?? ($skema === 'https' ? 443 : 80)));

        return $next($request);
    }
}
