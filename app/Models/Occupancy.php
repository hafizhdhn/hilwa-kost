<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Hunian: riwayat siapa tinggal di mana. BR-20: entri tidak bisa diubah kecuali penutupan (selesai)
 * oleh layanan pindah atau keluar; koreksi dibuat sebagai entri baru.
 */
#[Fillable(['tenant_id', 'unit_id', 'lease_id', 'mulai', 'selesai', 'jenis_akhir', 'alasan', 'keterangan', 'koreksi_dari_id', 'dibuat_oleh'])]
class Occupancy extends Model
{
    public const UPDATED_AT = null;

    public const ALASAN_PINDAH = ['Minta kamar lebih besar', 'Minta kamar lebih kecil', 'Harga', 'Fasilitas', 'Perbaikan kamar', 'Lainnya'];

    public const ALASAN_KELUAR = ['Selesai kuliah', 'Pindah kerja', 'Pindah kota', 'Menikah', 'Harga', 'Pelanggaran aturan', 'Lainnya'];

    protected function casts(): array
    {
        return ['mulai' => 'immutable_date:Y-m-d', 'selesai' => 'immutable_date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::updating(function (Occupancy $o) {
            $boleh = ['selesai', 'jenis_akhir', 'alasan', 'keterangan'];
            foreach (array_keys($o->getDirty()) as $kolom) {
                if (! in_array($kolom, $boleh, true) || $o->getOriginal('selesai') !== null) {
                    throw new LogicException('Riwayat hunian tidak bisa diubah. Buat entri koreksi.');
                }
            }
        });
        static::deleting(fn () => throw new LogicException('Riwayat hunian tidak bisa dihapus.'));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function isAktif(): bool
    {
        return $this->selesai === null;
    }
}
