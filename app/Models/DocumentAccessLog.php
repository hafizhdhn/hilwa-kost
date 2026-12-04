<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_document_id', 'tenant_id', 'user_id', 'aksi', 'ip', 'perangkat'])]
class DocumentAccessLog extends Model
{
    public const UPDATED_AT = null;

    public const AKSI = ['lihat' => 'Lihat', 'unduh' => 'Unduh', 'tampil_nik' => 'Tampilkan NIK'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(TenantDocument::class, 'tenant_document_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
