<?php

use App\Filament\Pages\MasterData;
use App\Filament\Pages\ParameterKost;
use App\Filament\Pages\Pengaturan\AkunPengguna;
use App\Filament\Pages\RiwayatPenghuni;
use App\Filament\Resources\Kamar\Pages\BuatKamar;
use App\Filament\Resources\Kamar\Pages\DaftarKamar;
use App\Filament\Resources\Kamar\Pages\LihatKamar;
use App\Filament\Resources\Kamar\Pages\UbahKamar;
use App\Filament\Resources\Penghuni\Pages\BuatPenghuni;
use App\Filament\Resources\Penghuni\Pages\LihatPenghuni;
use App\Filament\Resources\Penghuni\Pages\UbahPenghuni;
use App\Models\Bill;
use App\Models\Deposit;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\Facility;
use App\Models\Property;
use App\Models\Reason;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Services\AkunPenghuniService;
use App\Services\HargaService;
use App\Services\ParameterService;
use App\Services\PaymentService;
use App\Services\TenancyService;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(hari('2026-12-10')->setTime(9, 0));
    dataAwal();
    Filament::setCurrentPanel('pengurus');
    $this->actingAs(pengurus());
});

function lunaskan(Bill $b): void
{
    app(PaymentService::class)->catat($b, $b->sisa(), hari('2026-12-10'), 'tunai', null, [], pengurus());
}

it('menampilkan daftar, detail, dan formulir kamar', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa', 'deposit_jumlah' => 400000]);
    Livewire::test(DaftarKamar::class)->assertOk();
    Livewire::test(LihatKamar::class, ['record' => kamar('A3')->id])->assertOk()->assertSee($t->nama)->assertSee('Listrik kamar')->assertSee('Deposit AC');
    Livewire::test(LihatKamar::class, ['record' => kamar('A4')->id])->assertOk();
    Livewire::test(BuatKamar::class)->assertOk();
});

it('menambah kamar dengan harga tipe, fasilitas, dan nomor token', function () {
    $p = Property::query()->where('jenis', 'kost')->first();
    $f = Facility::query()->first();
    Livewire::test(BuatKamar::class)
        ->fillForm(['property_id' => $p->id, 'nomor' => 'Z9', 'unit_type_id' => UnitType::sistem('non_ac')->id, 'kapasitas' => 2, 'harga' => 1300000, 'nomor_token_listrik' => '1234 5678 901', 'fasilitas' => [$f->id]])
        ->call('create')->assertHasNoFormErrors();
    $u = kamar('Z9');
    expect($u->harga_khusus)->toBeNull()->and($u->nomor_token_listrik)->toBe('12345678901')->and($u->facilities->pluck('id')->all())->toBe([$f->id]);

    Livewire::test(UbahKamar::class, ['record' => $u->id])->fillForm(['harga' => 1350000, 'fasilitas' => []])->call('save')->assertHasNoFormErrors();
    expect($u->fresh()->harga_khusus)->toBe(1350000)->and($u->facilities()->count())->toBe(0);
});

it('mengubah status AC, token, dan harga sewa dari halaman kamar', function () {
    penghuniMasuk('A3');
    $u = kamar('A3');
    $hal = Livewire::test(LihatKamar::class, ['record' => $u->id])
        ->callAction('token', ['nomor_token_listrik' => '123'])->assertHasActionErrors(['nomor_token_listrik']);
    $hal->setActionData(['nomor_token_listrik' => '123456789012'])->callMountedAction()->assertHasNoActionErrors();
    expect($u->fresh()->nomor_token_listrik)->toBe('123456789012');

    Livewire::test(LihatKamar::class, ['record' => $u->id])->callAction('statusAc', ['status_ac' => 'bawaan'])->assertHasNoActionErrors();
    expect($u->fresh()->hargaPada(null))->toBe(1500000);
    Livewire::test(LihatKamar::class, ['record' => $u->id])->callAction('ubahHarga', ['harga' => 1400000])->assertHasNoActionErrors();
    expect($u->activeLease->fresh()->harga_khusus)->toBe(1400000);
});

