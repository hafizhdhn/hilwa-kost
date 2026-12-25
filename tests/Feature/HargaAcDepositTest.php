<?php

use App\Exceptions\KonflikException;
use App\Models\Bill;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\Income;
use App\Models\PriceHistory;
use App\Models\Service;
use App\Models\UnitType;
use App\Services\BillingService;
use App\Services\DashboardService;
use App\Services\DepositService;
use App\Services\HargaService;
use App\Services\LayananService;
use App\Services\PaymentService;
use App\Services\ReportService;
use App\Services\TenancyService;
use App\Support\Periode;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(hari('2026-12-10')->setTime(9, 0));
    dataAwal();
});

function rincian(Bill $b): array
{
    return $b->items()->orderBy('id')->pluck('jumlah', 'jenis')->all();
}

function lunasi(Bill $b, string $tanggal = '2026-12-10'): void
{
    app(PaymentService::class)->catat($b->fresh(), $b->fresh()->sisa(), hari($tanggal), 'tunai', null, [], pengurus());
}

/** Semua uang masuk harus sama dengan pembayaran yang sah, dan bagian per rincian sama dengan yang terbayar. */
function periksaUang(Bill $b): void
{
    $b->refresh();
    expect((int) $b->items()->sum('jumlah'))->toBe($b->jumlah)
        ->and((int) $b->items()->sum('terbayar'))->toBe($b->terbayar)
        ->and((int) Income::query()->where('sumber', 'pembayaran')->whereIn('payment_id', $b->payments()->select('id'))->sum('jumlah'))->toBe($b->terbayar);
}

it('memakai harga kamar non AC yang sama untuk satu atau dua orang', function () {
    ['bills' => [$b], 'lease' => $l] = penghuniMasuk('A1');
    expect($b->jumlah)->toBe(1_300_000);
    penghuniMasuk('A1', '3171000000000002');
    expect($l->fresh()->hargaPada(hari('2027-01-01')))->toBe(1_300_000);
});

it('memakai harga AC bawaan menurut jumlah orang, berubah mulai tagihan berikutnya', function () {
    kamar('A1')->update(['unit_type_id' => UnitType::sistem('ac_bawaan')->id, 'status_ac' => 'bawaan']);
    ['bills' => [$b], 'lease' => $l] = penghuniMasuk('A1');
    expect($b->jumlah)->toBe(1_500_000);

    penghuniMasuk('A1', '3171000000000002', '2026-12-05');
    expect($b->fresh()->jumlah)->toBe(1_500_000);
    app(BillingService::class)->buatTagihanBerikutnya(hari('2026-12-20'));
    expect($l->bills()->whereDate('jatuh_tempo', '2027-01-01')->value('jumlah'))->toBe(1_700_000);
});

it('mendahulukan harga khusus sewa, lalu harga khusus kamar, lalu harga tipe', function () {
    kamar('A3')->update(['harga_khusus' => 1_250_000]);
    expect(penghuniMasuk('A3')['bills'][0]->jumlah)->toBe(1_250_000)
        ->and(penghuniMasuk('A4', '3171000000000002', tambahan: ['harga' => 1_200_000])['bills'][0]->jumlah)->toBe(1_200_000)
        ->and(penghuniMasuk('A5', '3171000000000003', tambahan: ['harga' => 1_300_000])['lease']->harga_khusus)->toBeNull();
});

it('menagih sewa AC 1.800.000 di bulan pertama lalu 1.500.000', function () {
    ['bills' => [$b], 'lease' => $l] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa']);
    expect($b->jumlah)->toBe(1_800_000)
        ->and(rincian($b))->toEqualCanonicalizing(['sewa' => 1_300_000, 'layanan' => 200_000, 'biaya_awal' => 100_000, 'deposit' => 200_000])
        ->and(kamar('A3')->status_ac)->toBe('sewaan');

    app(BillingService::class)->buatTagihanBerikutnya(hari('2026-12-20'));
    expect($l->bills()->whereDate('jatuh_tempo', '2027-01-01')->value('jumlah'))->toBe(1_500_000);
});

it('menagih penghuni baru di kamar ber-AC sewaan tanpa pemasangan', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa']);
    app(TenancyService::class)->keluar($t, ['tanggal' => '2026-12-09', 'reason_id' => alasan('Lulus')], [], pengurus());
    expect(kamar('A3')->status_ac)->toBe('sewaan');

    ['bills' => [$b]] = penghuniMasuk('A3', '3171000000000002', '2026-12-10');
    expect($b->jumlah)->toBe(1_700_000)->and(rincian($b))->not->toHaveKey('biaya_awal');
});

