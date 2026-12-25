<?php

use App\Models\Bill;
use App\Models\Income;
use App\Models\Lease;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Services\AkunDemo;
use App\Services\DashboardService;
use App\Services\PaymentService;
use App\Services\ReminderService;
use App\Services\ReportService;
use App\Support\Periode;
use Illuminate\Support\Facades\Hash;

const IDENTITAS_DEMO = ['pengurus' => 'demo.pengurus@contoh.test', 'pemilik' => 'demo.pemilik@contoh.test', 'hp' => ['080000000001', '080000000002']];

beforeEach(function () {
    $this->travelTo(hari('2026-12-01')->setTime(9, 0));
    dataAwal();
    $this->demo = app(AkunDemo::class);
});

it('menambah satu Pengurus, satu Pemilik, dan dua Penghuni tanpa mengubah akun yang ada', function () {
    $lama = User::query()->orderBy('id')->get()->map->getAttributes()->all();
    $ringkas = app(DashboardService::class)->ringkasan();
    expect($this->demo->siapkan('SandiDemo2026', IDENTITAS_DEMO))->toBe(4)->and($this->demo->siapkan('SandiLain2026', IDENTITAS_DEMO))->toBe(0);

    expect(User::query()->whereIn('id', array_column($lama, 'id'))->orderBy('id')->get()->map->getAttributes()->all())->toBe($lama)
        ->and(User::query()->where('peran', 'pengurus')->count())->toBe(2)
        ->and(User::query()->where('peran', 'pemilik')->count())->toBe(2)
        ->and(User::query()->where('peran', 'penghuni')->count())->toBe(2)
        ->and(User::query()->whereNotIn('id', array_column($lama, 'id'))->get()->every(fn ($u) => Hash::check('SandiDemo2026', $u->password)))->toBeTrue()
        ->and(Bill::query()->orderBy('id')->pluck('jumlah')->all())->toBe([1_300_000, 1_800_000]);

    // Angka asli tidak berubah, dan tagihan demo tidak ikut diingatkan atau dihitung menunggak.
    expect(app(DashboardService::class)->ringkasan())->toBe($ringkas);
    $this->travelTo(hari('2026-12-20')->setTime(9, 0));
    expect(app(DashboardService::class)->terlambat())->toHaveCount(0)
        ->and(app(ReminderService::class)->jadwalHariIni(hari('2026-12-07'))['item'])->toBe([])
        ->and(app(ReportService::class)->ringkasan(Periode::bulanIni(hari('2026-12-20')))['total_tunggakan'])->toBe(0);
});

it('memasukkan keempat akun demo ke halamannya masing-masing', function () {
    $this->demo->siapkan('SandiDemo2026', IDENTITAS_DEMO);
    foreach (['080000000001' => '/penghuni', '0800 0000 0002' => '/penghuni', 'demo.pemilik@contoh.test' => '/pemilik', 'demo.pengurus@contoh.test' => '/pengurus'] as $masuk => $tujuan) {
        $this->post('/login', ['email' => $masuk, 'password' => 'SandiDemo2026'])->assertRedirect($tujuan);
        if ($masuk === '080000000001') {
            $this->get('/penghuni')->assertOk()->assertSee('Tagihan jatuh tempo 5 hari lagi')->assertSee('Kamar DEMO1');
        }
        auth()->logout();
    }
});

it('menghapus semua data demo tanpa menyentuh data asli', function () {
    ['bills' => [$asli]] = penghuniMasuk('A3');
    $this->demo->siapkan('SandiDemo2026', IDENTITAS_DEMO);
    $b = Bill::query()->where('tenant_id', User::query()->where('nama', 'Demo Penghuni 2')->value('tenant_id'))->firstOrFail();
    app(PaymentService::class)->catat($b, 1_800_000, hari('2026-12-01'), 'transfer', null, [berkasPng()], pengurus());
    app(PaymentService::class)->catat($asli, 100_000, hari('2026-12-01'), 'tunai', null, [], pengurus());

    expect($this->demo->hapus())->toBe(4)->and($this->demo->hapus())->toBe(0)
        ->and(Tenant::query()->count())->toBe(1)->and(Lease::query()->count())->toBe(1)->and(Bill::query()->count())->toBe(1)
        ->and((int) Income::query()->sum('jumlah'))->toBe(100_000)
        ->and(Unit::query()->where('nomor', 'like', 'DEMO%')->count())->toBe(0)
        ->and(User::query()->where('peran', 'penghuni')->count())->toBe(0)
        ->and(User::query()->where('email', 'like', 'demo.%')->where('aktif', true)->count())->toBe(0)
        ->and(User::query()->aktif()->count())->toBe(2);
});

it('tidak menyentuh akun lama yang memakai email yang sama dan tidak membuat ulang akun yang emailnya diganti', function () {
    $lama = pengurus()->getAttributes();
    expect($this->demo->siapkan('SandiDemo2026', ['pengurus' => strtoupper(pengurus()->email)] + IDENTITAS_DEMO))->toBe(3)
        ->and(pengurus()->getAttributes())->toBe($lama);
    User::query()->where('email', 'demo.pemilik@contoh.test')->update(['email' => 'ganti@contoh.test']);
    expect($this->demo->siapkan('SandiDemo2026', ['pengurus' => null] + IDENTITAS_DEMO))->toBe(0);
});

it('menolak kata sandi demo yang lemah', function () {
    expect(AkunDemo::sandiSah('pendek1'))->toBeFalse()->and(AkunDemo::sandiSah('hanyahurufsaja'))->toBeFalse()->and(AkunDemo::sandiSah('SandiDemo2026'))->toBeTrue();
});
