<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\ReminderLog;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PemberitahuanSistem;
use App\Notifications\PengingatHarian;
use App\Support\JadwalPengingat;
use App\Support\TemplatePesan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * Pengingat harian (FR-23 sampai FR-25, FR-30, BR-05 sampai BR-11, NFR-06).
 */
final class ReminderService
{
    public const MAKS_PERCOBAAN = 3;

    /**
     * Daftar tagihan yang mendapat pengingat pada tanggal tertentu.
     *
     * @return array{item: list<array{bill: Bill, jenis: string, hari: int}>, dilewati: int}
     */
    public function jadwalHariIni(CarbonImmutable $hariIni): array
    {
        $interval = ParameterService::ambil(ParameterService::INTERVAL_TELAT);
        $pilihan = ['kost' => JadwalPengingat::pilihan('kost'), 'kontrakan' => JadwalPengingat::pilihan('kontrakan')];
        $item = [];
        $dilewati = 0;
        Bill::query()
            ->with('lease.unit.property', 'lease.penanggungJawab')
            ->tanpaDemo()
            ->where('status', '!=', 'dibatalkan')
            ->whereDate('jatuh_tempo', '<=', $hariIni->addMonths(2)->toDateString())
            ->where(fn ($q) => $q->whereIn('status', Bill::BELUM_LUNAS)->orWhereDate('jatuh_tempo', '>=', $hariIni->subDays(40)->toDateString()))
            ->orderBy('jatuh_tempo')
            ->each(function (Bill $bill) use ($hariIni, $interval, $pilihan, &$item, &$dilewati) {
                $jadwal = JadwalPengingat::untukTanggal($pilihan[$bill->lease->unit->property->jenis], $bill->jatuh_tempo, $hariIni, $interval);
                if (! $jadwal) {
                    return;
                }
                // BR-08: hanya Belum Bayar, Sebagian, atau Terlambat.
                if (! in_array($bill->status, Bill::BELUM_LUNAS, true)) {
                    $dilewati++;

                    return;
                }
                $item[] = ['bill' => $bill, 'jenis' => $jadwal['jenis'], 'hari' => $jadwal['hari']];
            });

        return ['item' => $item, 'dilewati' => $dilewati];
    }

    /**
     * Menjalankan pengiriman pengingat hari ini. Idempoten (BR-11): pemanggilan ulang hanya mengirim yang belum terkirim atau gagal.
     *
     * @return array<string, mixed>
     */
    public function kirim(?CarbonImmutable $hariIni = null, ?int $hanyaUserId = null): array
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        $jadwal = $this->jadwalHariIni($hariIni);
        $ringkasan = ['tanggal' => $hariIni->toDateString(), 'terjadwal' => 0, 'terkirim' => 0, 'gagal' => 0, 'dilewati' => $jadwal['dilewati'], 'rincian' => []];
        if (! $jadwal['item']) {
            return $ringkasan;
        }

        $penerima = User::query()->aktif()->staf()->when($hanyaUserId, fn ($q) => $q->whereKey($hanyaUserId))->get();
        $rincian = [];
        $gagalTotal = [];

        foreach ($penerima as $user) {
            foreach (['push', 'email', 'aplikasi'] as $kanal) {
                if (! $user->kanalAktif($kanal)) {
                    continue;
                }
                $kirim = [];
                foreach ($jadwal['item'] as $i) {
                    $log = ReminderLog::query()->firstOrCreate(
                        ['bill_id' => $i['bill']->id, 'jenis' => $i['jenis'], 'hari' => $i['hari'], 'user_id' => $user->id, 'kanal' => $kanal],
                        ['status' => 'terjadwal', 'percobaan' => 0, 'tanggal' => $hariIni->toDateString()]
                    );
                    if ($log->status === 'terkirim' || $log->status === 'dilewati' || ($log->status === 'gagal' && $log->percobaan >= self::MAKS_PERCOBAAN)) {
                        continue;
                    }
                    $kirim[] = ['log' => $log, 'item' => $i];
                }
                if (! $kirim) {
                    continue;
                }
                $ringkasan['terjadwal'] += count($kirim);

                if ($kanal === 'push' && $user->pushSubscriptions()->count() === 0) {
                    foreach ($kirim as $k) {
                        $k['log']->update(['status' => 'dilewati', 'error' => 'Belum ada perangkat yang mengaktifkan notifikasi.']);
                    }
                    $ringkasan['dilewati'] += count($kirim);

                    continue;
                }
                if ($kanal === 'push' && ! config('webpush.vapid.public_key')) {
                    $this->tandaiGagal($kirim, 'Kunci VAPID belum diatur.', self::MAKS_PERCOBAAN);
                    $ringkasan['gagal'] += count($kirim);
                    $gagalTotal[] = $user->nama.' (push)';

                    continue;
                }

                [$akan, $belum] = $this->susunPesan($kirim, $user, $hariIni);
                $berhasil = false;
                $error = null;
                for ($coba = 1; $coba <= self::MAKS_PERCOBAAN; $coba++) {
                    try {
                        Notification::sendNow($user, new PengingatHarian($kanal, $akan, $belum, $hariIni->toDateString()));
                        $berhasil = true;
                        break;
                    } catch (\Throwable $e) {
                        $error = mb_substr($e->getMessage(), 0, 500);
                    }
                }
                foreach ($kirim as $k) {
                    $k['log']->update($berhasil
                        ? ['status' => 'terkirim', 'sent_at' => now(), 'error' => null, 'percobaan' => $k['log']->percobaan + 1, 'tanggal' => $hariIni->toDateString()]
                        : ['status' => 'gagal', 'error' => $error, 'percobaan' => self::MAKS_PERCOBAAN, 'tanggal' => $hariIni->toDateString()]);
                    $kode = $k['item']['bill']->kode;
                    $rincian[$kode] ??= ['tagihan' => $kode, 'kamar' => $k['item']['bill']->lease->unit->namaLengkap(), 'jenis' => $k['item']['jenis'], 'penerima' => [], 'kanal' => []];
                    $rincian[$kode]['penerima'][$user->id] = true;
                    $rincian[$kode]['kanal'][$kanal] = true;
                }
                $ringkasan[$berhasil ? 'terkirim' : 'gagal'] += count($kirim);
                if (! $berhasil) {
                    $gagalTotal[] = $user->nama.' ('.$kanal.')';
                }
            }
        }