it('menambah penghuni lewat wizard dengan sewa AC, kendaraan, deposit, dan akun', function () {
    $ktp = DocumentType::query()->where('wajib', true)->first();
    $hal = Livewire::test(BuatPenghuni::class)->assertOk()->fillForm([
        'nama' => 'Siti Contoh', 'nik' => '3171000000000099', 'no_hp' => '0812 3456 7899', 'tanggal_lahir' => '2000-01-01', 'jenis_kelamin' => 'P',
        'kendaraan' => [['jenis' => 'motor', 'merek_tipe' => 'Honda Beat', 'nomor_polisi' => 'b1234xyz', 'warna' => 'Hitam']],
        'dokumen' => [$ktp->id => [UploadedFile::fake()->image('ktp.jpg')]], 'persetujuan' => true, 'persetujuan_at' => '2026-12-10',
        'unit_id' => kamar('A3')->id, 'harga' => 1300000, 'tanggal_masuk' => '2026-12-10', 'tanggal_jatuh_tempo' => '2026-12-10',
        'ac' => 'sewa', 'deposit_persen' => '25', 'metode_deposit' => 'tunai', 'buat_akun' => true,
    ]);
    $hal->assertSee('Rp1.800.000')->assertSee('Rp1.500.000')->call('create')->assertHasNoFormErrors();

    $t = Tenant::query()->where('nama', 'Siti Contoh')->firstOrFail();
    expect($t->activeOccupancy->lease->bills()->first()->jumlah)->toBe(1800000)
        ->and($t->vehicles()->value('nomor_polisi'))->toBe('B 1234 XYZ')
        ->and($t->activeOccupancy->lease->deposits()->whereNull('lease_service_id')->value('jumlah'))->toBe(325000)
        ->and($t->user->statusAkun())->toBe('menunggu')
        ->and(kamar('A3')->status_ac)->toBe('sewaan');

    // Undangan tampil sekali di halaman penghuni, dan tidak tersimpan polos di sesi.
    expect((string) session('tautan_akun'))->not->toContain('undangan/');
    Livewire::test(LihatPenghuni::class, ['record' => $t->id])->assertSet('defaultAction', 'tautanAkun');
    Livewire::test(LihatPenghuni::class, ['record' => $t->id])->assertSet('defaultAction', null);
});

it('memberi peringatan, bukan larangan, untuk deposit di luar batas', function () {
    Livewire::test(BuatPenghuni::class)->fillForm(['unit_id' => kamar('A3')->id, 'harga' => 1300000, 'deposit_persen' => 'lain', 'deposit_jumlah' => 1300000])
        ->assertSee('Di luar batas deposit');
});

it('mencicil kontrakan memakai jumlah dan jarak dari Parameter Kost', function () {
    app(ParameterService::class)->ubah('cicilan_jumlah', 2, null, pengurus());
    $u = Unit::query()->whereHas('property', fn ($q) => $q->where('jenis', 'kontrakan'))->first();
    $ktp = DocumentType::query()->where('wajib', true)->first();
    Livewire::test(BuatPenghuni::class)->fillForm([
        'nama' => 'Budi Kontrak', 'nik' => '3171000000000098', 'no_hp' => '081234567898', 'dokumen' => [$ktp->id => [UploadedFile::fake()->image('ktp.jpg')]],
        'persetujuan' => true, 'persetujuan_at' => '2026-12-10', 'unit_id' => $u->id, 'tanggal_masuk' => '2026-12-10', 'tanggal_jatuh_tempo' => '2026-12-10', 'cara_bayar' => 'cicil',
    ])->call('create')->assertHasNoFormErrors();
    $b = Tenant::query()->where('nama', 'Budi Kontrak')->first()->activeOccupancy->lease->bills()->reorder('cicilan_ke')->get();
    expect($b->pluck('jumlah')->all())->toBe([9000000, 9000000])->and($b[1]->jatuh_tempo->toDateString())->toBe('2027-03-10');
});

