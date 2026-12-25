<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Tenant;
use App\Models\TenantDocument;
use App\Models\User;
use App\Notifications\PemberitahuanSistem;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use ZipArchive;

/**
 * Masa simpan dokumen 2 tahun (FR-36, BR-24) serta ekspor dan hapus data satu penghuni (FR-56).
 */
final class RetentionService
{
    public function __construct(private readonly FileVault $vault) {}

    /** @return array{dihapus: int, diperingatkan: int} */
    public function jalankan(?CarbonImmutable $hariIni = null): array
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        $dihapus = 0;
        Tenant::query()->whereNotNull('simpan_sampai')->whereDate('simpan_sampai', '<=', $hariIni->toDateString())
            ->whereDoesntHave('activeOccupancy')
            ->where(fn ($q) => $q->whereNotNull('nik_hash')->orWhereHas('vehicles')->orWhereHas('akun')->orWhereHas('documents', fn ($d) => $d->where('status', '!=', 'dihapus')))
            ->each(function (Tenant $t) use (&$dihapus) {
                $this->hapusDokumenIdentitas($t, 'Masa simpan habis');
                $dihapus++;
            });

        $hariPeringatan = ParameterService::ambil(ParameterService::PERINGATAN_HAPUS);
        $peringatan = Tenant::query()->whereDate('simpan_sampai', $hariIni->addDays($hariPeringatan)->toDateString())->whereDoesntHave('activeOccupancy')->get();
        if ($peringatan->isNotEmpty()) {
            $pengurus = User::query()->aktif()->where('peran', User::PENGURUS)->get();
            Notification::send($pengurus, new PemberitahuanSistem(
                $peringatan->count().' data penghuni akan dihapus dalam '.$hariPeringatan.' hari',
                $peringatan->pluck('nama')->implode(', ').'. Perpanjang dengan alasan bila masih diperlukan.',
                '/pengurus/pengaturan/privasi',
                'hapus'
            ));
        }

