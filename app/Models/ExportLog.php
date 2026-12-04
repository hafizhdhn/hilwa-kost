<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'jenis', 'dari', 'sampai', 'filter'])]
class ExportLog extends Model
{
    public const UPDATED_AT = null;

    public const JENIS = ['jadi' => 'Laporan Jadi', 'kustom' => 'Export Kustom', 'zip' => 'ZIP bukti'];

    protected function casts(): array
    {
        return ['dari' => 'immutable_date:Y-m-d', 'sampai' => 'immutable_date:Y-m-d', 'filter' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