it('menampilkan detail penghuni dan mengubah kendaraan', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tambahan: ['kendaraan' => [['jenis' => 'motor', 'merek_tipe' => 'Vario', 'nomor_polisi' => 'B 1 A'], ['jenis' => 'sepeda']]]);
    [$motor] = $t->vehicles()->orderBy('id')->get()->all();
    Livewire::test(LihatPenghuni::class, ['record' => $t->id])->assertOk()->assertSee('B 1 A')->assertSee('Belum punya akun')
        ->callAction('kendaraan', ['kendaraan' => [['id' => $motor->id, 'jenis' => 'motor', 'merek_tipe' => 'Vario', 'nomor_polisi' => 'B 2 A'], ['id' => null, 'jenis' => 'mobil', 'merek_tipe' => 'Brio', 'nomor_polisi' => 'D 3 C']]])
        ->assertHasNoActionErrors();
    expect($t->vehicles()->orderBy('id')->pluck('nomor_polisi')->all())->toBe(['B 2 A', 'D 3 C']);
    Livewire::test(UbahPenghuni::class, ['record' => $t->id])->assertOk();
});

it('tidak mengubah kendaraan penghuni lain walau id-nya dikirim', function () {
    ['tenant' => $a] = penghuniMasuk('A3', tambahan: ['kendaraan' => [['jenis' => 'motor', 'merek_tipe' => 'Vario', 'nomor_polisi' => 'B 1 A']]]);
    ['tenant' => $b] = penghuniMasuk('A4', '3171000000000002');
    Livewire::test(LihatPenghuni::class, ['record' => $b->id])
        ->callAction('kendaraan', ['kendaraan' => [['id' => $a->vehicles()->value('id'), 'jenis' => 'motor', 'merek_tipe' => 'X', 'nomor_polisi' => 'B 9 Z']]]);
    expect($a->vehicles()->pluck('nomor_polisi')->all())->toBe(['B 1 A'])->and($b->vehicles()->pluck('nomor_polisi')->all())->toBe(['B 9 Z']);
});

it('mengelola akun penghuni dari halaman penghuni', function () {
    ['tenant' => $t] = penghuniMasuk('A3');
    $hal = Livewire::test(LihatPenghuni::class, ['record' => $t->id])->callAction('buatAkun')->assertActionMounted('tautanAkun');
    $hal->assertMountedActionModalSeeHtml('/undangan/');
    $u = $t->user()->first();
    Livewire::test(LihatPenghuni::class, ['record' => $t->id])->assertActionVisible('kirimUlang')->assertActionHidden('aturUlang');
    $u->forceFill(['password' => SANDI_TES])->save();
    Livewire::test(LihatPenghuni::class, ['record' => $t->id])->assertActionVisible('aturUlang')
        ->callAction('nonaktifkanAkun', ['alasan' => 'Uji'])->assertHasNoActionErrors();
    expect($u->fresh()->aktif)->toBeFalse();
    Livewire::test(LihatPenghuni::class, ['record' => $t->id])->callAction('aktifkanAkun');
    expect($u->fresh()->aktif)->toBeTrue();
});

it('menyaring dan mencari akun di Akun Pengguna', function () {
    ['tenant' => $t] = penghuniMasuk('A3');
    ['user' => $u] = app(AkunPenghuniService::class)->buat($t, pengurus());
    Livewire::test(AkunPengguna::class)->assertCanSeeTableRecords([$u, pengurus(), pemilik()])
        ->assertTableActionHidden('ubah', $u)->assertTableActionVisible('kirimUlang', $u)->assertTableActionHidden('kirimUlang', pemilik())
        ->filterTable('peran', 'penghuni')->assertCanSeeTableRecords([$u])->assertCanNotSeeTableRecords([pemilik()])
        ->removeTableFilters()->filterTable('status', 'menunggu')->assertCanSeeTableRecords([$u])->assertCanNotSeeTableRecords([pemilik()])
        ->removeTableFilters()->searchTable('0812-3456-7890')->assertCanSeeTableRecords([$u])->assertCanNotSeeTableRecords([pemilik()])
        ->searchTable('A3')->assertCanSeeTableRecords([$u])->assertCanNotSeeTableRecords([pemilik()]);
    ['tenant' => $t2] = penghuniMasuk('A4', '3171000000000002', tambahan: ['no_hp' => '081234567891']);
    Livewire::test(AkunPengguna::class)->callAction('buatPenghuni', ['tenant_id' => $t2->id])->assertActionMounted('tautanAkun');
    expect(User::query()->where('tenant_id', $t2->id)->exists())->toBeTrue();
});