        return ['dihapus' => $dihapus, 'diperingatkan' => $peringatan->count()];
    }

    /** Menghapus permanen berkas identitas beserta semua versinya serta NIK dan No. KK. Nama dan riwayat tetap. */
    public function hapusDokumenIdentitas(Tenant $tenant, string $alasan, ?User $oleh = null): void
    {
        DB::transaction(function () use ($tenant, $alasan, $oleh) {
            foreach ($tenant->documents()->where('status', '!=', 'dihapus')->get() as $doc) {
                if ($doc->path) {
                    $this->vault->hapus($doc->path);
                }
                $doc->update(['status' => 'dihapus', 'path' => null]);
            }
            $tenant->vehicles()->get()->each(fn ($k) => KendaraanService::hapus($k, $oleh));
            AkunPenghuniService::hapus($tenant, $oleh);
            $this->bersihkanKendaraan($tenant);
            $tenant->forceFill(['nik' => null, 'no_kk' => null])->save();
            Audit::catat('privasi', 'Dokumen identitas dan NIK dihapus permanen', $tenant, ['kode' => $tenant->kode, 'alasan' => $alasan], $oleh);
        });
    }

    public function perpanjang(Tenant $tenant, CarbonImmutable $sampai, string $alasan, ?User $oleh): void
    {
        $tenant->update(['simpan_sampai' => $sampai->toDateString(), 'alasan_perpanjang' => $alasan]);
        Audit::catat('privasi', 'Masa simpan diperpanjang sampai '.Format::tanggal($sampai), $tenant, ['alasan' => $alasan], $oleh);
    }

    /** FR-56: salinan data diri dan dokumen milik satu penghuni dalam ZIP. */
    public function ekspor(Tenant $tenant, ?User $oleh): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hilwa-ekspor-').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $data = [
            'kode' => $tenant->kode,
            'nama' => $tenant->nama,
            'nik' => $tenant->nik,
            'no_kk' => $tenant->no_kk,
            'tempat_lahir' => $tenant->tempat_lahir,
            'tanggal_lahir' => $tenant->tanggal_lahir?->toDateString(),
            'jenis_kelamin' => $tenant->jenis_kelamin,
            'no_hp' => $tenant->no_hp,
            'alamat_asal' => $tenant->alamat_asal,
            'pekerjaan' => $tenant->pekerjaan,
            'kontak_darurat' => $tenant->kontak_darurat,
            'persetujuan_at' => $tenant->persetujuan_at?->toDateString(),
            'simpan_sampai' => $tenant->simpan_sampai?->toDateString(),
            'kendaraan' => $tenant->vehicles()->get(['jenis', 'merek_tipe', 'warna', 'nomor_polisi', 'catatan'])->toArray(),
            'riwayat_hunian' => $tenant->occupancies()->with('unit')->get()->map(fn ($o) => [
                'kamar' => $o->unit->nomor, 'mulai' => $o->mulai->toDateString(), 'selesai' => $o->selesai?->toDateString(), 'jenis_akhir' => $o->jenis_akhir, 'alasan' => $o->alasan,
            ])->all(),
        ];
        $zip->addFromString('data-penghuni.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach ($tenant->documents()->with('type')->whereNotNull('path')->get() as $doc) {
            /** @var TenantDocument $doc */
            $ext = match ($doc->mime) {
                'application/pdf' => 'pdf', 'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg'
            };
            $zip->addFromString('dokumen/'.str($doc->type->nama)->slug().'-v'.$doc->versi.'.'.$ext, $this->vault->ambil($doc->path));
        }
        $zip->close();
        Audit::catat('privasi', 'Ekspor data satu penghuni', $tenant, ['kode' => $tenant->kode], $oleh);

        return $path;
    }

    /** FR-56: hapus permanen data pribadi satu penghuni (konfirmasi ganda di tampilan). Riwayat keuangan tetap. */
    public function hapusPermanen(Tenant $tenant, ?User $oleh): void
    {
        if ($tenant->isAktif()) {
            throw new KonflikException('Penghuni masih aktif. Catat keluar terlebih dahulu.');
        }
        DB::transaction(function () use ($tenant, $oleh) {
            $this->hapusDokumenIdentitas($tenant, 'Permintaan hapus data oleh penghuni', $oleh);
            $tenant->forceFill([
                'nama' => 'Data dihapus ('.$tenant->kode.')',
                'tempat_lahir' => null, 'tanggal_lahir' => null, 'jenis_kelamin' => null, 'no_hp' => null,
                'alamat_asal' => null, 'pekerjaan' => null, 'kontak_darurat' => null, 'foto_path' => null, 'catatan' => null,
            ])->save();
            $this->bersihkanJejak($tenant);
            Audit::catat('privasi', 'Data pribadi penghuni dihapus permanen', $tenant, ['kode' => $tenant->kode], $oleh);
        });
    }

    /** Nomor polisi termasuk data pribadi, jadi jejak auditnya ikut dikosongkan. */
    private function bersihkanKendaraan(Tenant $tenant): void
    {
        DB::table('activity_log')->where('log_name', 'kendaraan')
            ->where(fn ($q) => $q->where(fn ($t) => $t->where('subject_type', 'tenant')->where('subject_id', $tenant->id))
                ->orWhere(fn ($v) => $v->where('subject_type', 'vehicle')->whereRaw("(attribute_changes->'attributes'->>'tenant_id' = ? OR attribute_changes->'old'->>'tenant_id' = ?)", [(string) $tenant->id, (string) $tenant->id])))
            ->update(['attribute_changes' => null, 'properties' => null]);
    }

    /** Data pribadi yang dihapus permanen juga dihapus dari nilai lama dan baru di jejak audit; kejadiannya tetap tercatat. */
    private function bersihkanJejak(Tenant $tenant): void
    {
        $kolom = ['nama', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'pekerjaan', 'catatan', 'foto_path', 'persetujuan_at', 'alasan_perpanjang'];
        DB::table('activity_log')->where('subject_type', $tenant->getMorphClass())->where('subject_id', $tenant->id)
            ->whereNotNull('attribute_changes')->orderBy('id')->each(function ($baris) use ($kolom) {
                $c = json_decode((string) $baris->attribute_changes, true);
                if (! is_array($c)) {
                    return;
                }
                foreach (['attributes', 'old'] as $bagian) {
                    foreach ($kolom as $k) {
                        if (isset($c[$bagian]) && array_key_exists($k, $c[$bagian]) && $c[$bagian][$k] !== null) {
                            $c[$bagian][$k] = '(dihapus)';
                        }
                    }
                }
                DB::table('activity_log')->where('id', $baris->id)->update(['attribute_changes' => json_encode($c, JSON_UNESCAPED_UNICODE)]);
            });
    }
}
