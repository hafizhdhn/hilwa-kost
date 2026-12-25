<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Facility;
use App\Models\Reason;
use App\Models\Service;
use App\Models\UnitType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Aturan Master Data (P32): item yang sudah dipakai hanya bisa dinonaktifkan, yang belum dipakai bisa dihapus,
 * dan item bawaan sistem (tipe dan layanan inti, alasan Lainnya) terkunci. Setiap perubahan tercatat di log aktivitas.
 */
final class MasterDataService
{
    public function tambah(string $kelas, array $data): Facility|Reason
    {
        $kolom = $kelas === Reason::class ? ['jenis' => $data['jenis'] ?? null] : [];
        if ($kolom && ! in_array($kolom['jenis'], [Reason::PINDAH, Reason::KELUAR], true)) {
            throw ValidationException::withMessages(['jenis' => 'Pilih jenis alasan.']);
        }
        $item = new $kelas($kolom + ['aktif' => true]);
        $item->nama = $this->nama($item, $data['nama'] ?? null);
        $item->save();

        return $item;
    }

    public function gantiNama(Facility|Reason|Service|UnitType $item, ?string $nama): void
    {
        $this->tolakTerkunci($item instanceof Reason ? $item : null);
        $item->update(['nama' => $this->nama($item, $nama)]);
    }

    public function aturAktif(Facility|Reason|Service|UnitType $item, bool $aktif): void
    {
        $this->tolakTerkunci($item);
        $item->update(['aktif' => $aktif]);
    }

    public function hapus(Facility|Reason|Service|UnitType $item): void
    {
        $this->tolakTerkunci($item);
        if ($item->sudahDipakai()) {
            throw new KonflikException($item->nama.' sudah dipakai, jadi hanya bisa dinonaktifkan.');
        }
        $item->delete();
    }

    /** Nama untuk tipe kamar atau layanan baru, sudah dirapikan dan dipastikan belum ada. */
    public function namaBaru(string $kelas, ?string $nama): string
    {
        return $this->nama(new $kelas, $nama);
    }

    public static function terkunci(Facility|Reason|Service|UnitType $item): bool
    {
        return match (true) {
            $item instanceof Reason => (bool) $item->sistem,
            $item instanceof Facility => false,
            default => $item->isSistem(),
        };
    }

    private function tolakTerkunci(Facility|Reason|Service|UnitType|null $item): void
    {
        if ($item && self::terkunci($item)) {
            throw new KonflikException($item->nama.' dipakai sistem, jadi tidak bisa dinonaktifkan, diganti namanya, atau dihapus.');
        }
    }

    private function nama(Model $item, ?string $nama): string
    {
        $nama = trim((string) preg_replace('/\s+/', ' ', (string) $nama));
        if ($nama === '' || mb_strlen($nama) > 60) {
            throw ValidationException::withMessages(['nama' => 'Isi nama, paling banyak 60 karakter.']);
        }
        $kembar = $item->newQuery()->whereRaw('lower(nama) = ?', [mb_strtolower($nama)])
            ->when($item instanceof Reason, fn ($q) => $q->where('jenis', $item->jenis))
            ->when($item->exists, fn ($q) => $q->whereKeyNot($item->getKey()))->exists();
        if ($kembar) {
            throw ValidationException::withMessages(['nama' => 'Nama ini sudah ada.']);
        }

        return $nama;
    }
}
