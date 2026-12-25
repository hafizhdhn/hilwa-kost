<?php

use App\Models\DocumentType;
use App\Models\Lease;
use App\Models\Reason;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Services\TenancyService;
use Carbon\CarbonImmutable;
use Database\Seeders\DataAwalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Tes memakai PostgreSQL (database hilwa_kost_test) karena aplikasi memakai ilike, jsonb, dan AT TIME ZONE.
 */
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

const SANDI_TES = 'SandiTes12345';

/** Data awal (kamar, kategori, jenis dokumen, dua akun) dengan kata sandi yang diketahui. */
function dataAwal(): void
{
    (new DataAwalSeeder)->run();
    Setting::lupakan();
    User::query()->update(['password' => bcrypt(SANDI_TES)]);
}

function pengurus(): User
{
    return User::query()->where('peran', User::PENGURUS)->orderBy('id')->firstOrFail();
}

function pemilik(): User
{
    return User::query()->where('peran', User::PEMILIK)->firstOrFail();
}

/** Gambar PNG kecil yang valid untuk berkas uji (KTP, bukti). */
function berkasPng(): string
{
    $path = tempnam(sys_get_temp_dir(), 'uji').'.png';
    $g = imagecreatetruecolor(40, 30);
    imagefill($g, 0, 0, imagecolorallocate($g, 200, 180, 150));
    imagepng($g, $path);

    return $path;
}

/**
 * Penghuni fiktif masuk ke kamar lewat alur resmi (tagihan awal ikut dibuat).
 *
 * @return array{tenant: Tenant, lease: Lease, bills: array}
 */
function penghuniMasuk(string $nomorKamar = 'A3', string $nik = '3171000000000001', string $tanggal = '2026-12-01', array $tambahan = []): array
{
    $unit = Unit::query()->where('nomor', $nomorKamar)->firstOrFail();
    $ktp = DocumentType::query()->where('wajib', true)->firstOrFail();

    return app(TenancyService::class)->tambahPenghuni($tambahan + [
        'nama' => 'Penghuni Uji '.$nik,
        'nik' => $nik,
        'no_hp' => '081234567890',
        'unit_id' => $unit->id,
        'tanggal_masuk' => $tanggal,
        'persetujuan_at' => $tanggal,
    ], [['document_type_id' => $ktp->id, 'berkas' => berkasPng()]], pengurus());
}

function alasan(string $nama, string $jenis = 'keluar'): int
{
    return (int) Reason::query()->where('jenis', $jenis)->where('nama', $nama)->valueOrFail('id');
}

function kamar(string $nomor): Unit
{
    return Unit::query()->where('nomor', $nomor)->firstOrFail();
}

function hari(string $tanggal): CarbonImmutable
{
    return CarbonImmutable::parse($tanggal, 'Asia/Jakarta');
}
