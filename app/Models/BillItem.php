<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Komponen satu tagihan (FR-72, BR-46). Urutan JENIS adalah urutan alokasi pembayaran sebagian. */
#[Fillable(['bill_id', 'jenis', 'nama', 'lease_service_id', 'jumlah', 'terbayar'])]
class BillItem extends Model
{
    public const JENIS = ['sewa' => 1, 'layanan' => 2, 'biaya_awal' => 3, 'deposit' => 4];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'terbayar' => 'integer'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function leaseService(): BelongsTo
    {
        return $this->belongsTo(LeaseService::class);
    }
}