it('tidak menagih apa pun untuk AC milik penghuni dan mengembalikan statusnya setelah keluar', function () {
    ['bills' => [$b], 'tenant' => $t] = penghuniMasuk('A3', tambahan: ['ac' => 'sendiri']);
    expect($b->jumlah)->toBe(1_300_000)->and(kamar('A3')->status_ac)->toBe('penghuni');
    app(TenancyService::class)->keluar($t, ['tanggal' => '2026-12-09', 'reason_id' => alasan('Lulus')], [], pengurus());
    expect(kamar('A3')->status_ac)->toBe('tanpa');
});

it('mengunci status AC selama AC sedang disewa dan mencatat perubahan', function () {
    penghuniMasuk('A3', tambahan: ['ac' => 'sewa']);
    $harga = app(HargaService::class);
    expect(fn () => $harga->ubahStatusAc(kamar('A3'), 'tanpa', pengurus()))->toThrow(KonflikException::class);

    $harga->ubahStatusAc(kamar('B3'), 'bawaan', pengurus());
    expect(kamar('B3')->status_ac)->toBe('bawaan')
        ->and(Activity::query()->where('description', 'like', '%tatus AC%')->exists())->toBeTrue()
        ->and(kamar('B3')->hargaPada(hari('2026-12-10')))->toBe(1_500_000);
});

it('menambah sewa AC di tengah sewa mulai periode yang belum ditagih', function () {
    ['bills' => [$b], 'lease' => $l] = penghuniMasuk('A3');
    app(LayananService::class)->tambahKeSewaBerjalan($l, Service::sistem(Service::SEWA_AC), hari('2027-01-01'), pengurus());
    app(BillingService::class)->buatTagihanBerikutnya(hari('2026-12-20'));
    expect($b->fresh()->jumlah)->toBe(1_300_000)
        ->and($l->bills()->whereDate('jatuh_tempo', '2027-01-01')->value('jumlah'))->toBe(1_800_000);
});

it('membawa AC sewaan saat pindah kamar tanpa deposit dan pemasangan baru', function () {
    ['bills' => [$b], 'tenant' => $t] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa']);
    lunasi($b);
    app(TenancyService::class)->pindah($t, ['unit_id' => kamar('B3')->id, 'tanggal' => '2026-12-10', 'reason_id' => alasan('Permintaan penghuni', 'pindah'), 'penanganan' => 'pertahankan'], pengurus());
    app(BillingService::class)->buatTagihanBerikutnya(hari('2026-12-20'));

    $baru = $t->fresh()->activeOccupancy->lease;
    expect($baru->bills()->whereDate('jatuh_tempo', '2027-01-01')->value('jumlah'))->toBe(1_500_000)
        ->and(kamar('B3')->status_ac)->toBe('sewaan')
        ->and($baru->deposits()->count())->toBe(1)
        ->and(Deposit::totalDipegang())->toBe(200_000);
});

it('memisahkan bagian deposit ke kategori titipan dan menjaga jumlahnya tetap cocok', function () {
    ['bills' => [$b]] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa']);
    $bayar = app(PaymentService::class);
    $bayar->catat($b, 1_550_000, hari('2026-12-10'), 'tunai', null, [], pengurus());
    periksaUang($b);
    expect((int) Income::query()->whereHas('category', fn ($q) => $q->where('kunci_sistem', 'deposit'))->sum('jumlah'))->toBe(0);

    [$p] = $bayar->catat($b->fresh(), 250_000, hari('2026-12-10'), 'tunai', null, [], pengurus());
    periksaUang($b);
    expect($b->fresh()->status)->toBe('lunas')
        ->and((int) Income::query()->whereHas('category', fn ($q) => $q->where('kunci_sistem', 'deposit'))->sum('jumlah'))->toBe(200_000);

    $bayar->batalkan($p, 'Salah catat', pengurus());
    periksaUang($b);
    expect($b->fresh()->terbayar)->toBe(1_550_000);
});