it('memindahkan penghuni dengan alasan Master Data', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa']);
    $hal = Livewire::test(LihatPenghuni::class, ['record' => $t->id])
        ->callAction('pindah', ['unit_id' => kamar('A4')->id, 'tanggal' => '2026-12-10', 'reason_id' => alasan('Lainnya', 'pindah'), 'penanganan' => 'pertahankan'])
        ->assertHasActionErrors(['keterangan']);
    $hal->setActionData(['keterangan' => 'Minta kamar atas'])->callMountedAction()->assertHasNoActionErrors();
    expect($t->fresh()->activeOccupancy->unit->nomor)->toBe('A4')->and(kamar('A4')->status_ac)->toBe('sewaan')->and(kamar('A3')->status_ac)->toBe('tanpa');
});

it('mencatat keluar dengan deposit yang dicentang, sisanya menyusul di riwayat', function () {
    ['tenant' => $t, 'bills' => [$b], 'lease' => $l] = penghuniMasuk('A3', tambahan: ['ac' => 'sewa', 'deposit_jumlah' => 400000]);
    lunaskan($b);
    $sewa = $l->deposits()->whereNull('lease_service_id')->first();
    $ac = $l->deposits()->whereNotNull('lease_service_id')->first();
    Livewire::test(LihatPenghuni::class, ['record' => $t->id])->callAction('keluar', [
        'tanggal' => '2026-12-10', 'reason_id' => alasan('Lulus'),
        'deposit' => [$sewa->id => ['kembali' => true, 'dikembalikan' => 350000, 'potongan' => 50000, 'alasan_potongan' => 'Kunci hilang', 'tanggal' => '2026-12-10', 'metode' => 'transfer', 'bukti' => [UploadedFile::fake()->image('bukti.jpg')]], $ac->id => ['kembali' => false]],
    ])->assertHasNoActionErrors();
    expect($t->fresh()->isAktif())->toBeFalse()
        ->and($sewa->fresh()->status())->toBe('kembali')->and($sewa->fresh()->dikembalikan)->toBe(350000)
        ->and($ac->fresh()->status())->toBe('belum_kembali')
        ->and(Expense::query()->where('jumlah', 350000)->firstOrFail()->attachments()->count())->toBe(1)
        ->and(kamar('A3')->status_ac)->toBe('sewaan');

    $hal = Livewire::test(RiwayatPenghuni::class)->filterTable('deposit', 'belum_kembali')->assertCanSeeTableRecords([$t]);
    $hal->callTableAction('deposit', $t, ['deposit' => [$ac->id => ['kembali' => true, 'dikembalikan' => 200000, 'potongan' => 0, 'tanggal' => '2026-12-10', 'metode' => 'tunai']]])->assertHasNoTableActionErrors();
    expect($ac->fresh()->status())->toBe('kembali');
    Livewire::test(RiwayatPenghuni::class)->filterTable('deposit', 'belum_kembali')->assertCanNotSeeTableRecords([$t]);
});

it('mengubah parameter dan menolak nilai di luar batas', function () {
    Livewire::test(ParameterKost::class)->assertOk()->assertSee('4 kali, masing-masing 25%')->assertSee('Nilai awal, belum pernah diubah')
        ->callAction('ubah', ['nilai' => 99], ['kunci' => 'popup_hari'])->assertHasActionErrors(['nilai']);
    Livewire::test(ParameterKost::class)->callAction('ubah', ['nilai' => 7, 'alasan' => 'Lebih awal'], ['kunci' => 'popup_hari'])->assertHasNoActionErrors();
    Livewire::test(ParameterKost::class)->callAction('ubah', ['pilihan' => ['7', '3', '1']], ['kunci' => 'pengingat_kost'])->assertHasNoActionErrors()->assertSee('H-7, H-3, dan H-1');
    expect(ParameterService::ambil('popup_hari'))->toBe(7)->and(ParameterService::ambil('pengingat_kost'))->toBe([7, 3, 1]);
});

