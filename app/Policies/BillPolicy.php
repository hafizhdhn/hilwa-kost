<?php

namespace App\Policies;

use App\Models\Bill;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class BillPolicy extends BasisPolicy
{
    /** FR-29: Pengurus dan Pemilik boleh membuka WA (tidak mengubah data tagihan). */
    public function ingatkanWa(User $user, Bill $bill): bool
    {
        return $user->aktif && in_array($bill->status, Bill::BELUM_LUNAS, true);
    }

    /** Tagihan dibatalkan dengan alasan, tidak pernah dihapus (BR-19). */
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
