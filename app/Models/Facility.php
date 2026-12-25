<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** Fasilitas kamar (FR-75). */
#[Fillable(['nama', 'aktif'])]
class Facility extends Model
{
    use LogsActivity;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master data')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    public function sudahDipakai(): bool
    {
        return $this->units()->exists();
    }
}