it('mencatat status deposit sampai kembali, termasuk setelah penghuni keluar', function () {
    ['bills' => [$b], 'tenant' => $t, 'lease' => $l] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa', 'deposit_jumlah' => 650_000]);
    lunasi($b);
    expect(Deposit::totalDipegang())->toBe(850_000)
        ->and($l->deposits->map->status()->unique()->all())->toBe(['dipegang']);
    $sewa = $l->deposits()->whereNull('lease_service_id')->first();
    $jasa = app(DepositService::class);
    expect(fn () => $jasa->kembalikan($sewa, ['tanggal' => '2026-12-10'], [], pengurus()))->toThrow(KonflikException::class);

    app(TenancyService::class)->keluar($t, ['tanggal' => '2026-12-10', 'reason_id' => alasan('Lulus')], [], pengurus());
    expect(Deposit::query()->belumKembali()->count())->toBe(2)
        ->and($sewa->fresh()->status())->toBe('belum_kembali')
        ->and(collect(app(DashboardService::class)->perluTindakan())->firstWhere('judul', 'Deposit belum dikembalikan')['jumlah'])->toBe(2);

    expect(fn () => $jasa->kembalikan($sewa, ['tanggal' => '2026-12-10', 'potongan' => 100_000], [], pengurus()))->toThrow(ValidationException::class);
    $jasa->kembalikan($sewa, ['tanggal' => '2026-12-10', 'potongan' => 100_000, 'alasan_potongan' => 'Kunci hilang'], [], pengurus());
    expect($sewa->fresh()->status())->toBe('kembali')
        ->and((int) Expense::query()->sum('jumlah'))->toBe(550_000)
        ->and(Deposit::totalDipegang())->toBe(200_000)
        ->and(fn () => $jasa->kembalikan($sewa, ['tanggal' => '2026-12-10'], [], pengurus()))->toThrow(KonflikException::class)
        ->and(fn () => $jasa->batalkanPengembalian($sewa->fresh(), ' ', pengurus()))->toThrow(ValidationException::class);

    $jasa->batalkanPengembalian($sewa->fresh(), 'Salah catat', pengurus());
    expect($sewa->fresh()->status())->toBe('belum_kembali')
        ->and((int) Expense::query()->sum('jumlah'))->toBe(0)
        ->and(Deposit::totalDipegang())->toBe(850_000);
});

it('mengubah harga tipe hanya untuk tagihan yang belum dibuat', function () {
    ['bills' => [$b], 'lease' => $l] = penghuniMasuk('A3');
    ['lease' => $khusus] = penghuniMasuk('A4', '3171000000000002', tambahan: ['harga' => 1_200_000]);
    $tipe = UnitType::sistem('non_ac');
    $harga = app(HargaService::class);
    expect($harga->sewaYangIkut($tipe)->count())->toBe(1);

    $harga->ubahHargaTipe($tipe, 1_400_000, null, hari('2027-01-01'), pengurus());
    app(BillingService::class)->buatTagihanBerikutnya(hari('2026-12-20'));
    expect($b->fresh()->jumlah)->toBe(1_300_000)
        ->and($l->bills()->whereDate('jatuh_tempo', '2027-01-01')->value('jumlah'))->toBe(1_400_000)
        ->and($khusus->bills()->whereDate('jatuh_tempo', '2027-01-01')->value('jumlah'))->toBe(1_200_000);

    $riwayat = PriceHistory::query()->where('unit_type_id', $tipe->id)->first();
    expect(fn () => $riwayat->update(['berlaku_sejak' => '2020-01-01']))->toThrow(Exception::class);
});

it('mengubah harga satu sewa dan kembali ikut harga kamar bila disamakan', function () {
    ['lease' => $l] = penghuniMasuk('A3');
    $harga = app(HargaService::class);
    $harga->ubahHargaSewa($l, 1_250_000, hari('2027-01-01'), 'Penghuni lama', pengurus());
    app(BillingService::class)->buatTagihanBerikutnya(hari('2026-12-20'));
    expect($l->bills()->whereDate('jatuh_tempo', '2027-01-01')->value('jumlah'))->toBe(1_250_000)
        ->and(Activity::query()->where('description', 'Harga sewa diubah')->exists())->toBeTrue()
        ->and(fn () => $harga->ubahHargaSewa($l->fresh(), 1_200_000, hari('2027-01-01'), null, pengurus()))->toThrow(ValidationException::class);

    $harga->ubahHargaSewa($l->fresh(), 1_300_000, hari('2027-02-01'), null, pengurus());
    expect($l->fresh()->hargaPada(hari('2027-02-01')))->toBe(1_300_000);
});

it('mencicil kontrakan sesuai jumlah cicilan saat sewa dibuat', function () {
    ['bills' => $bills] = penghuniMasuk('K1', tambahan: ['cara_bayar' => 'cicil']);
    expect(collect($bills)->pluck('jumlah')->all())->toBe([4_500_000, 4_500_000, 4_500_000, 4_500_000])
        ->and(collect($bills)->map(fn ($b) => $b->jatuh_tempo->toDateString())->all())->toBe(['2026-12-01', '2027-03-01', '2027-06-01', '2027-09-01']);
    foreach ($bills as $b) {
        periksaUang($b);
    }
});

it('menampilkan deposit yang dipegang di laporan', function () {
    ['bills' => [$b]] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa', 'deposit_jumlah' => 650_000]);
    lunasi($b);
    $r = app(ReportService::class)->ringkasan(new Periode(hari('2026-12-01'), hari('2026-12-31')));
    expect($r['deposit_dipegang'])->toBe(850_000);
});