        $ringkasan['rincian'] = array_values(array_map(fn ($r) => [
            'tagihan' => $r['tagihan'], 'kamar' => $r['kamar'], 'jenis' => $r['jenis'],
            'penerima' => count($r['penerima']), 'kanal' => array_keys($r['kanal']),
        ], $rincian));

        // NFR-06: peringatan ke Pengurus bila tetap gagal.
        if ($gagalTotal) {
            $pengurus = User::query()->aktif()->where('peran', User::PENGURUS)->get();
            Notification::send($pengurus, new PemberitahuanSistem(
                'Pengingat gagal dikirim',
                count($gagalTotal).' pengiriman gagal: '.implode(', ', array_slice($gagalTotal, 0, 5)),
                '/pengurus/pengingat?filters[status][value]=gagal',
                'gagal'
            ));
        }

        return $ringkasan;
    }

    /**
     * @param  list<array{log: ReminderLog, item: array{bill: Bill, jenis: string, hari: int}}>  $kirim
     * @return array{0: list<array<string, string>>, 1: list<array<string, string>>}
     */
    private function susunPesan(array $kirim, User $user, CarbonImmutable $hariIni): array
    {
        $akan = [];
        $belum = [];
        $prefix = $user->isPemilik() ? '/pemilik/tagihan' : '/pengurus/tagihan';
        foreach ($kirim as $k) {
            $bill = $k['item']['bill'];
            $nilai = TemplatePesan::nilaiTagihan($bill, $hariIni);
            $baris = [
                'kode' => $bill->kode,
                'url' => $prefix.'?tagihan='.$bill->kode,
                'jenis' => $k['item']['jenis'],
            ];
            if ($k['item']['jenis'] === 'telat') {
                $baris['teks'] = TemplatePesan::render((string) Setting::ambil('template_telat'), $nilai);
                $belum[] = $baris;
            } else {
                $baris['teks'] = TemplatePesan::render((string) Setting::ambil('template_push'), $nilai);
                $akan[] = $baris;
            }
        }

        return [$akan, $belum];
    }

    private function tandaiGagal(array $kirim, string $error, int $percobaan): void
    {
        foreach ($kirim as $k) {
            $k['log']->update(['status' => 'gagal', 'error' => $error, 'percobaan' => $percobaan]);
        }
    }

    /** FR-30: Kirim ulang hanya untuk status Gagal. */
    public function kirimUlang(ReminderLog $log): bool
    {
        if ($log->status !== 'gagal') {
            return false;
        }
        $log->update(['percobaan' => 0, 'status' => 'terjadwal']);
        $hasil = $this->kirimSatu($log);

        return $hasil;
    }

    private function kirimSatu(ReminderLog $log): bool
    {
        $log->loadMissing('bill.lease.unit.property', 'bill.lease.penanggungJawab', 'user');
        $hariIni = CarbonImmutable::today('Asia/Jakarta');
        $kirim = [['log' => $log, 'item' => ['bill' => $log->bill, 'jenis' => $log->jenis, 'hari' => $log->hari]]];
        [$akan, $belum] = $this->susunPesan($kirim, $log->user, $hariIni);
        try {
            if ($log->kanal === 'push' && ! config('webpush.vapid.public_key')) {
                throw new \RuntimeException('Kunci VAPID belum diatur.');
            }
            Notification::sendNow($log->user, new PengingatHarian($log->kanal, $akan, $belum, $hariIni->toDateString()));
            $log->update(['status' => 'terkirim', 'sent_at' => now(), 'error' => null, 'percobaan' => 1]);

            return true;
        } catch (\Throwable $e) {
            $log->update(['status' => 'gagal', 'error' => mb_substr($e->getMessage(), 0, 500), 'percobaan' => 1]);

            return false;
        }
    }

    /** FR-30: Kirim tes ke satu pengguna di satu kanal. */
    public function kirimTes(User $user, string $kanal): void
    {
        if ($kanal === 'push' && ! config('webpush.vapid.public_key')) {
            throw new \RuntimeException('Kunci VAPID belum diatur di server.');
        }
        $contoh = TemplatePesan::contoh();
        Notification::sendNow($user, new PengingatHarian($kanal, [[
            'kode' => 'TES', 'jenis' => 'sebelum_hari', 'url' => $user->isPemilik() ? '/pemilik' : '/pengurus',
            'teks' => 'Tes: '.TemplatePesan::render((string) Setting::ambil('template_push'), $contoh),
        ]], [], CarbonImmutable::today('Asia/Jakarta')->toDateString()));
    }
}
