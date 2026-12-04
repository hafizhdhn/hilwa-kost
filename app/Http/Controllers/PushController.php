<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** FR-26 dan FR-53: menyimpan atau menghapus langganan push perangkat ini. */
class PushController extends Controller
{
    public function simpan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:500'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        $sub = $request->user()->updatePushSubscription($data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], 'aes128gcm');
        $sub->forceFill(['perangkat' => self::namaPerangkat((string) $request->userAgent())])->save();

        $kanal = $request->user()->kanal_notifikasi ?? [];
        if (! array_key_exists('push', $kanal)) {
            $request->user()->forceFill(['kanal_notifikasi' => ['push' => true] + $kanal])->save();
        }
        Audit::catat('notifikasi', 'Notifikasi push diaktifkan di perangkat', $request->user(), ['perangkat' => $sub->perangkat], $request->user());

        return response()->json(['pesan' => 'Notifikasi di perangkat ini aktif.']);
    }

    public function hapus(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        $request->user()->deletePushSubscription($data['endpoint']);

        return response()->json(['pesan' => 'Notifikasi di perangkat ini dimatikan.']);
    }

    public static function namaPerangkat(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iPhone/iPad',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Perangkat lain',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox') => 'Firefox',
            str_contains($ua, 'Chrome') => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari',
            default => 'Browser',
        };

        return $browser.' di '.$os;
    }
}
