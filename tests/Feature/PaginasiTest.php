<?php

use App\Filament\Livewire\LaciNotifikasi;
use App\Filament\Pages;
use App\Filament\Resources\Kamar\Pages\DaftarKamar;
use App\Filament\Resources\Kamar\Pages\LihatKamar;
use App\Filament\Resources\Kategori\Pages\KelolaKategori;
use App\Filament\Resources\Pemasukan\Pages\DaftarPemasukan;
use App\Filament\Resources\Pengeluaran\Pages\DaftarPengeluaran;
use App\Filament\Resources\Penghuni\Pages\DaftarPenghuni;
use App\Filament\Resources\Penghuni\Pages\LihatPenghuni;
use App\Filament\Resources\Properti\Pages\KelolaProperti;
use App\Filament\Resources\Tagihan\Pages\DaftarTagihan;
use App\Models\Bill;
use App\Models\Category;
use App\Models\DocumentAccessLog;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\ExportTemplate;
use App\Models\Facility;
use App\Models\Occupancy;
use App\Models\Payment;
use App\Models\Reason;
use App\Models\ReminderLog;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\WaClickLog;
use App\Notifications\PemberitahuanSistem;
use App\Services\BillingService;
use App\Services\PaymentService;
use App\Support\Halaman;
use Filament\Facades\Filament;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(hari('2026-12-10')->setTime(9, 0));
    dataAwal();
    Filament::setCurrentPanel('pengurus');
    $this->actingAs(pengurus());
});

/** Dua puluh penghuni lama yang pernah menempati kamar sewa ini. */
function penghuniLama(array $h, int $n = 20): void
{
    foreach (range(1, $n) as $i) {
        $t = Tenant::query()->forceCreate(['nama' => 'Mantan '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'kode' => 'PX-'.$i, 'persetujuan_at' => '2020-01-01']);
        Occupancy::query()->forceCreate(['tenant_id' => $t->id, 'unit_id' => $h['lease']->unit_id, 'lease_id' => $h['lease']->id,
            'mulai' => hari('2020-01-01')->addMonths($i)->toDateString(), 'selesai' => hari('2020-02-01')->addMonths($i)->toDateString(), 'jenis_akhir' => 'keluar', 'alasan' => 'Lulus']);
    }
}

it('memakai 15 data per halaman tanpa pilihan lain di semua tabel panel', function (string $kelas) {
    $tabel = Livewire::test($kelas)->assertOk()->instance()->getTable();
    expect($tabel->isPaginated())->toBeTrue()
        ->and($tabel->getPaginationPageOptions())->toBe([15])
        ->and($tabel->getDefaultPaginationPageOption())->toBe(15)
        ->and(Livewire::test($kelas)->set('tableRecordsPerPage', 'all')->instance()->getTableRecordsPerPage())->toBe(15);
})->with([
    DaftarKamar::class, KelolaKategori::class, DaftarPemasukan::class, DaftarPengeluaran::class, DaftarPenghuni::class, KelolaProperti::class, DaftarTagihan::class,
    Pages\RiwayatPenghuni::class, Pages\Laporan\RiwayatExport::class, Pages\Pengingat\LogPengingat::class,
    Pages\Pengaturan\AkunPengguna::class, Pages\Pengaturan\JenisDokumen::class, Pages\Pengaturan\LogAktivitas::class,
]);

it('membagi notifikasi dan laci lonceng', function () {
    foreach (range(1, 20) as $i) {
        pengurus()->notify(new PemberitahuanSistem('Info '.$i, 'Isi '.$i, '/pengurus'));
    }
    $n = pengurus()->notifications()->count();
    $hal = Livewire::test(Pages\Notifikasi::class);
    $satu = $hal->viewData('daftar')->pluck('id');
    $dua = $hal->call('gotoPage', 2)->viewData('daftar')->pluck('id');
    expect($satu)->toHaveCount(15)->and($dua)->toHaveCount($n - 15)->and($satu->intersect($dua))->toBeEmpty();
    expect(Livewire::test(LaciNotifikasi::class)->instance()->getNotifications()->count())->toBe(15);
});