it('menampilkan semua tab Master Data dan mengubah harga', function () {
    penghuniMasuk('A3');
    foreach (array_keys(MasterData::TAB) as $tab) {
        Livewire::test(MasterData::class, ['tab' => $tab])->set('tab', $tab)->assertOk();
    }
    $t = UnitType::sistem('non_ac');
    Livewire::test(MasterData::class)->assertSee('Kamar non AC')->assertSee('Mulai tagihan berikutnya')
        ->callAction('ubahHarga', ['harga' => 1350000, 'berdua' => 1350000, 'berlaku' => '2027-01-01'])->assertHasNoActionErrors();
    expect($t->fresh()->hargaPada(hari('2026-12-10')))->toBe(1300000)->and($t->fresh()->hargaPada(hari('2027-01-01')))->toBe(1350000);
    Livewire::test(MasterData::class)->mountAction('riwayatHarga')->assertMountedActionModalSee('Akan berlaku');
    Livewire::test(MasterData::class)->callAction('tambahTipe', ['nama' => 'Kamar besar', 'jenis_properti' => 'kost', 'kapasitas' => 3, 'harga_default' => 2000000])->assertHasNoActionErrors()->assertSee('Belum ada kamar dengan tipe ini');
});

it('mengelola layanan, fasilitas, dan alasan', function () {
    Livewire::test(MasterData::class)->set('tab', 'layanan')->assertSee('Rp1.800.000')
        ->callAction('ubahBiaya', ['biaya_periode' => 250000, 'deposit' => 200000, 'biaya_awal' => 100000, 'berlaku' => '2027-01-01'])->assertHasNoActionErrors()
        ->callAction('tambahLayanan', ['nama' => 'Parkir mobil', 'biaya_periode' => 150000, 'deposit' => 0, 'biaya_awal' => 0])->assertHasNoActionErrors();
    expect(Service::sistem('sewa_ac')->biayaPada(hari('2027-01-01'))['biaya_periode'])->toBe(250000);
    $parkir = Service::query()->where('nama', 'Parkir mobil')->firstOrFail();

    ['tenant' => $t, 'bills' => [$b]] = penghuniMasuk('A3', tambahan: ['layanan' => [$parkir->id]]);
    expect($b->jumlah)->toBe(1450000);
    app(TenancyService::class)->pindah($t, ['unit_id' => kamar('A4')->id, 'tanggal' => '2026-12-10', 'reason_id' => alasan('Permintaan penghuni', 'pindah'), 'penanganan' => 'batalkan'], pengurus());
    expect($t->fresh()->activeOccupancy->lease->bills()->first()->jumlah)->toBe(1450000);

    Livewire::test(MasterData::class)->set('tab', 'fasilitas')->callAction('tambahItem', ['nama' => 'Jendela besar'], ['kelas' => 'fasilitas'])->assertHasNoActionErrors()->assertSee('Jendela besar');
    $f = Facility::query()->where('nama', 'Jendela besar')->first();
    Livewire::test(MasterData::class)->set('tab', 'fasilitas')->callAction('hapus', [], ['kelas' => 'fasilitas', 'id' => $f->id]);
    expect(Facility::query()->find($f->id))->toBeNull();
    Livewire::test(MasterData::class)->set('tab', 'alasan')->callAction('tambahItem', ['nama' => 'Menikah'], ['kelas' => 'alasan', 'jenis' => 'keluar'])->assertHasNoActionErrors();
    $r = Reason::query()->where('nama', 'Lulus')->first();
    Livewire::test(MasterData::class)->set('tab', 'alasan')->callAction('gantiNama', ['nama' => 'Lulus kuliah'], ['kelas' => 'alasan', 'id' => $r->id]);
    expect($r->fresh()->nama)->toBe('Lulus kuliah');
});

it('menambah layanan ke sewa yang sudah berjalan', function () {
    $wifi = app(HargaService::class)->buatLayanan(['nama' => 'WiFi', 'jenis_properti' => 'kost', 'biaya_periode' => 50000, 'biaya_awal' => 0, 'deposit' => 0], pengurus());
    ['tenant' => $t] = penghuniMasuk('A3');
    Livewire::test(LihatPenghuni::class, ['record' => $t->id])->callAction('tambahLayanan', ['service_id' => $wifi->id])->assertHasNoActionErrors()
        ->callAction('tambahAc')->assertHasNoActionErrors();
    expect($t->activeOccupancy->lease->leaseServices()->count())->toBe(2)->and(Deposit::query()->count())->toBe(1);
});
