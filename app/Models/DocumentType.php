<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['nama', 'wajib', 'aktif', 'urutan'])]
class DocumentType extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['wajib' => 'boolean', 'aktif' => 'boolean', 'urutan' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pengaturan')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TenantDocument::class);
    }
}