it('membagi semua daftar di detail penghuni dan riwayat kamar', function () {
    $h = penghuniMasuk('A3');
    $t = $h['tenant'];
    app(BillingService::class)->lengkapiTagihan($h['lease'], hari('2028-06-20'));
    $bills = Bill::query()->where('lease_id', $h['lease']->id)->orderBy('id')->get();
    foreach ($bills as $b) {
        app(PaymentService::class)->catat($b, 100_000, hari('2026-12-10'), 'tunai', null, [], pengurus());
        ReminderLog::query()->create(['bill_id' => $b->id, 'jenis' => 'sebelum_hari', 'hari' => 5, 'user_id' => pengurus()->id, 'kanal' => 'push', 'status' => 'terkirim', 'tanggal' => '2026-12-10']);
    }
    foreach (range(1, 20) as $i) {
        DocumentAccessLog::query()->create(['tenant_id' => $t->id, 'user_id' => pengurus()->id, 'aksi' => 'tampil_nik']);
    }
    $n = $bills->count();
    expect($n)->toBeGreaterThan(15);

    $hal = Livewire::test(LihatPenghuni::class, ['record' => $t->id])->assertOk();
    foreach (['tagihan' => $n, 'pembayaran' => $n, 'pengingat' => $n, 'logAkses' => 20] as $k => $jumlah) {
        expect($hal->viewData($k))->toBeInstanceOf(LengthAwarePaginator::class)->and($hal->viewData($k)->total())->toBe($jumlah)->and($hal->viewData($k)->count())->toBe(15);
    }
    // Pindah halaman satu daftar tidak menggeser daftar lain.
    $hal->call('gotoPage', 2, 'tagihan');
    expect($hal->viewData('tagihan')->count())->toBe($n - 15)->and($hal->viewData('pembayaran')->currentPage())->toBe(1);

    penghuniLama($h);
    $kamar = Livewire::test(LihatKamar::class, ['record' => $h['lease']->unit_id])->assertOk()->assertSee('21 penghuni')->assertDontSee('Mantan 01');
    $kamar->call('gotoPage', 2, 'riwayat')->assertSee('Mantan 01');
    expect($kamar->viewData('riwayat')->count())->toBe(6);
});

it('membagi pengingat di rincian tagihan', function () {
    ['bills' => [$b]] = penghuniMasuk('A3');
    foreach (range(1, 18) as $i) {
        ReminderLog::query()->create(['bill_id' => $b->id, 'jenis' => 'telat', 'hari' => $i, 'user_id' => pengurus()->id, 'kanal' => 'push', 'status' => 'terkirim', 'tanggal' => '2026-12-10']);
        WaClickLog::query()->create(['bill_id' => $b->id, 'user_id' => pengurus()->id]);
    }
    $hal = Livewire::test(DaftarTagihan::class)->mountTableAction('lihat', $b);
    expect(substr_count($hal->getMountedActionModalHtml(), 'Tombol Ingatkan via WA ditekan'))->toBe(15);
    $hal->call('gotoPage', 2, 'wa-'.$b->id);
    expect(substr_count($hal->getMountedActionModalHtml(), 'Tombol Ingatkan via WA ditekan'))->toBe(3);
});

it('membagi daftar Master Data dan kembali ke halaman 1 saat mencari', function () {
    foreach (range(1, 40) as $i) {
        $no = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        Facility::query()->create(['nama' => 'Fasilitas '.$no]);
        Reason::query()->create(['jenis' => 'keluar', 'nama' => 'Alasan '.$no]);
    }
    $hal = Livewire::test(Pages\MasterData::class)->call('pindahTab', 'fasilitas');
    expect($hal->viewData('fasilitas')->count())->toBe(15);
    $hal->call('gotoPage', 3, 'daftar')->set('cari', 'Fasilitas 0');
    expect($hal->viewData('fasilitas')->currentPage())->toBe(1)->and($hal->viewData('fasilitas')->total())->toBe(9);
    $hal->call('pindahTab', 'alasan')->call('gotoPage', 2, 'alasan-keluar')->assertOk();
    expect($hal->viewData('alasan')['keluar']->count())->toBe(15)->and($hal->viewData('alasan')['pindah']->currentPage())->toBe(1);

    $tipe = kamar('A3')->type;
    foreach (range(1, 20) as $i) {
        Unit::query()->forceCreate(collect(kamar('A3')->getAttributes())->except(['id', 'nomor', 'created_at', 'updated_at'])->all() + ['nomor' => 'Z'.$i]);
    }
    $total = Unit::query()->where('unit_type_id', $tipe->id)->where('aktif', true)->count();
    $harga = Livewire::test(Pages\MasterData::class)->call('pilih', 'tipe', $tipe->id);
    expect($harga->viewData('kamar')->count())->toBe(15)->and($harga->viewData('kamar')->total())->toBe($total);
    $harga->call('gotoPage', 2, 'kamar')->call('pilih', 'tipe', UnitType::query()->whereKeyNot($tipe->id)->value('id'));
    expect($harga->viewData('kamar')->currentPage())->toBe(1);
    Livewire::test(Pages\MasterData::class)->call('pindahTab', 'layanan')->assertOk()->mountAction('riwayatBiaya')->assertOk();
    expect(Service::query()->count())->toBeGreaterThan(0);
});

it('mundur ke halaman terakhir bila isi halaman habis', function () {
    foreach (range(1, 31) as $i) {
        Facility::query()->create(['nama' => 'Uji '.$i]);
    }
    $hal = Livewire::test(Pages\MasterData::class)->call('pindahTab', 'fasilitas')->set('cari', 'Uji')->call('gotoPage', 3, 'daftar');
    expect($hal->viewData('fasilitas')->count())->toBe(1);
    Facility::query()->where('nama', 'Uji 9')->delete();
    $hal->call('$refresh');
    expect($hal->viewData('fasilitas')->currentPage())->toBe(2)->and($hal->viewData('fasilitas')->count())->toBe(15)
        ->and($hal->instance()->getPage('daftar'))->toBe(2);
});

