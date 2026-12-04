<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Untuk data yang tidak boleh dihapus: pembayaran (dibatalkan), riwayat hunian, log, dan jejak audit. */
class TanpaHapusPolicy extends BasisPolicy
{
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
