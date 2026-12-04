<?php

namespace App\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Illuminate\Http\RedirectResponse;

/** Setelah keluar dari panel Pengurus, kembali ke halaman Masuk bersama (U01). */
class KeluarResponse implements LogoutResponse
{
    public function toResponse($request): RedirectResponse
    {
        return redirect('/login');
    }
}
