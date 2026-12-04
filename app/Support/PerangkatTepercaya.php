<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Cookie "Ingat perangkat ini" untuk Pengurus (FR-03): melewati 2FA selama 30 hari di perangkat yang sama.
 * Nilai diikat ke ID pengguna, waktu kedaluwarsa, dan rahasia 2FA, sehingga batal otomatis saat 2FA diatur ulang.
 * Cookie dienkripsi oleh EncryptCookies dan hanya bisa dibaca server (HttpOnly).
 */
final class PerangkatTepercaya
{
    public const COOKIE = 'hk_perangkat';

    public static function tandai(User $user): void
    {
        $hari = (int) config('hilwa.ingat_perangkat_hari', 30);
        $sampai = now()->addDays($hari)->getTimestamp();
        Cookie::queue(Cookie::make(self::COOKIE, $user->id.'|'.$sampai.'|'.self::tanda($user, $sampai), $hari * 24 * 60, '/', null, null, true, false, 'lax'));
    }

    public static function berlaku(Request $request, User $user): bool
    {
        $nilai = (string) $request->cookie(self::COOKIE, '');
        $bagian = explode('|', $nilai);
        if (count($bagian) !== 3 || (int) $bagian[0] !== $user->id || (int) $bagian[1] < now()->getTimestamp()) {
            return false;
        }

        return hash_equals(self::tanda($user, (int) $bagian[1]), $bagian[2]);
    }

    public static function lupakan(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    private static function tanda(User $user, int $sampai): string
    {
        return hash_hmac('sha256', $user->id.'|'.$sampai.'|'.$user->getAppAuthenticationSecret().'|'.$user->password, (string) config('app.key'));
    }
}
