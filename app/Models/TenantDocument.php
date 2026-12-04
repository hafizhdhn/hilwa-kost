<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'document_type_id', 'versi', 'status', 'path', 'mime', 'ukuran', 'uploaded_by'])]
class TenantDocument extends Model
{
    public const UPDATED_AT = null;

    public const STATUS = ['aktif' => 'Aktif', 'diganti' => 'Diganti', 'diarsip' => 'Diarsipkan', 'dihapus' => 'Dihapus'];

    protected function casts(): array
    {
        return ['versi' => 'integer', 'ukuran' => 'integer'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(DocumentAccessLog::class)->latest('created_at');
    }

    public function isGambar(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
