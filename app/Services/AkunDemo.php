<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Deposit;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Lease;
use App\Models\LeaseService;
use App\Models\Occupancy;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantDocument;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Support\NomorWa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Akun demo di situs online untuk memantau tampilan tiap peran: satu Pengurus, satu Pemilik, dan dua Penghuni.
 * Penghuninya menempati kamar DEMO1 dan DEMO2 yang nonaktif, jadi tidak dihitung di jumlah kamar, pengingat, dan tunggakan.
 * Akun yang sudah ada tidak pernah diubah. Email, nomor HP, dan kata sandi hanya dari variabel DEMO_*, tidak ditulis di kode atau log.
 */
final class AkunDemo
{
    public const AWALAN_KAMAR = 'DEMO';

    /** Id akun staf demo yang pernah dibuat, supaya tidak dibuat ulang saat emailnya diganti dan bisa dimatikan lagi. */
    private const CATATAN = 'akun_demo';

    private const STAF = [User::PENGURUS => 'Demo Pengurus', User::PEMILIK => 'Demo Pemilik'];

    private const PENGHUNI = [
        ['kamar' => 'DEMO1', 'nama' => 'Demo Penghuni 1', 'nik' => '9999000000000001', 'jatuh_tempo' => 5, 'ac' => null],
        ['kamar' => 'DEMO2', 'nama' => 'Demo Penghuni 2', 'nik' => '9999000000000002', 'jatuh_tempo' => 12, 'ac' => 'sewa'],
    ];

    public function __construct(private readonly TenancyService $tenancy, private readonly AkunPenghuniService $akun, private readonly FileVault $vault) {}

