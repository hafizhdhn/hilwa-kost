<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['attachable_type', 'attachable_id', 'path', 'nama_asli', 'mime', 'ukuran', 'uploaded_by'])]
class Attachment extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['ukuran' => 'integer'];
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isGambar(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
