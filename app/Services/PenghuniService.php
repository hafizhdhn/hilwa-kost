<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PemberitahuanSistem;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Semua data yang boleh sampai ke Penghuni (FR-60, FR-61, BR-37 sampai BR-39, SEC-16).
 * Hasilnya array berisi kolom yang dipilih satu per satu, bukan model, supaya catatan, bukti, deposit sewa, nomor token,
 * kendaraan, dan data orang lain tidak mungkin ikut terkirim walau respons diperiksa lewat alat pengembang.
 */
final class PenghuniService
{
    public const PER_HALAMAN = 12;

    private const BATAS_COBA = 10;

    public function __construct(private readonly PopupService $popup) {}

    /** Satu-satunya pintu ke tagihan: selalu dari tenant_id akun yang masuk, tidak pernah dari alamat. */
    private function tagihanSaya(User $user): Builder
    {
        return Bill::query()->with('lease.unit.property', 'items')
            ->where('tenant_id', $user->isPenghuni() ? $user->tenant_id : null)
            ->where('status', '!=', 'dibatalkan');
    }

    /** @return array<string, mixed> */
    public function beranda(User $user, ?CarbonImmutable $hariIni = null): array
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        $hunian = $user->tenant?->activeOccupancy()->with('unit.property', 'lease')->first();
        $pj = $hunian ? $hunian->lease->penanggung_jawab_id === $user->tenant_id : null;
        $belum = $this->tagihanSaya($user)->belumLunas()->orderBy('jatuh_tempo')->orderBy('id')->get();
        $popup = $this->popup->untuk($user, $hariIni);

        return [
            'nama' => $user->nama,
            'kamar' => $hunian ? ['nama' => $hunian->unit->namaLengkap(), 'properti' => $hunian->unit->property->nama, 'sejak' => $hunian->mulai->toDateString()] : null,
            // Penghuni bersama yang bukan penanggung jawab hanya mendapat keterangan, tanpa jumlah dan tanpa nama (BR-39).
            'penanggung_jawab' => $pj,
            'tagihan' => $belum->map(fn (Bill $b) => $this->ringkas($b, $hariIni))->all(),
            'total_sisa' => $belum->sum(fn (Bill $b) => $b->sisa()),
            'pembayaran_terakhir' => Payment::query()->where('status', '!=', 'dibatalkan')
                ->whereHas('bill', fn ($q) => $q->where('tenant_id', $user->tenant_id))->with('bill')
                ->orderByDesc('tanggal')->orderByDesc('id')->limit(3)->get()
                ->map(fn (Payment $p) => ['kode' => $p->bill->kode, 'periode' => $p->bill->labelPeriode(), 'jumlah' => $p->jumlah, 'tanggal' => $p->tanggal->toDateString()])->all(),
            'popup' => $popup ? $this->ringkas($popup['bill'], $hariIni) + ['lainnya' => $popup['lainnya']] : null,
            'kontak_pengurus' => $this->kontakPengurus(),
        ];
    }

    /** @return array{tahun: list<int>, dipilih: int|null, halaman: LengthAwarePaginator} */
    public function tagihan(User $user, ?int $tahun = null, ?CarbonImmutable $hariIni = null): array
    {
        $semuaTahun = $this->tagihanSaya($user)->toBase()->selectRaw('distinct extract(year from jatuh_tempo)::int as tahun')->orderByDesc('tahun')->pluck('tahun')->all();
        $tahun = in_array($tahun, $semuaTahun, true) ? $tahun : null;

        return [
            'tahun' => $semuaTahun,
            'dipilih' => $tahun,
            'halaman' => $this->tagihanSaya($user)->when($tahun, fn ($q) => $q->whereYear('jatuh_tempo', $tahun))
                ->orderByDesc('jatuh_tempo')->orderByDesc('id')->paginate(self::PER_HALAMAN)->withQueryString()
                ->through(fn (Bill $b) => $this->ringkas($b, $hariIni)),
        ];
    }

    /** Null untuk kode yang tidak ada maupun milik orang lain, supaya balasannya sama persis (SEC-16). */
    public function detail(User $user, string $kode, ?CarbonImmutable $hariIni = null): ?array
    {
        $bill = $this->cari($user, $kode);
        if (! $bill) {
            return null;
        }

        return $this->ringkas($bill, $hariIni) + [
            'rincian' => $bill->items->sortBy('id')->values()->map(fn ($i) => ['nama' => $i->nama, 'jumlah' => $i->jumlah])->all(),
            'pembayaran' => $bill->payments()->where('status', '!=', 'dibatalkan')->orderBy('tanggal')->orderBy('id')->get()
                ->map(fn (Payment $p) => ['tanggal' => $p->tanggal->toDateString(), 'jumlah' => $p->jumlah, 'metode' => $p->metode])->all(),
            'kontak_pengurus' => $this->kontakPengurus(),
        ];
    }

    public function cari(User $user, string $kode): ?Bill
    {
        $bill = $this->tagihanSaya($user)->where('kode', $kode)->first();
        if (! $bill) {
            $this->catatPercobaan($user, $kode);
        }

        return $bill;
    }

    /** Percobaan membuka tagihan yang bukan miliknya dicatat; 10 kali dalam 1 jam memberi tahu Pengurus. */
    private function catatPercobaan(User $user, string $kode): void
    {
        Audit::catat('keamanan', 'Tagihan yang bukan miliknya dibuka', $user, ['kode' => mb_substr($kode, 0, 40)], $user);
        $kunci = 'penghuni-coba:'.$user->id;
        Cache::add($kunci, 0, now()->addHour());
        if ((int) Cache::increment($kunci) === self::BATAS_COBA) {
            Notification::send(User::query()->aktif()->where('peran', User::PENGURUS)->get(), new PemberitahuanSistem(
                'Percobaan membuka tagihan orang lain',
                "Akun {$user->nama} ".self::BATAS_COBA.' kali membuka kode tagihan yang bukan miliknya dalam 1 jam. Datanya tidak tampil.',
                '/pengurus/audit',
                'keamanan'
            ));
        }
    }

    /** @return array<string, mixed> */
    private function ringkas(Bill $b, ?CarbonImmutable $hariIni = null): array
    {
        return [
            'kode' => $b->kode,
            'kamar' => $b->lease->unit->namaLengkap(),
            'periode' => $b->labelPeriode(),
            'jumlah' => $b->jumlah,
            'terbayar' => $b->terbayar,
            'sisa' => $b->sisa(),
            'status' => $b->status,
            'jatuh_tempo' => $b->jatuh_tempo->toDateString(),
            'sisa_hari' => $b->status === 'lunas' ? null : PopupService::sisaHari($b, $hariIni),
        ];
    }

    private function kontakPengurus(): ?string
    {
        return Setting::ambil('kontak_usaha') ?: User::query()->aktif()->where('peran', User::PENGURUS)->whereNotNull('no_wa')->orderBy('id')->value('no_wa');
    }
}