    public static function sandiSah(#[\SensitiveParameter] string $sandi): bool
    {
        return mb_strlen($sandi) >= 10 && preg_match('/\pL/u', $sandi) && preg_match('/\pN/u', $sandi);
    }

    /**
     * Aman diulang: yang sudah pernah dibuat dilewati, termasuk bila kata sandinya sudah diganti atau penghuninya sudah keluar.
     *
     * @param  array{pengurus?: string|null, pemilik?: string|null, hp?: list<string|null>}  $identitas  email staf dan nomor HP penghuni
     */
    public function siapkan(#[\SensitiveParameter] string $sandi, array $identitas): int
    {
        return DB::transaction(function () use ($sandi, $identitas) {
            $baru = 0;
            $tercatat = (array) Setting::ambil(self::CATATAN, []);
            foreach (self::STAF as $peran => $nama) {
                $email = mb_strtolower(trim((string) ($identitas[$peran] ?? '')));
                if (isset($tercatat[$peran]) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    continue;
                }
                $tercatat[$peran] = User::query()->create([
                    'nama' => $nama, 'email' => $email, 'peran' => $peran, 'password' => $sandi, 'aktif' => true,
                    'kanal_notifikasi' => ['push' => true, 'email' => false, 'aplikasi' => true],
                ])->id;
                $baru++;
            }
            if ($baru) {
                Setting::simpan(self::CATATAN, $tercatat);
            }
            foreach (self::PENGHUNI as $i => $p) {
                $hp = $identitas['hp'][$i] ?? null;
                if (! NomorWa::valid($hp) || Tenant::query()->where('nik_hash', Tenant::hashNik($p['nik']))->exists()) {
                    continue;
                }
                $this->buatPenghuni($p + ['no_hp' => $hp], $sandi);
                $baru++;
            }

            return $baru;
        });
    }

    private function buatPenghuni(array $p, #[\SensitiveParameter] string $sandi): void
    {
        $hariIni = CarbonImmutable::today('Asia/Jakarta');
        $kost = Property::query()->where('jenis', Property::KOST)->orderBy('id')->firstOrFail();
        $unit = Unit::query()->firstOrCreate(['property_id' => $kost->id, 'nomor' => $p['kamar']], [
            'unit_type_id' => UnitType::query()->where('kunci_sistem', 'non_ac')->value('id'), 'lantai' => 1, 'kapasitas' => 1, 'aktif' => true,
        ]);
        $unit->update(['aktif' => true]);
        $contoh = $this->gambarContoh();
        try {
            $dokumen = DocumentType::query()->where('wajib', true)->where('aktif', true)->pluck('id')->map(fn ($id) => ['document_type_id' => $id, 'berkas' => $contoh])->all();
            ['tenant' => $tenant] = $this->tenancy->tambahPenghuni([
                'nama' => $p['nama'], 'nik' => $p['nik'], 'no_hp' => $p['no_hp'], 'unit_id' => $unit->id, 'ac' => $p['ac'],
                'tanggal_masuk' => $hariIni->toDateString(), 'tanggal_jatuh_tempo' => $hariIni->addDays($p['jatuh_tempo'])->toDateString(),
                'persetujuan_at' => $hariIni->toDateString(), 'catatan' => 'Penghuni contoh untuk akun demo, bukan orang asli.',
            ], $dokumen, null);
        } finally {
            @unlink($contoh);
        }
        $this->akun->buat($tenant, null)['user']->forceFill(['password' => $sandi])->save();
        $tenant->akun()->first()->accountLinks()->update(['dibatalkan_at' => now()]);
        $unit->fresh()->update(['aktif' => false]);
    }

    /** Menghapus penghuni demo beserta tagihannya dan menonaktifkan akun staf demo. */
    public function hapus(): int
    {
        return DB::transaction(function () {
            $jumlah = 0;
            foreach (User::query()->whereIn('id', array_values((array) Setting::ambil(self::CATATAN, [])))->where('aktif', true)->get() as $u) {
                AkunPenghuniService::akhiriSesi($u);
                $u->pushSubscriptions()->delete();
                $u->update(['aktif' => false]);
                $jumlah++;
            }

            $tenants = Tenant::query()->whereIn('nik_hash', array_map(fn ($p) => Tenant::hashNik($p['nik']), self::PENGHUNI))->pluck('id');
            $units = Unit::query()->whereIn('nomor', array_column(self::PENGHUNI, 'kamar'))->pluck('id');
            $leases = Lease::query()->whereIn('penanggung_jawab_id', $tenants)->orWhereIn('unit_id', $units)->orWhereHas('occupancies', fn ($q) => $q->whereIn('tenant_id', $tenants))->pluck('id');
            if (Occupancy::query()->whereIn('lease_id', $leases)->whereNotIn('tenant_id', $tenants)->exists()) {
                throw new KonflikException('Ada penghuni asli yang sekamar dengan penghuni demo. Pindahkan dulu, lalu hapus lagi.');
            }

            $bills = Bill::query()->whereIn('lease_id', $leases)->pluck('id');
            $payments = Payment::query()->whereIn('bill_id', $bills)->pluck('id');
            $incomes = Income::query()->whereIn('lease_id', $leases)->orWhereIn('tenant_id', $tenants)->orWhereIn('id', Payment::query()->whereIn('id', $payments)->whereNotNull('income_id')->select('income_id'))->pluck('id');
            $expenses = Expense::query()->whereIn('lease_id', $leases)->pluck('id');
            foreach ([Payment::class => $payments, Income::class => $incomes, Expense::class => $expenses] as $model => $ids) {
                foreach (Attachment::query()->where('attachable_type', (new $model)->getMorphClass())->whereIn('attachable_id', $ids)->get() as $a) {
                    $this->vault->hapus($a->path);
                    $a->delete();
                }
            }
            Payment::query()->whereIn('id', $payments)->delete();
            Bill::query()->whereIn('id', $bills)->delete();
            Deposit::query()->whereIn('lease_id', $leases)->delete();
            LeaseService::query()->whereIn('lease_id', $leases)->delete();
            Income::query()->whereIn('id', $incomes)->delete();
            Expense::query()->whereIn('id', $expenses)->delete();
            Occupancy::query()->whereIn('lease_id', $leases)->delete();
            Lease::query()->whereIn('id', $leases)->delete();
            foreach (Tenant::query()->whereIn('id', $tenants)->get() as $t) {
                AkunPenghuniService::hapus($t, null);
                foreach (TenantDocument::query()->where('tenant_id', $t->id)->whereNotNull('path')->pluck('path') as $path) {
                    $this->vault->hapus($path);
                }
                $t->delete();
                $jumlah++;
            }
            Unit::query()->whereIn('id', $units)->delete();

            return $jumlah;
        });
    }

    /** Dokumen wajib penghuni demo: gambar polos bertuliskan contoh, bukan dokumen asli. */
    private function gambarContoh(): string
    {
        $g = imagecreatetruecolor(960, 600);
        imagefill($g, 0, 0, imagecolorallocate($g, 246, 243, 238));
        imagestring($g, 5, 60, 280, 'CONTOH UNTUK AKUN DEMO, BUKAN DOKUMEN ASLI', imagecolorallocate($g, 12, 58, 58));
        $path = tempnam(sys_get_temp_dir(), 'demo-').'.jpg';
        imagejpeg($g, $path, 80);

        return $path;
    }
}
