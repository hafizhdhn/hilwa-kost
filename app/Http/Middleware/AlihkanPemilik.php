<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pemilik yang membuka /pengurus dialihkan ke Mode Pemilik, bukan diberi halaman 403. */
class AlihkanPemilik
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->isPemilik() && ! $request->expectsJson() && ! $request->header('X-Livewire')) {
            return redirect('/pemilik');
        }

        return $next($request);
    }
}
