<?php

use App\Filament\Pages;
use App\Filament\Pages\Pengaturan;
use App\Models\DocumentType;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    dataAwal();
    penghuniMasuk('A3');
    Filament::setCurrentPanel('pengurus');
    $this->actingAs(pengurus());
});

it('menampilkan halaman panel Pengurus', function (string $kelas) {
    Livewire::test($kelas)->assertOk();
})->with([
    Pages\Dasbor::class,
    Pages\Notifikasi::class,
    Pages\Laporan\Laporan::class,
    Pages\Laporan\UnduhLaporanJadi::class,
    Pages\Laporan\ExportKustomPage::class,
    Pages\Laporan\RiwayatExport::class,
    Pages\Pengingat\LogPengingat::class,
    Pages\Pengingat\PengaturanPengingat::class,
    Pengaturan\DataUsaha::class,
    Pengaturan\AkunPengguna::class,
    Pengaturan\JenisDokumen::class,
    Pengaturan\Privasi::class,
    Pengaturan\LogAktivitas::class,
]);

it('menyimpan data usaha dan menolak nama kosong', function () {
    Livewire::test(Pengaturan\DataUsaha::class)
        ->set('data.nama_usaha', '')->call('simpan')->assertHasErrors(['data.nama_usaha'])
        ->set('data.nama_usaha', 'Hilwa Kost Baru')->call('simpan')->assertHasNoErrors();
    expect(Setting::ambil('nama_usaha'))->toBe('Hilwa Kost Baru');
});

it('tidak menonaktifkan Pengurus aktif terakhir', function () {
    $lain = User::query()->create(['nama' => 'Pengurus Dua', 'email' => 'dua@contoh.test', 'password' => SANDI_TES, 'peran' => 'pengurus', 'aktif' => true]);
    pengurus()->update(['aktif' => false]);
    $this->actingAs($lain);

    Livewire::test(Pengaturan\AkunPengguna::class)->callTableAction('ubah', pemilik(), ['nama' => 'Mamah', 'email' => 'pemilik@hilwakost.test', 'kanal_notifikasi' => ['email']])
        ->assertHasNoTableActionErrors();
    // Pengurus Dua adalah satu-satunya Pengurus aktif dan tidak bisa menonaktifkan diri sendiri.
    Livewire::test(Pengaturan\AkunPengguna::class)->assertTableActionHidden('nonaktifkan', $lain);
    expect($lain->fresh()->aktif)->toBeTrue();
});

it('hanya menonaktifkan jenis dokumen yang sudah dipakai', function () {
    $ktp = DocumentType::query()->where('nama', 'KTP')->first();
    $paspor = DocumentType::query()->where('nama', 'Paspor')->first();
    Livewire::test(Pengaturan\JenisDokumen::class)
        ->assertTableActionHidden('hapus', $ktp)
        ->assertTableActionVisible('hapus', $paspor)
        ->callTableAction('hapus', $paspor);
    expect(DocumentType::query()->find($paspor->id))->toBeNull();
});