it('membagi transaksi laporan, template, masa simpan, dan sesi', function () {
    $kategori = Category::query()->where('jenis', 'pengeluaran')->value('id');
    foreach (range(1, 18) as $i) {
        Expense::query()->forceCreate(['kode' => 'KX-'.$i, 'tanggal' => '2026-12-05', 'category_id' => $kategori, 'metode' => 'tunai', 'jumlah' => 1000 + $i]);
        ExportTemplate::query()->create(['user_id' => pengurus()->id, 'nama' => 'Template '.$i, 'pengaturan' => []]);
        DB::table('sessions')->insert(['id' => 'sesi-'.$i, 'user_id' => pengurus()->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        Tenant::query()->forceCreate(['nama' => 'Lama '.$i, 'kode' => 'PL-'.$i, 'persetujuan_at' => '2020-01-01', 'nik_hash' => hash('sha256', (string) $i), 'simpan_sampai' => '2026-12-12', 'alasan_perpanjang' => 'Tunggakan']);
    }
    $laporan = Livewire::test(Pages\Laporan\Laporan::class)->assertSee('Menampilkan 1 sampai 15 dari 18 transaksi');
    expect($laporan->call('keHalaman', 2)->viewData('transaksi'))->toHaveCount(3);
    expect(Livewire::test(Pages\Laporan\ExportKustomPage::class)->viewData('template')->count())->toBe(15);
    $privasi = Livewire::test(Pages\Pengaturan\Privasi::class)->call('gotoPage', 2, 'dihapus');
    expect($privasi->viewData('akanDihapus')->count())->toBe(3)->and($privasi->viewData('diperpanjang')->count())->toBe(15);
    $profil = Livewire::test(Pages\ProfilSaya::class)->assertOk();
    expect($profil->instance()->dataSesi()['sesi']->count())->toBe(15);
    $profil->call('gotoPage', 2, 'sesi')->assertOk();
    expect($profil->instance()->dataSesi()['sesi']->count())->toBe(3);
});

it('membagi kamar, tagihan, dan riwayat di Mode Pemilik', function () {
    $h = penghuniMasuk('A3');
    foreach (range(1, 20) as $i) {
        $b = $h['bills'][0]->replicate()->forceFill(['kode' => 'TX-'.$i, 'periode_mulai' => hari('2020-01-01')->addMonths($i)->toDateString(), 'jatuh_tempo' => $i <= 17 ? '2026-12-01' : '2026-12-20']);
        $b->save();
        Payment::query()->forceCreate(['kode' => 'BX-'.$i, 'bill_id' => $b->id, 'tanggal' => '2026-12-02', 'jumlah' => 1000, 'metode' => 'tunai', 'status' => 'aktif']);
        Unit::query()->forceCreate(collect(kamar('A3')->getAttributes())->except(['id', 'nomor', 'created_at', 'updated_at'])->all() + ['nomor' => 'Z'.$i]);
    }
    penghuniLama($h);
    $this->actingAs(pemilik());

    $kost = Unit::query()->aktif()->whereHas('property', fn ($q) => $q->where('jenis', 'kost'))->count();
    $this->get('/pemilik/kamar')->assertOk()->assertSee("Menampilkan 15 dari {$kost} kamar")->assertSee('page=2');
    $this->get('/pemilik/kamar?jenis=kontrakan')->assertOk()->assertDontSee('Halaman berikutnya');
    // Halaman yang tidak ada diganti halaman terakhir.
    $akhir = $this->get('/pemilik/kamar?jenis=kost&page=99')->assertOk()->assertSee('jenis=kost&amp;page=2', false)->viewData('units');
    expect($akhir->currentPage())->toBe($akhir->lastPage())->and($akhir->count())->toBeGreaterThan(0);

    $r = $this->get('/pemilik/tagihan?terlambat=2')->assertOk();
    $telat = $r->viewData('terlambat');
    expect($telat->currentPage())->toBe(2)->and($telat->count())->toBe($telat->total() - 15)->and($r->viewData('segera')->currentPage())->toBe(1);
    $r->assertSee('Belum bayar ('.$telat->total().')')->assertSee('#judul-terlambat', false);

    expect($this->get('/pemilik/kamar/'.$h['lease']->unit_id)->assertOk()->viewData('riwayat')->count())->toBe(15);
    $orang = $this->get('/pemilik/penghuni/'.$h['tenant']->id.'?bayar=2')->assertOk();
    expect($orang->viewData('pembayaran')->count())->toBe(5)->and($orang->viewData('hunian')->total())->toBe(1);
});

it('mengatur urutan jenis dokumen tetap memuat semua baris', function () {
    foreach (range(1, 20) as $i) {
        DocumentType::query()->create(['nama' => 'Dokumen '.$i, 'urutan' => 50 + $i]);
    }
    $hal = Livewire::test(Pages\Pengaturan\JenisDokumen::class);
    expect($hal->instance()->getTableRecords()->count())->toBe(Halaman::UKURAN);
    $hal->call('toggleTableReordering');
    expect($hal->instance()->getTableRecords()->count())->toBe(DocumentType::query()->count());
});
