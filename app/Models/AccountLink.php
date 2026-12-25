<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tautan undangan dan atur ulang kata sandi Penghuni (BR-35). Token asli tidak pernah disimpan. */
#[Fillable(['user_id', 'jenis', 'token_hash', 'kedaluwarsa_at', 'dipakai_at', 'dibatalkan_at', 'dibuat_oleh'])]
#[Hidden(['token_hash'])]
class AccountLink extends Model
{
    public const UPDATED_AT = null;

    public const UNDANGAN = 'undangan';

    public const RESET = 'reset';

    protected function casts(): array
    {
        return ['kedaluwarsa_at' => 'immutable_datetime', 'dipakai_at' => 'immutable_datetime', 'dibatalkan_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeBerlaku(Builder $q): Builder
    {
        return $q->whereNull('dipakai_at')->whereNull('dibatalkan_at')->where('kedaluwarsa_at', '>', now());
    }
}
