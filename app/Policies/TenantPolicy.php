<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class TenantPolicy extends BasisPolicy
{
    /** FR-15 dan FR-49: Pengurus dan Pemilik boleh melihat dokumen (ber-watermark, tercatat). */
    public function viewDokumen(User $user, Tenant $tenant): bool
    {
        return $user->aktif;
    }

    /** Data penghuni tidak dihapus lewat tombol hapus biasa; pakai Keluar atau Hapus permanen di P29. */
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
