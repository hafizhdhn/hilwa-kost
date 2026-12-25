<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillPopupView;
use App\Models\ReminderLog;
use App\Models\User;
use App\Notifications\TagihanPenghuni;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

/**
 * Popup dan push jatuh tempo untuk Penghuni (FR-62, FR-63, BR-40). Hanya tagihan atas nama penghuni itu sendiri.
 */
final class PopupService
{
    private static function kueri(User $user, CarbonImmutable $hariIni): Builder
    {
        return Bill::query()->with('lease.unit.property')->where('tenant_id', $user->tenant_id)->belumLunas()
            ->whereDate('jatuh_tempo', '<=', $hariIni->addDays(ParameterService::ambil(ParameterService::POPUP))->toDateString())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bill_popup_views')->whereColumn('bill_id', 'bills.id')
                ->where('user_id', $user->id)->where('tanggal', $hariIni->toDateString()))
            ->orderBy('jatuh_tempo')->orderBy('id');
    }

    /** @return array{bill: Bill, lainnya: int, sisa_hari: string}|null */
    public function untuk(User $user, ?CarbonImmutable $hariIni = null): ?array
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        if (! $user->isPenghuni()) {
            return null;
        }
        $bills = self::kueri($user, $hariIni)->get();

        return $bills->isEmpty() ? null : ['bill' => $bills->first(), 'lainnya' => $bills->count() - 1, 'sisa_hari' => self::sisaHari($bills->first(), $hariIni)];
    }

    /** Satu popup mewakili semua tagihan yang disebutnya, jadi semuanya dicatat sudah tampil hari itu. Idempoten. */
    public function tutup(User $user, Bill $bill, ?CarbonImmutable $hariIni = null): void
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        $ids = self::kueri($user, $hariIni)->pluck('id')->push($bill->id)->unique();
        BillPopupView::query()->insertOrIgnore($ids->map(fn ($id) => [
            'bill_id' => $id, 'user_id' => $user->id, 'tanggal' => $hariIni->toDateString(), 'ditutup_at' => now(),
        ])->all());
    }

    public static function sisaHari(Bill $bill, ?CarbonImmutable $hariIni = null): string
    {
        $lagi = $bill->hariLagi($hariIni);

        return match (true) {
            $lagi < 0 => 'terlambat '.abs($lagi).' hari',
            $lagi === 0 => 'hari ini',
            $lagi === 1 => 'besok',
            default => $lagi.' hari lagi',
        };
    }

    /**
     * Push sekali per tagihan ke perangkat yang sudah diizinkan. Dipanggil proses harian; aman diulang.
     *
     * @return array{terkirim: int, gagal: int}
     */
    public function kirimPush(?CarbonImmutable $hariIni = null): array
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        $hasil = ['terkirim' => 0, 'gagal' => 0];
        if (! config('webpush.vapid.public_key')) {
            return $hasil;
        }
        $batas = $hariIni->addDays(ParameterService::ambil(ParameterService::POPUP))->toDateString();
        User::query()->aktif()->where('peran', User::PENGHUNI)->whereNotNull('password')->whereHas('pushSubscriptions')->each(function (User $user) use ($hariIni, $batas, &$hasil) {
            if (! $user->kanalAktif('push') || AkunPenghuniService::harusNonaktif($user, $hariIni)) {
                return;
            }
            $bills = Bill::query()->with('lease.unit.property')->where('tenant_id', $user->tenant_id)->belumLunas()
                ->whereBetween('jatuh_tempo', [$hariIni->toDateString(), $batas])->orderBy('jatuh_tempo')->get();
            foreach ($bills as $bill) {
                $log = ReminderLog::query()->where(['bill_id' => $bill->id, 'user_id' => $user->id, 'kanal' => 'push'])->first()
                    ?? new ReminderLog(['bill_id' => $bill->id, 'user_id' => $user->id, 'kanal' => 'push', 'jenis' => 'sebelum_hari', 'hari' => max(0, $bill->hariLagi($hariIni)), 'percobaan' => 0]);
                if ($log->status === 'terkirim' || $log->percobaan >= ReminderService::MAKS_PERCOBAAN) {
                    continue;
                }
                $error = null;
                try {
                    Notification::sendNow($user, new TagihanPenghuni($bill, $hariIni));
                } catch (\Throwable $e) {
                    $error = mb_substr($e->getMessage(), 0, 500);
                }
                $log->fill(['status' => $error ? 'gagal' : 'terkirim', 'error' => $error, 'percobaan' => $log->percobaan + 1, 'tanggal' => $hariIni->toDateString(), 'sent_at' => $error ? null : now()])->save();
                $hasil[$error ? 'gagal' : 'terkirim']++;
            }
        });

        return $hasil;
    }
}
