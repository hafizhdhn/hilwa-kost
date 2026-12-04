<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Hak akses dasar (SEC-06, BR-25). Pengurus mengelola penuh; Pemilik hanya melihat,
 * karena Gate::before di AppServiceProvider menolak semua aksi ubah untuk Pemilik.
 */
class BasisPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aktif;
    }

    public function view(User $user, Model $model): bool
    {
        return $user->aktif;
    }

    public function create(User $user): bool
    {
        return $user->isPengurus();
    }

    public function update(User $user, Model $model): bool
    {
        return $user->isPengurus();
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->isPengurus();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->isPengurus();
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Model $model): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return $user->isPengurus();
    }
}
